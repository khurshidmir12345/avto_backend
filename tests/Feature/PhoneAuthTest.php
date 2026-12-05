<?php

namespace Tests\Feature;

use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PhoneAuthTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '998901234567';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.sms.enabled' => false]);
    }

    private function verifiedUser(?string $password = 'secret123'): User
    {
        return User::create([
            'name' => 'Ali',
            'phone' => self::PHONE,
            'password' => $password,
            'phone_verified_at' => now(),
            'welcome_bonus_received' => true,
        ]);
    }

    private function latestCode(): string
    {
        return OtpCode::where('phone', self::PHONE)->latest('id')->value('code');
    }

    public function test_new_phone_goes_to_otp_and_code_is_sent(): void
    {
        $this->postJson('/api/auth/phone', ['phone' => '+998 90 123 45 67'])
            ->assertOk()
            ->assertJsonPath('next_step', 'otp')
            ->assertJsonPath('is_registered', false)
            ->assertJsonPath('phone', self::PHONE)
            ->assertJsonStructure(['otp' => ['expires_in', 'resend_in', 'debug_code']]);

        $this->assertDatabaseCount('otp_codes', 1);
    }

    public function test_user_with_password_goes_to_password_step_without_sms(): void
    {
        $this->verifiedUser();

        $this->postJson('/api/auth/phone', ['phone' => self::PHONE])
            ->assertOk()
            ->assertJsonPath('next_step', 'password')
            ->assertJsonPath('is_registered', true)
            ->assertJsonMissingPath('otp');

        $this->assertDatabaseCount('otp_codes', 0);
    }

    public function test_repeated_phone_check_does_not_resend_within_cooldown(): void
    {
        $this->postJson('/api/auth/phone', ['phone' => self::PHONE])->assertOk();
        $this->postJson('/api/auth/phone', ['phone' => self::PHONE])->assertOk();

        $this->assertDatabaseCount('otp_codes', 1);

        $this->postJson('/api/auth/otp/send', ['phone' => self::PHONE])
            ->assertStatus(429)
            ->assertJsonStructure(['resend_in']);
    }

    public function test_verify_creates_new_user_without_password(): void
    {
        $this->postJson('/api/auth/phone', ['phone' => self::PHONE]);

        $this->postJson('/api/auth/otp/verify', ['phone' => self::PHONE, 'code' => $this->latestCode()])
            ->assertOk()
            ->assertJsonPath('is_new_user', true)
            ->assertJsonPath('user.has_password', false)
            ->assertJsonPath('user.phone', self::PHONE)
            ->assertJsonStructure(['token']);

        $user = User::where('phone', self::PHONE)->first();
        $this->assertNotNull($user->phone_verified_at);
        $this->assertFalse($user->hasPassword());
        $this->assertTrue($user->welcome_bonus_received);
    }

    public function test_wrong_code_is_limited_by_attempts(): void
    {
        $this->postJson('/api/auth/phone', ['phone' => self::PHONE]);
        $wrong = $this->latestCode() === '0000' ? '1111' : '0000';

        for ($i = 4; $i >= 1; $i--) {
            $this->postJson('/api/auth/otp/verify', ['phone' => self::PHONE, 'code' => $wrong])
                ->assertStatus(422)->assertJsonPath('attempts_left', $i);
        }

        $this->postJson('/api/auth/otp/verify', ['phone' => self::PHONE, 'code' => $wrong])
            ->assertStatus(422)->assertJsonPath('attempts_left', 0);

        // To'g'ri kod ham endi ishlamaydi
        $this->postJson('/api/auth/otp/verify', ['phone' => self::PHONE, 'code' => $this->latestCode()])
            ->assertStatus(422);
    }

    public function test_passwordless_user_sets_password_without_current_then_must_use_it(): void
    {
        $user = $this->verifiedUser(null);
        $token = $user->createToken('t')->plainTextToken;

        $this->withToken($token)
            ->putJson('/api/auth/password', ['password' => 'newpass123', 'password_confirmation' => 'newpass123'])
            ->assertOk()
            ->assertJsonPath('user.has_password', true);

        $this->assertTrue(Hash::check('newpass123', $user->fresh()->password));

        $this->postJson('/api/auth/phone', ['phone' => self::PHONE])->assertJsonPath('next_step', 'password');
        $this->postJson('/api/auth/login', ['phone' => self::PHONE, 'password' => 'newpass123'])
            ->assertOk()->assertJsonPath('user.has_password', true);
    }

    public function test_change_password_requires_current_password(): void
    {
        $user = $this->verifiedUser();
        $token = $user->createToken('t')->plainTextToken;

        $this->withToken($token)
            ->putJson('/api/auth/password', ['password' => 'newpass123', 'password_confirmation' => 'newpass123'])
            ->assertStatus(422);

        $this->withToken($token)
            ->putJson('/api/auth/password', [
                'current_password' => 'wrong',
                'password' => 'newpass123',
                'password_confirmation' => 'newpass123',
            ])->assertStatus(422);

        $this->withToken($token)
            ->putJson('/api/auth/password', [
                'current_password' => 'secret123',
                'password' => 'newpass123',
                'password_confirmation' => 'newpass123',
            ])->assertOk();

        $this->assertTrue(Hash::check('newpass123', $user->fresh()->password));
    }

    public function test_forgot_password_via_otp_allows_reset_without_current(): void
    {
        $user = $this->verifiedUser();
        $oldDevice = $user->createToken('old')->plainTextToken;

        $this->postJson('/api/auth/otp/send', ['phone' => self::PHONE])->assertOk();

        $token = $this->postJson('/api/auth/otp/verify', ['phone' => self::PHONE, 'code' => $this->latestCode()])
            ->assertOk()
            ->assertJsonPath('is_new_user', false)
            ->assertJsonPath('can_reset_password', true)
            ->json('token');

        $this->withToken($token)
            ->putJson('/api/auth/password', ['password' => 'resetpass1', 'password_confirmation' => 'resetpass1'])
            ->assertOk();

        $this->assertTrue(Hash::check('resetpass1', $user->fresh()->password));
        // Boshqa qurilmalar chiqarib yuboriladi
        $this->assertSame(1, $user->tokens()->count());
        $this->assertNotSame(explode('|', $oldDevice)[0], (string) $user->tokens()->first()->id);
    }

    public function test_banned_user_cannot_login_with_otp(): void
    {
        $user = $this->verifiedUser(null);
        $user->update(['is_banned' => true, 'ban_reason' => 'spam']);

        $this->postJson('/api/auth/phone', ['phone' => self::PHONE]);
        $this->postJson('/api/auth/otp/verify', ['phone' => self::PHONE, 'code' => $this->latestCode()])
            ->assertStatus(403);
    }

    public function test_debug_code_is_never_exposed_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->postJson('/api/auth/phone', ['phone' => self::PHONE])
            ->assertOk()
            ->assertJsonMissingPath('otp.debug_code');
    }
}
