<?php

namespace App\Services\Support;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\SupportReplyLink;
use App\Models\TelegramBot;
use App\Models\User;
use App\Services\ChatMediaService;
use App\Services\Telegram\TelegramApi;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Ilova ichidagi "Avto Vodiy" chati <-> admin.
 *
 * Foydalanuvchi ilovada Avto Vodiy'ga yozsa — xabar support bot orqali admin Telegram'iga keladi.
 * Admin unga reply qilsa yoki paneldan yozsa — javob Avto Vodiy nomidan ilova chatiga tushadi.
 */
class AppChatBridge
{
    public function __construct(private readonly ChatMediaService $media) {}

    public static function avtoVodiy(): ?User
    {
        return once(fn () => User::where('phone', config('chat.avto_vodiy_phone'))->first());
    }

    public static function isSupportConversation(Conversation $conversation): bool
    {
        $avtoVodiyId = self::avtoVodiy()?->id;

        return $avtoVodiyId !== null
            && ($conversation->user_a_id === $avtoVodiyId || $conversation->user_b_id === $avtoVodiyId);
    }

    /**
     * Ilova foydalanuvchisi Avto Vodiy'ga yozgan xabarni admin Telegram chatiga yuboradi.
     */
    public function notifyAdmin(Message $message): void
    {
        $bot = SupportBotService::bot();
        $avtoVodiy = self::avtoVodiy();
        $conversation = $message->conversation;

        if (! $bot?->admin_chat_id || ! $avtoVodiy || ! $conversation
            || $message->sender_id === $avtoVodiy->id
            || ! self::isSupportConversation($conversation)) {
            return;
        }

        $api = new TelegramApi($bot->token);
        $sender = $message->sender;
        $header = '📱 <b>Ilova</b> · <b>' . e($sender?->name ?? 'Foydalanuvchi') . '</b> · ' . e($sender?->phone ?? '');
        $body = $message->body ? "\n\n" . e($message->body) : '';
        $panel = $this->panelButton($conversation);
        $mediaUrl = $message->media_url;
        $result = null;

        if ($message->type === Message::TYPE_IMAGE && $this->isPublicUrl($mediaUrl)) {
            $result = $api->call('sendPhoto', ['chat_id' => $bot->admin_chat_id, 'photo' => $mediaUrl, 'caption' => mb_substr($header . $body, 0, 1000), 'parse_mode' => 'HTML'] + $panel);
        } elseif ($message->type === Message::TYPE_VOICE && $this->isPublicUrl($mediaUrl)) {
            $result = $api->call('sendAudio', ['chat_id' => $bot->admin_chat_id, 'audio' => $mediaUrl, 'caption' => $header, 'parse_mode' => 'HTML'] + $panel);
        }

        if (! $result) {
            $label = match ($message->type) {
                Message::TYPE_IMAGE => "\n\n🖼 Rasm (panelda ko'ring)",
                Message::TYPE_VOICE => "\n\n🎤 Ovozli xabar (panelda tinglang)",
                default => '',
            };
            $result = $api->sendMessage($bot->admin_chat_id, mb_substr($header . $body . $label, 0, 4000), $panel);
        }

        SupportReplyLink::remember($bot->admin_chat_id, $result['message_id'] ?? null, SupportReplyLink::TARGET_CONVERSATION, $conversation->id);
    }

    /**
     * Admin Telegram'da reply qilgan xabarni ilova chatiga yozadi. Xato bo'lsa matnini qaytaradi.
     */
    public function replyFromTelegram(TelegramBot $bot, int $conversationId, array $tgMessage): ?string
    {
        $conversation = Conversation::find($conversationId);
        if (! $conversation || ! self::isSupportConversation($conversation)) {
            return 'Ilova suhbati topilmadi.';
        }

        if (isset($tgMessage['text'])) {
            $this->createMessage($conversation, ['body' => $tgMessage['text'], 'type' => Message::TYPE_TEXT]);

            return null;
        }

        if (! empty($tgMessage['photo'])) {
            $api = new TelegramApi($bot->token);
            $fileId = collect($tgMessage['photo'])->sortByDesc(fn ($p) => $p['file_size'] ?? 0)->first()['file_id'] ?? null;
            $filePath = $fileId ? $api->getFilePath($fileId) : null;

            try {
                $contents = $filePath ? Http::timeout(30)->get($api->fileDownloadUrl($filePath))->throw()->body() : null;
            } catch (Throwable $e) {
                Log::warning('Telegram rasmni yuklab bo\'lmadi', ['error' => $e->getMessage()]);
                $contents = null;
            }

            if (! $contents) {
                return 'Rasmni Telegram\'dan yuklab bo\'lmadi.';
            }

            $stored = $this->media->storeImageContents($contents, $conversation->id);
            $this->createMessage($conversation, [
                'body' => $tgMessage['caption'] ?? null,
                'type' => Message::TYPE_IMAGE,
                'media_path' => $stored['path'],
                'media_disk' => $stored['disk'],
                'media_mime' => $stored['mime'],
            ]);

            return null;
        }

        return 'Ilovaga faqat matn va rasm yuborish mumkin.';
    }

    /**
     * Admin paneldan ilova foydalanuvchisiga javob. Xato bo'lsa matnini qaytaradi.
     */
    public function sendFromPanel(Conversation $conversation, ?string $text, ?UploadedFile $photo): ?string
    {
        if (! self::isSupportConversation($conversation)) {
            return 'Bu suhbat Avto Vodiy suhbati emas.';
        }

        $text = trim((string) $text);

        if ($photo) {
            $stored = $this->media->uploadImage($photo, $conversation->id);
            $this->createMessage($conversation, [
                'body' => $text !== '' ? $text : null,
                'type' => Message::TYPE_IMAGE,
                'media_path' => $stored['path'],
                'media_disk' => $stored['disk'],
                'media_mime' => $stored['mime'],
            ]);

            return null;
        }

        if ($text === '') {
            return null;
        }

        $this->createMessage($conversation, ['body' => mb_substr($text, 0, 5000), 'type' => Message::TYPE_TEXT]);

        return null;
    }

    public function markRead(Conversation $conversation): void
    {
        $avtoVodiyId = self::avtoVodiy()?->id;
        if (! $avtoVodiyId) {
            return;
        }

        Message::query()
            ->where('conversation_id', $conversation->id)
            ->where('sender_id', '!=', $avtoVodiyId)
            ->where('read_at', false)
            ->update(['read_at' => true]);
    }

    private function createMessage(Conversation $conversation, array $attributes): Message
    {
        $message = Message::create($attributes + [
            'conversation_id' => $conversation->id,
            'sender_id' => self::avtoVodiy()->id,
        ]);

        $conversation->update(['last_message_at' => $message->created_at]);

        return $message;
    }

    private function isPublicUrl(?string $url): bool
    {
        return $url !== null && Str::startsWith($url, 'https://') && ! Str::contains($url, '/api/chat/media/');
    }

    private function panelButton(Conversation $conversation): array
    {
        $url = route('filament.admin.pages.inbox', ['chat' => 'app-' . $conversation->id]);

        if (! str_starts_with($url, 'https://')) {
            return [];
        }

        return [
            'reply_markup' => json_encode([
                'inline_keyboard' => [[['text' => '🖥 Panelda ochish', 'url' => $url]]],
            ]),
        ];
    }
}
