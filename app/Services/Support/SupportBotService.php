<?php

namespace App\Services\Support;

use App\Models\SupportChat;
use App\Models\SupportMessage;
use App\Models\SupportReplyLink;
use App\Models\TelegramBot;
use App\Models\User;
use App\Services\Telegram\TelegramApi;
use App\Services\Telegram\TelegramMessageParser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Telegram support bot.
 *
 * Foydalanuvchi -> bot: xabar bazaga yoziladi va admin chatiga (sarlavha bilan) yuboriladi.
 * Admin -> bot: admin istalgan xabarga reply qiladi, javob tegishli foydalanuvchiga copyMessage orqali boradi
 * (matn, rasm, ovoz, fayl — hammasi). Admin panel orqali ham javob yozish mumkin.
 */
class SupportBotService
{
    /** Avto-javob qayta yuborilmasligi uchun interval (daqiqa). */
    private const AUTO_REPLY_COOLDOWN_MINUTES = 60;

    public function __construct(private readonly AppChatBridge $appChat) {}

    public static function bot(): ?TelegramBot
    {
        return once(fn () => TelegramBot::supportBot());
    }

    public static function api(TelegramBot $bot): TelegramApi
    {
        return new TelegramApi($bot->token);
    }

    // ---------------------------------------------------------------------
    // Webhook
    // ---------------------------------------------------------------------

    public function handleUpdate(TelegramBot $bot, array $update): void
    {
        $message = $update['message'] ?? null;
        $chat = $message['chat'] ?? null;

        if (! $message || ! isset($chat['id'])) {
            return;
        }

        if ($bot->admin_chat_id && (string) $chat['id'] === (string) $bot->admin_chat_id) {
            $this->handleAdminMessage($bot, $message);

            return;
        }

        if (($chat['type'] ?? null) === 'private') {
            $this->handleUserMessage($bot, $message);
        }
    }

    private function handleUserMessage(TelegramBot $bot, array $message): void
    {
        $api = self::api($bot);
        $chat = $this->upsertChat($message['from'] ?? $message['chat']);

        if ($chat->is_blocked) {
            return;
        }

        $text = trim($message['text'] ?? '');
        if ($text === '/start' || str_starts_with($text, '/start ')) {
            $api->sendMessage($chat->telegram_chat_id, config('support.messages.welcome'));

            return;
        }

        $parsed = TelegramMessageParser::parse($message);
        $previousIncomingAt = $chat->messages()->where('direction', SupportMessage::DIRECTION_IN)->latest('id')->value('created_at');

        $this->storeMessage($chat, SupportMessage::DIRECTION_IN, $parsed, $message['message_id'] ?? null, SupportMessage::SOURCE_TELEGRAM);

        $this->relayToAdmin($bot, $chat, $message, $parsed);

        if (! $previousIncomingAt || $previousIncomingAt->lt(now()->subMinutes(self::AUTO_REPLY_COOLDOWN_MINUTES))) {
            $api->sendMessage($chat->telegram_chat_id, config('support.messages.received'));
        }
    }

    private function handleAdminMessage(TelegramBot $bot, array $message): void
    {
        $api = self::api($bot);
        $adminChatId = $bot->admin_chat_id;
        $text = trim($message['text'] ?? '');

        if (str_starts_with($text, '/')) {
            $this->handleAdminCommand($bot, $text);

            return;
        }

        $replyTo = $message['reply_to_message'] ?? null;
        if (! $replyTo) {
            $api->sendMessage($adminChatId, '↩️ Javob berish uchun foydalanuvchi xabariga <b>reply</b> qiling.', [
                'reply_parameters' => json_encode(['message_id' => $message['message_id'], 'allow_sending_without_reply' => true]),
            ]);

            return;
        }

        $link = SupportReplyLink::resolve($adminChatId, (int) $replyTo['message_id']);

        if ($link?->target_type === SupportReplyLink::TARGET_CONVERSATION) {
            $error = $this->appChat->replyFromTelegram($bot, $link->target_id, $message);
            $this->confirmToAdmin($bot, $message, $error);

            if (! $error) {
                SupportReplyLink::remember($adminChatId, $message['message_id'], SupportReplyLink::TARGET_CONVERSATION, $link->target_id);
            }

            return;
        }

        $chat = $link?->target_type === SupportReplyLink::TARGET_SUPPORT_CHAT
            ? SupportChat::find($link->target_id)
            : $this->resolveLegacyForward($replyTo);

        if (! $chat) {
            $api->sendMessage($adminChatId, '⚠️ Bu xabar qaysi foydalanuvchiga tegishli ekani aniqlanmadi. Foydalanuvchi xabariga reply qiling yoki admin paneldan javob yozing.');

            return;
        }

        $error = $this->deliverAdminMessage($bot, $chat, $message);
        $this->confirmToAdmin($bot, $message, $error);
    }

    private function handleAdminCommand(TelegramBot $bot, string $text): void
    {
        $api = self::api($bot);
        $command = strtolower(strtok($text, " @"));

        if ($command === '/open' || $command === '/chats') {
            $chats = SupportChat::query()
                ->where('unread_count', '>', 0)
                ->orderByDesc('last_message_at')
                ->limit(15)
                ->get();

            if ($chats->isEmpty()) {
                $api->sendMessage($bot->admin_chat_id, '✅ Javob kutayotgan suhbat yo\'q.');

                return;
            }

            $lines = $chats->map(fn (SupportChat $c) => sprintf(
                '• <b>%s</b> (%d) — %s',
                e($c->display_name),
                $c->unread_count,
                e($c->last_message_preview ?? ''),
            ))->implode("\n");

            $api->sendMessage($bot->admin_chat_id, "📥 <b>Javob kutayotganlar:</b>\n\n{$lines}", $this->panelButton());

            return;
        }

        $api->sendMessage($bot->admin_chat_id, implode("\n", [
            '👋 <b>Support bot — admin rejimi</b>',
            '',
            '• Foydalanuvchilar yozgan xabarlar shu yerga keladi.',
            '• Javob berish: xabarga <b>reply</b> qiling — matn, rasm, ovoz, fayl hammasi yuboriladi.',
            '• 📱 belgili xabarlar ilova chatidan keladi — javob ilovaga tushadi.',
            '• /open — javob kutayotgan suhbatlar.',
        ]), $this->panelButton());
    }

    /**
     * Admin Telegram'dan yozgan xabarni foydalanuvchiga yetkazadi. Xato bo'lsa matnini qaytaradi.
     */
    private function deliverAdminMessage(TelegramBot $bot, SupportChat $chat, array $message): ?string
    {
        if ($chat->is_blocked) {
            return 'Bu foydalanuvchi bloklangan.';
        }

        [$result, $error] = self::api($bot)->callWithError('copyMessage', [
            'chat_id' => $chat->telegram_chat_id,
            'from_chat_id' => $bot->admin_chat_id,
            'message_id' => $message['message_id'],
        ]);

        if ($error) {
            return $this->humanizeError($error);
        }

        $this->storeMessage($chat, SupportMessage::DIRECTION_OUT, TelegramMessageParser::parse($message), $result['message_id'] ?? null, SupportMessage::SOURCE_TELEGRAM);
        SupportReplyLink::remember($bot->admin_chat_id, $message['message_id'], SupportReplyLink::TARGET_SUPPORT_CHAT, $chat->id);

        return null;
    }

    private function relayToAdmin(TelegramBot $bot, SupportChat $chat, array $message, array $parsed): void
    {
        if (! $bot->admin_chat_id) {
            return;
        }

        $api = self::api($bot);
        $header = $this->chatHeader($chat);
        $body = $parsed['text'] !== null && $parsed['text'] !== '' ? "\n\n" . e($parsed['text']) : '';
        $sentIds = [];

        if ($parsed['type'] === 'text') {
            $sentIds[] = $api->sendMessage($bot->admin_chat_id, mb_substr($header . $body, 0, 4000), $this->panelButton($chat))['message_id'] ?? null;
        } elseif (in_array($parsed['type'], TelegramMessageParser::CAPTIONABLE, true)) {
            $sentIds[] = $api->copyMessage($bot->admin_chat_id, $chat->telegram_chat_id, $message['message_id'], [
                'caption' => mb_substr($header . $body, 0, 1000),
                'parse_mode' => 'HTML',
            ])['message_id'] ?? null;
        } else {
            $sentIds[] = $api->sendMessage($bot->admin_chat_id, $header . "\n\n" . TelegramMessageParser::label($parsed['type']))['message_id'] ?? null;
            $sentIds[] = $api->copyMessage($bot->admin_chat_id, $chat->telegram_chat_id, $message['message_id'])['message_id'] ?? null;
        }

        if (array_filter($sentIds) === []) {
            // copyMessage ishlamasa ham admin xabardan bexabar qolmasin.
            $sentIds[] = $api->sendMessage($bot->admin_chat_id, $header . "\n\n" . e(TelegramMessageParser::preview($parsed['type'], $parsed['text'], 3500)))['message_id'] ?? null;
        }

        foreach ($sentIds as $id) {
            SupportReplyLink::remember($bot->admin_chat_id, $id, SupportReplyLink::TARGET_SUPPORT_CHAT, $chat->id);
        }
    }

    private function confirmToAdmin(TelegramBot $bot, array $message, ?string $error): void
    {
        $api = self::api($bot);

        if ($error === null) {
            $api->setReaction($bot->admin_chat_id, $message['message_id'], '👍');

            return;
        }

        $api->sendMessage($bot->admin_chat_id, '❌ Yuborilmadi: ' . e($error), [
            'reply_parameters' => json_encode(['message_id' => $message['message_id'], 'allow_sending_without_reply' => true]),
        ]);
    }

    /**
     * Eski (forward qilingan) xabarlarga reply qilinganda foydalanuvchini aniqlash.
     */
    private function resolveLegacyForward(array $replyTo): ?SupportChat
    {
        $userId = $replyTo['forward_origin']['sender_user']['id'] ?? $replyTo['forward_from']['id'] ?? null;

        if (! $userId) {
            return null;
        }

        $from = $replyTo['forward_origin']['sender_user'] ?? $replyTo['forward_from'];

        return $this->upsertChat($from, touchProfile: false);
    }

    // ---------------------------------------------------------------------
    // Admin panel
    // ---------------------------------------------------------------------

    /**
     * Admin paneldan javob. Xato bo'lsa matnini qaytaradi.
     */
    public function sendFromPanel(SupportChat $chat, ?string $text, ?UploadedFile $photo, User $admin): ?string
    {
        $bot = self::bot();
        if (! $bot) {
            return 'Support bot sozlanmagan.';
        }

        if ($chat->is_blocked) {
            return 'Bu foydalanuvchi bloklangan.';
        }

        $text = trim((string) $text);
        $api = self::api($bot);

        if ($photo) {
            [$result, $error] = $api->sendPhotoFile($chat->telegram_chat_id, $photo->getRealPath(), $photo->getClientOriginalName() ?: 'photo.jpg', $text !== '' ? mb_substr($text, 0, 1000) : null);
            $parsed = $result ? TelegramMessageParser::parse($result) : null;
        } else {
            if ($text === '') {
                return null;
            }

            [$result, $error] = $api->callWithError('sendMessage', [
                'chat_id' => $chat->telegram_chat_id,
                'text' => mb_substr($text, 0, 4096),
            ]);
            $parsed = TelegramMessageParser::parse(['text' => $text]);
        }

        if ($error) {
            return $this->humanizeError($error);
        }

        $stored = $this->storeMessage($chat, SupportMessage::DIRECTION_OUT, $parsed, $result['message_id'] ?? null, SupportMessage::SOURCE_PANEL, $admin->id);

        // Admin Telegram'da ham suhbat to'liq ko'rinsin.
        if ($bot->admin_chat_id) {
            $sent = $api->sendMessage($bot->admin_chat_id, "↪️ <b>Panel</b> → {$this->chatTitle($chat)}\n\n" . e(TelegramMessageParser::preview($stored->type, $stored->text, 3500)), [
                'disable_notification' => true,
            ]);
            SupportReplyLink::remember($bot->admin_chat_id, $sent['message_id'] ?? null, SupportReplyLink::TARGET_SUPPORT_CHAT, $chat->id);
        }

        return null;
    }

    public function markRead(SupportChat $chat): void
    {
        if ($chat->unread_count > 0) {
            $chat->update(['unread_count' => 0]);
        }
    }

    // ---------------------------------------------------------------------
    // Yordamchilar
    // ---------------------------------------------------------------------

    private function upsertChat(array $from, bool $touchProfile = true): SupportChat
    {
        $chatId = (int) $from['id'];
        $chat = SupportChat::firstOrNew(['telegram_chat_id' => $chatId]);

        if ($touchProfile || ! $chat->exists) {
            $chat->fill([
                'username' => $from['username'] ?? $chat->username,
                'first_name' => $from['first_name'] ?? $chat->first_name,
                'last_name' => $from['last_name'] ?? $chat->last_name,
                'language_code' => $from['language_code'] ?? $chat->language_code,
            ]);
        }

        if (! $chat->user_id) {
            $chat->user_id = User::where('telegram_user_id', $chatId)->value('id');
        }

        $chat->save();

        return $chat;
    }

    private function storeMessage(SupportChat $chat, string $direction, array $parsed, ?int $telegramMessageId, string $source, ?int $adminId = null): SupportMessage
    {
        return DB::transaction(function () use ($chat, $direction, $parsed, $telegramMessageId, $source, $adminId) {
            $message = $chat->messages()->create([
                'direction' => $direction,
                'type' => $parsed['type'],
                'text' => $parsed['text'],
                'file_id' => $parsed['file_id'],
                'file_name' => $parsed['file_name'],
                'mime' => $parsed['mime'],
                'telegram_message_id' => $telegramMessageId,
                'admin_id' => $adminId,
                'source' => $source,
            ]);

            $updates = [
                'last_message_at' => $message->created_at,
                'last_message_preview' => TelegramMessageParser::preview($parsed['type'], $parsed['text']),
                'status' => SupportChat::STATUS_OPEN,
            ];

            if ($direction === SupportMessage::DIRECTION_IN) {
                $chat->increment('unread_count', 1, $updates);
            } else {
                $chat->update($updates + ['unread_count' => 0]);
            }

            return $message;
        });
    }

    private function chatTitle(SupportChat $chat): string
    {
        return '<b>' . e($chat->display_name) . '</b>';
    }

    private function chatHeader(SupportChat $chat): string
    {
        $parts = ['💬 ' . $this->chatTitle($chat)];

        if ($chat->username) {
            $parts[] = '@' . e($chat->username);
        }

        $parts[] = '<code>' . $chat->telegram_chat_id . '</code>';

        $header = implode(' · ', $parts);

        if ($chat->user) {
            $header .= "\n📱 Ilovada: " . e($chat->user->name ?? '') . ' · ' . e($chat->user->phone ?? '');
        }

        return $header;
    }

    private function panelButton(?SupportChat $chat = null): array
    {
        $url = route('filament.admin.pages.inbox', $chat ? ['chat' => 'tg-' . $chat->id] : []);

        // Telegram faqat ommaviy https manzillarni qabul qiladi.
        if (! str_starts_with($url, 'https://')) {
            return [];
        }

        return [
            'reply_markup' => json_encode([
                'inline_keyboard' => [[['text' => '🖥 Panelda ochish', 'url' => $url]]],
            ]),
        ];
    }

    private function humanizeError(string $error): string
    {
        return match (true) {
            str_contains($error, 'bot was blocked') => 'Foydalanuvchi botni bloklagan.',
            str_contains($error, 'chat not found') => 'Foydalanuvchi chati topilmadi (botni ishga tushirmagan).',
            str_contains($error, 'user is deactivated') => 'Foydalanuvchi akkaunti o\'chirilgan.',
            default => $error,
        };
    }
}
