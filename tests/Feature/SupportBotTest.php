<?php

namespace Tests\Feature;

use App\Enums\BotType;
use App\Filament\Pages\Inbox;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\SupportChat;
use App\Models\SupportMessage;
use App\Models\SupportReplyLink;
use App\Models\TelegramBot;
use App\Models\User;
use App\Services\Support\AppChatBridge;
use App\Services\Support\SupportBotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class SupportBotTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN_CHAT = 555000;
    private const USER_CHAT = 777000;

    private TelegramBot $bot;

    private int $nextTgMessageId = 9000;

    protected function setUp(): void
    {
        parent::setUp();

        config(['chat.avto_vodiy_phone' => '+998000000001']);

        $this->bot = TelegramBot::create([
            'bot_name' => 'Support',
            'bot_type' => BotType::Support->value,
            'token' => 'TEST:TOKEN',
            'admin_chat_id' => self::ADMIN_CHAT,
        ]);

        Http::fake(fn (Request $request) => Http::response([
            'ok' => true,
            'result' => ['message_id' => ++$this->nextTgMessageId],
        ]));
    }

    private function makeUser(array $attributes): User
    {
        return User::create($attributes + ['name' => 'Test', 'password' => 'secret123']);
    }

    private function webhook(array $message): void
    {
        $this->postJson('/api/telegram/webhook/support', ['update_id' => 1, 'message' => $message])->assertOk();
    }

    private function userMessage(array $extra): array
    {
        return [
            'message_id' => 10,
            'from' => ['id' => self::USER_CHAT, 'first_name' => 'Ali', 'username' => 'ali_uz'],
            'chat' => ['id' => self::USER_CHAT, 'type' => 'private'],
            ...$extra,
        ];
    }

    public function test_user_message_is_stored_and_relayed_to_admin(): void
    {
        $this->webhook($this->userMessage(['text' => 'Salom, yordam kerak']));

        $chat = SupportChat::firstOrFail();
        $this->assertSame(self::USER_CHAT, $chat->telegram_chat_id);
        $this->assertSame(1, $chat->unread_count);
        $this->assertSame('Salom, yordam kerak', $chat->messages()->first()->text);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sendMessage')
            && (string) $r['chat_id'] === (string) self::ADMIN_CHAT
            && str_contains($r['text'], 'Salom, yordam kerak')
            && str_contains($r['text'], '@ali_uz'));

        // Avto-javob foydalanuvchiga
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sendMessage') && (string) $r['chat_id'] === (string) self::USER_CHAT);

        $this->assertSame(1, SupportReplyLink::where('target_type', 'support_chat')->count());
    }

    public function test_admin_reply_is_copied_to_user(): void
    {
        $this->webhook($this->userMessage(['text' => 'Savol']));
        $adminCopyId = SupportReplyLink::firstOrFail()->admin_message_id;

        $this->webhook([
            'message_id' => 50,
            'from' => ['id' => self::ADMIN_CHAT],
            'chat' => ['id' => self::ADMIN_CHAT, 'type' => 'private'],
            'text' => 'Javob tayyor',
            'reply_to_message' => ['message_id' => $adminCopyId],
        ]);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/copyMessage')
            && (string) $r['chat_id'] === (string) self::USER_CHAT
            && (string) $r['from_chat_id'] === (string) self::ADMIN_CHAT
            && (int) $r['message_id'] === 50);

        $out = SupportMessage::where('direction', 'out')->firstOrFail();
        $this->assertSame('Javob tayyor', $out->text);
        $this->assertSame(0, SupportChat::first()->unread_count);
    }

    public function test_admin_reply_to_photo_from_user_with_hidden_forward_works(): void
    {
        $this->webhook($this->userMessage([
            'photo' => [['file_id' => 'small', 'file_size' => 10], ['file_id' => 'big', 'file_size' => 100]],
            'caption' => 'rasm',
        ]));

        $msg = SupportMessage::firstOrFail();
        $this->assertSame('photo', $msg->type);
        $this->assertSame('big', $msg->file_id);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/copyMessage') && (string) $r['chat_id'] === (string) self::ADMIN_CHAT);
    }

    public function test_reply_without_link_tells_admin(): void
    {
        $this->webhook([
            'message_id' => 51,
            'chat' => ['id' => self::ADMIN_CHAT, 'type' => 'private'],
            'text' => 'kimga?',
            'reply_to_message' => ['message_id' => 123456],
        ]);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sendMessage') && str_contains($r['text'], 'aniqlanmadi'));
        $this->assertSame(0, SupportMessage::count());
    }

    public function test_legacy_forwarded_message_reply_still_works(): void
    {
        $this->webhook([
            'message_id' => 52,
            'chat' => ['id' => self::ADMIN_CHAT, 'type' => 'private'],
            'text' => 'eski xabarga javob',
            'reply_to_message' => [
                'message_id' => 999,
                'forward_origin' => ['type' => 'user', 'sender_user' => ['id' => 4242, 'first_name' => 'Vali']],
            ],
        ]);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/copyMessage') && (string) $r['chat_id'] === '4242');
        $this->assertSame('Vali', SupportChat::where('telegram_chat_id', 4242)->value('first_name'));
    }

    public function test_app_chat_message_goes_to_telegram_and_reply_comes_back(): void
    {
        $avto = $this->makeUser(['phone' => '+998000000001', 'name' => 'Avto Vodiy']);
        $user = $this->makeUser(['phone' => '+998901112233', 'name' => 'Sardor']);
        $conversation = Conversation::findOrCreateBetween($avto->id, $user->id);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/chat/conversations/{$conversation->id}/messages", ['body' => 'Ilovadan savol'])
            ->assertCreated()
            ->assertJsonPath('data.body', 'Ilovadan savol');

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sendMessage')
            && (string) $r['chat_id'] === (string) self::ADMIN_CHAT
            && str_contains($r['text'], 'Ilovadan savol')
            && str_contains($r['text'], 'Sardor'));

        $link = SupportReplyLink::where('target_type', 'conversation')->firstOrFail();

        $this->webhook([
            'message_id' => 60,
            'chat' => ['id' => self::ADMIN_CHAT, 'type' => 'private'],
            'text' => 'Ilovaga javob',
            'reply_to_message' => ['message_id' => $link->admin_message_id],
        ]);

        $reply = Message::latest('id')->firstOrFail();
        $this->assertSame($avto->id, $reply->sender_id);
        $this->assertSame('Ilovaga javob', $reply->body);
    }

    public function test_regular_user_to_user_chat_is_not_relayed(): void
    {
        $this->makeUser(['phone' => '+998000000001']);
        $a = $this->makeUser(['phone' => '+998900000001']);
        $b = $this->makeUser(['phone' => '+998900000002']);
        $conversation = Conversation::findOrCreateBetween($a->id, $b->id);

        $this->actingAs($a, 'sanctum')
            ->postJson("/api/chat/conversations/{$conversation->id}/messages", ['body' => 'shaxsiy'])
            ->assertCreated();

        Http::assertNothingSent();
    }

    public function test_inbox_page_lists_and_replies(): void
    {
        $admin = $this->makeUser(['is_admin' => true, 'phone' => '+998999999999']);
        $avto = $this->makeUser(['phone' => '+998000000001', 'name' => 'Avto Vodiy']);
        $appUser = $this->makeUser(['phone' => '+998901112233', 'name' => 'Sardor']);
        $conversation = Conversation::findOrCreateBetween($avto->id, $appUser->id);
        Message::create(['conversation_id' => $conversation->id, 'sender_id' => $appUser->id, 'body' => 'ilova xabari', 'type' => 'text']);
        $conversation->update(['last_message_at' => now()]);

        $this->webhook($this->userMessage(['text' => 'telegram xabari']));
        $chat = SupportChat::firstOrFail();

        $this->assertSame(2, Inbox::unreadTotal());

        $this->actingAs($admin);

        Livewire::test(Inbox::class)
            ->assertSee('Ali')
            ->assertSee('Sardor')
            ->call('openThread', 'tg-' . $chat->id)
            ->assertSee('telegram xabari')
            ->set('draft', 'Paneldan javob')
            ->call('send')
            ->assertHasNoErrors()
            ->assertSee('Paneldan javob');

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sendMessage')
            && (string) $r['chat_id'] === (string) self::USER_CHAT
            && $r['text'] === 'Paneldan javob');

        Livewire::test(Inbox::class)
            ->call('openThread', 'app-' . $conversation->id)
            ->assertSee('ilova xabari')
            ->set('draft', 'Ilovaga paneldan')
            ->call('send')
            ->assertSee('Ilovaga paneldan');

        $this->assertSame($avto->id, Message::latest('id')->first()->sender_id);
        $this->assertSame(0, Inbox::unreadTotal());

        $this->get(Inbox::getUrl())->assertOk();
        $this->get('/admin')->assertOk();
        Livewire::test(\App\Filament\Widgets\AdminOverviewStats::class)->assertSee('Javob kutayotgan xabarlar');
    }

    public function test_blocked_user_messages_are_ignored(): void
    {
        $this->webhook($this->userMessage(['text' => 'birinchi']));
        SupportChat::first()->update(['is_blocked' => true]);
        $countBefore = SupportMessage::count();

        $this->webhook($this->userMessage(['text' => 'spam']));

        $this->assertSame($countBefore, SupportMessage::count());
        $this->assertNotNull(SupportBotService::bot());
        $this->assertNull(AppChatBridge::avtoVodiy());
    }
}
