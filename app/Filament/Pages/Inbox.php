<?php

namespace App\Filament\Pages;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\SupportChat;
use App\Models\SupportMessage;
use App\Models\User;
use App\Services\Support\AppChatBridge;
use App\Services\Support\SupportBotService;
use App\Services\Telegram\TelegramMessageParser;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;

/**
 * Yagona xabarlar markazi: Telegram support bot + ilovadagi "Avto Vodiy" chati.
 *
 * Suhbat kaliti: "tg-{support_chat_id}" yoki "app-{conversation_id}".
 */
class Inbox extends Page
{
    use WithFileUploads;

    private const THREAD_LIMIT = 100;
    private const MESSAGE_PAGE = 80;

    protected static \BackedEnum|string|null $navigationIcon = Heroicon::OutlinedInboxStack;

    protected static ?string $navigationLabel = 'Xabarlar';

    protected static ?string $title = 'Xabarlar';

    protected static ?string $slug = 'inbox';

    protected static ?int $navigationSort = -10;

    protected Width|string|null $maxContentWidth = Width::Full;

    #[Url(as: 'chat')]
    public ?string $active = null;

    #[Url(as: 'filter')]
    public string $filter = 'all';

    public string $search = '';

    public string $draft = '';

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $photo = null;

    public int $messageLimit = self::MESSAGE_PAGE;

    public string $userSearch = '';

    public function getView(): string
    {
        return 'filament.pages.inbox';
    }

    public function getHeading(): string
    {
        return '';
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::unreadTotal();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    public static function unreadTotal(): int
    {
        return static::telegramUnread() + static::appUnread();
    }

    public static function telegramUnread(): int
    {
        return (int) SupportChat::query()->where('is_blocked', false)->sum('unread_count');
    }

    public static function appUnread(): int
    {
        $avtoId = AppChatBridge::avtoVodiy()?->id;

        if (! $avtoId) {
            return 0;
        }

        return Message::query()
            ->where('read_at', false)
            ->where('sender_id', '!=', $avtoId)
            ->whereIn('conversation_id', Conversation::query()
                ->select('id')
                ->where(fn ($q) => $q->where('user_a_id', $avtoId)->orWhere('user_b_id', $avtoId)))
            ->count();
    }

    public function mount(): void
    {
        if ($this->active) {
            $this->openThread($this->active);
        }
    }

    // ---------------------------------------------------------------------
    // Harakatlar
    // ---------------------------------------------------------------------

    public function openThread(string $key): void
    {
        $this->active = $key;
        $this->draft = '';
        $this->photo = null;
        $this->messageLimit = self::MESSAGE_PAGE;
        unset($this->thread, $this->messages);

        $this->markActiveRead();
    }

    public function closeThread(): void
    {
        $this->active = null;
        unset($this->thread, $this->messages);
    }

    /** wire:poll — ochiq suhbatdagi yangi xabarlarni o'qilgan deb belgilaydi. */
    public function refreshInbox(): void
    {
        $this->markActiveRead();
    }

    public function loadOlder(): void
    {
        $this->messageLimit += self::MESSAGE_PAGE;
        unset($this->messages);
    }

    public function useQuickReply(int $index): void
    {
        $text = config('support.quick_replies')[$index] ?? null;

        if ($text) {
            $this->draft = trim($this->draft . ($this->draft !== '' ? "\n" : '') . $text);
        }
    }

    public function removePhoto(): void
    {
        $this->photo = null;
    }

    public function send(SupportBotService $support, AppChatBridge $appChat): void
    {
        $this->validate([
            'draft' => ['nullable', 'string', 'max:4000'],
            'photo' => ['nullable', 'image', 'max:10240'],
        ], [], ['draft' => 'Xabar', 'photo' => 'Rasm']);

        if (trim($this->draft) === '' && ! $this->photo) {
            return;
        }

        $thread = $this->thread;
        if (! $thread) {
            return;
        }

        $error = $thread['type'] === 'tg'
            ? $support->sendFromPanel($thread['model'], $this->draft, $this->photo, auth()->user())
            : $appChat->sendFromPanel($thread['model'], $this->draft, $this->photo);

        if ($error) {
            Notification::make()->title('Yuborilmadi')->body($error)->danger()->send();

            return;
        }

        $this->draft = '';
        $this->photo = null;
        unset($this->thread, $this->messages);
        $this->dispatch('inbox-sent');
    }

    public function toggleStatus(): void
    {
        $chat = $this->activeSupportChat();
        if (! $chat) {
            return;
        }

        $chat->update(['status' => $chat->isOpen() ? SupportChat::STATUS_CLOSED : SupportChat::STATUS_OPEN, 'unread_count' => 0]);
        unset($this->thread);

        Notification::make()->title($chat->isOpen() ? 'Suhbat qayta ochildi' : 'Suhbat yopildi')->success()->send();
    }

    public function toggleBlock(): void
    {
        $chat = $this->activeSupportChat();
        if (! $chat) {
            return;
        }

        $chat->update(['is_blocked' => ! $chat->is_blocked, 'unread_count' => 0]);
        unset($this->thread);

        Notification::make()
            ->title($chat->is_blocked ? 'Foydalanuvchi bloklandi — xabarlari endi kelmaydi' : 'Blokdan chiqarildi')
            ->success()
            ->send();
    }

    public function startAppChat(int $userId): void
    {
        $avtoVodiy = AppChatBridge::avtoVodiy();
        if (! $avtoVodiy || $userId === $avtoVodiy->id) {
            return;
        }

        $conversation = Conversation::findOrCreateBetween($avtoVodiy->id, $userId);
        $this->userSearch = '';
        $this->dispatch('close-modal', id: 'inbox-new-chat');
        $this->openThread('app-' . $conversation->id);
    }

    // ---------------------------------------------------------------------
    // Ma'lumotlar
    // ---------------------------------------------------------------------

    #[Computed]
    public function threads(): Collection
    {
        $threads = collect();

        if ($this->filter !== 'app') {
            $threads = $threads->merge($this->telegramThreads());
        }

        if ($this->filter !== 'telegram') {
            $threads = $threads->merge($this->appThreads());
        }

        if ($this->filter === 'unread') {
            $threads = $threads->filter(fn ($t) => $t['unread'] > 0);
        }

        return $threads
            ->sortByDesc(fn ($t) => $t['at']?->getTimestamp() ?? 0)
            ->take(self::THREAD_LIMIT)
            ->values();
    }

    #[Computed]
    public function counters(): array
    {
        return [
            'telegram' => static::telegramUnread(),
            'app' => static::appUnread(),
        ];
    }

    #[Computed]
    public function thread(): ?array
    {
        if (! $this->active || ! preg_match('/^(tg|app)-(\d+)$/', $this->active, $m)) {
            return null;
        }

        [$type, $id] = [$m[1], (int) $m[2]];

        if ($type === 'tg') {
            $chat = SupportChat::with('user:id,name,phone,avatar_path,avatar_disk,balance,created_at')->find($id);

            return $chat ? [
                'key' => $this->active,
                'type' => 'tg',
                'model' => $chat,
                'name' => $chat->display_name,
                'subtitle' => collect([$chat->username ? '@' . $chat->username : null, 'ID ' . $chat->telegram_chat_id])->filter()->implode(' · '),
                'avatar' => null,
                'user' => $chat->user,
                'is_open' => $chat->isOpen(),
                'is_blocked' => $chat->is_blocked,
                'telegram_url' => $chat->username ? 'https://t.me/' . $chat->username : 'tg://user?id=' . $chat->telegram_chat_id,
            ] : null;
        }

        $conversation = Conversation::with(['userA', 'userB'])->find($id);
        if (! $conversation || ! AppChatBridge::isSupportConversation($conversation)) {
            return null;
        }

        $other = $conversation->getOtherUser(AppChatBridge::avtoVodiy()->id);

        return [
            'key' => $this->active,
            'type' => 'app',
            'model' => $conversation,
            'name' => $other?->name ?: 'Foydalanuvchi',
            'subtitle' => $other?->phone ?? '',
            'avatar' => $other?->avatar_url,
            'user' => $other,
            'is_open' => true,
            'is_blocked' => false,
            'telegram_url' => $other?->telegram_username ? 'https://t.me/' . $other->telegram_username : null,
        ];
    }

    /**
     * Ochiq suhbat xabarlari — ko'rinish uchun yagona formatda.
     */
    #[Computed]
    public function messages(): array
    {
        $thread = $this->thread;
        if (! $thread) {
            return ['items' => [], 'has_more' => false];
        }

        if ($thread['type'] === 'tg') {
            $rows = SupportMessage::query()
                ->where('support_chat_id', $thread['model']->id)
                ->with('admin:id,name')
                ->latest('id')
                ->limit($this->messageLimit + 1)
                ->get();

            $items = $rows->take($this->messageLimit)->reverse()->map(fn (SupportMessage $m) => [
                'id' => 'tg' . $m->id,
                'out' => ! $m->isIncoming(),
                'type' => $m->type,
                'text' => $m->text,
                'media_url' => $m->media_url,
                'file_name' => $m->file_name,
                'mime' => $m->mime,
                'label' => TelegramMessageParser::label($m->type),
                'at' => $m->created_at,
                'meta' => $m->isIncoming() ? null : ($m->source === SupportMessage::SOURCE_PANEL ? ($m->admin?->name ?? 'Panel') : 'Telegram'),
                'read' => null,
            ]);
        } else {
            $avtoId = AppChatBridge::avtoVodiy()->id;
            $rows = Message::query()
                ->where('conversation_id', $thread['model']->id)
                ->latest('id')
                ->limit($this->messageLimit + 1)
                ->get();

            $items = $rows->take($this->messageLimit)->reverse()->map(fn (Message $m) => [
                'id' => 'app' . $m->id,
                'out' => $m->sender_id === $avtoId,
                'type' => match ($m->type) {
                    Message::TYPE_IMAGE => 'photo',
                    Message::TYPE_VOICE => 'voice',
                    default => 'text',
                },
                'text' => $m->body,
                'media_url' => $m->admin_media_url,
                'file_name' => null,
                'mime' => $m->media_mime,
                'label' => '',
                'at' => $m->created_at,
                'meta' => null,
                'read' => $m->sender_id === $avtoId ? (bool) $m->read_at : null,
            ]);
        }

        return ['items' => $items->values()->all(), 'has_more' => $rows->count() > $this->messageLimit];
    }

    #[Computed]
    public function userResults(): Collection
    {
        $term = trim($this->userSearch);
        if (mb_strlen($term) < 2) {
            return collect();
        }

        return User::query()
            ->where('is_admin', false)
            ->where('id', '!=', AppChatBridge::avtoVodiy()?->id)
            ->where(fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%"))
            ->select('id', 'name', 'phone', 'avatar_path', 'avatar_disk')
            ->limit(10)
            ->get();
    }

    public function quickReplies(): array
    {
        return config('support.quick_replies', []);
    }

    // ---------------------------------------------------------------------
    // Ichki
    // ---------------------------------------------------------------------

    private function telegramThreads(): Collection
    {
        $term = trim($this->search);

        return SupportChat::query()
            ->whereNotNull('last_message_at')
            ->when($term !== '', fn ($q) => $q->where(function ($q) use ($term) {
                $q->where('first_name', 'like', "%{$term}%")
                    ->orWhere('last_name', 'like', "%{$term}%")
                    ->orWhere('username', 'like', '%' . ltrim($term, '@') . '%')
                    ->orWhere('telegram_chat_id', 'like', "%{$term}%");
            }))
            ->orderByDesc('last_message_at')
            ->limit(self::THREAD_LIMIT)
            ->get()
            ->map(fn (SupportChat $c) => [
                'key' => 'tg-' . $c->id,
                'source' => 'telegram',
                'name' => $c->display_name,
                'avatar' => null,
                'preview' => $c->last_message_preview,
                'at' => $c->last_message_at,
                'unread' => $c->is_blocked ? 0 : $c->unread_count,
                'closed' => ! $c->isOpen(),
                'blocked' => $c->is_blocked,
            ]);
    }

    private function appThreads(): Collection
    {
        $avtoId = AppChatBridge::avtoVodiy()?->id;
        if (! $avtoId) {
            return collect();
        }

        $term = trim($this->search);
        $userMatch = fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%");

        $conversations = Conversation::query()
            ->where(fn ($q) => $q->where('user_a_id', $avtoId)->orWhere('user_b_id', $avtoId))
            ->whereNotNull('last_message_at')
            ->when($term !== '', fn ($q) => $q->where(function ($q) use ($avtoId, $userMatch) {
                $q->where(fn ($q) => $q->where('user_a_id', $avtoId)->whereHas('userB', $userMatch))
                    ->orWhere(fn ($q) => $q->where('user_b_id', $avtoId)->whereHas('userA', $userMatch));
            }))
            ->with(['userA:id,name,phone,avatar_path,avatar_disk', 'userB:id,name,phone,avatar_path,avatar_disk'])
            ->orderByDesc('last_message_at')
            ->limit(self::THREAD_LIMIT)
            ->get();

        if ($conversations->isEmpty()) {
            return collect();
        }

        $ids = $conversations->pluck('id');

        $unread = Message::query()
            ->whereIn('conversation_id', $ids)
            ->where('sender_id', '!=', $avtoId)
            ->where('read_at', false)
            ->selectRaw('conversation_id, COUNT(*) as cnt')
            ->groupBy('conversation_id')
            ->pluck('cnt', 'conversation_id');

        $lastMessages = Message::query()
            ->whereIn('id', Message::query()->selectRaw('MAX(id)')->whereIn('conversation_id', $ids)->groupBy('conversation_id'))
            ->get()
            ->keyBy('conversation_id');

        return $conversations->map(function (Conversation $c) use ($avtoId, $unread, $lastMessages) {
            $other = $c->user_a_id === $avtoId ? $c->userB : $c->userA;
            $last = $lastMessages->get($c->id);

            return [
                'key' => 'app-' . $c->id,
                'source' => 'app',
                'name' => $other?->name ?: ($other?->phone ?? 'Foydalanuvchi'),
                'avatar' => $other?->avatar_url,
                'preview' => $last ? $this->appPreview($last, $avtoId) : null,
                'at' => $c->last_message_at,
                'unread' => (int) $unread->get($c->id, 0),
                'closed' => false,
                'blocked' => false,
            ];
        });
    }

    private function appPreview(Message $message, int $avtoId): string
    {
        $text = match ($message->type) {
            Message::TYPE_IMAGE => '🖼 Rasm' . ($message->body ? ': ' . $message->body : ''),
            Message::TYPE_VOICE => '🎤 Ovozli xabar',
            default => (string) $message->body,
        };

        return ($message->sender_id === $avtoId ? 'Siz: ' : '') . Str::limit($text, 70);
    }

    private function markActiveRead(): void
    {
        $thread = $this->thread;
        if (! $thread) {
            return;
        }

        if ($thread['type'] === 'tg') {
            app(SupportBotService::class)->markRead($thread['model']);
        } else {
            app(AppChatBridge::class)->markRead($thread['model']);
        }
    }

    private function activeSupportChat(): ?SupportChat
    {
        $thread = $this->thread;

        return $thread && $thread['type'] === 'tg' ? $thread['model'] : null;
    }
}
