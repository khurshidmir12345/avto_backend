<?php

namespace Tests\Feature;

use App\Enums\BotType;
use App\Models\OtpCode;
use App\Models\TelegramBot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NewUserNotificationTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '998901234567';
    private const CHANNEL = '-1001234567890';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.sms.enabled' => false, 'services.telegram.signup_chat_id' => self::CHANNEL]);

        TelegramBot::create([
            'bot_name' => 'Support',
            'bot_type' => BotType::Support->value,
            'token' => 'TEST:TOKEN',
        ]);

        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
    }

    private function loginWithCode(): void
    {
        $this->postJson('/api/auth/phone', ['phone' => self::PHONE])->assertOk();
        $code = OtpCode::where('phone', self::PHONE)->latest('id')->value('code');
        $this->postJson('/api/auth/otp/verify', ['phone' => self::PHONE, 'code' => $code])->assertOk();
    }

    public function test_new_user_is_reported_to_channel_with_total_count(): void
    {
        User::create(['name' => 'Eski', 'phone' => '998900000001', 'password' => null, 'phone_verified_at' => now()]);

        $this->loginWithCode();

        Http::assertSent(function (Request $request) {
            return str_contains($request->url(), '/botTEST:TOKEN/sendMessage')
                && $request['chat_id'] === self::CHANNEL
                && str_contains($request['text'], 'Yangi foydalanuvchi')
                && str_contains($request['text'], '+' . self::PHONE)
                && str_contains($request['text'], 'Jami: <b>2</b> ta');
        });
    }

    public function test_existing_user_login_is_not_reported(): void
    {
        User::create(['name' => 'Ali', 'phone' => self::PHONE, 'password' => null, 'phone_verified_at' => now(), 'welcome_bonus_received' => true]);

        $this->loginWithCode();

        Http::assertNothingSent();
    }

    public function test_nothing_is_sent_when_channel_is_not_configured(): void
    {
        config(['services.telegram.signup_chat_id' => null]);

        $this->loginWithCode();

        Http::assertNothingSent();
    }

    public function test_old_register_flow_reports_once_after_phone_is_verified(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Vali', 'phone' => self::PHONE, 'password' => 'secret123', 'password_confirmation' => 'secret123',
        ])->assertCreated();

        Http::assertNothingSent();

        $code = OtpCode::where('phone', self::PHONE)->latest('id')->value('code');
        $this->postJson('/api/auth/verify-otp', ['phone' => self::PHONE, 'code' => $code])->assertOk();

        Http::assertSentCount(1);
    }
}
