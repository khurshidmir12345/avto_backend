<?php

namespace App\Services\Auth;

use App\Models\OtpCode;
use App\Models\User;
use App\Services\BalanceService;
use App\Services\SmsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Telefon raqam orqali kirish oqimi:
 *  - paroli bor tasdiqlangan user  -> parol bilan kiradi
 *  - yangi yoki parolsiz user      -> SMS kod bilan kiradi (yangi bo'lsa yaratiladi)
 *  - parolni unutgan user          -> SMS kod bilan kiradi va qisqa muddat joriy parolsiz yangi parol qo'ya oladi
 */
class PhoneAuthService
{
    public const STEP_PASSWORD = 'password';
    public const STEP_OTP = 'otp';

    public const OTP_TTL_SECONDS = 300;
    public const OTP_RESEND_COOLDOWN_SECONDS = 60;
    public const OTP_MAX_ATTEMPTS = 5;
    public const PASSWORD_RESET_WINDOW_SECONDS = 900;

    public function __construct(
        private readonly SmsService $smsService,
        private readonly BalanceService $balanceService,
    ) {}

    public function nextStep(string $phone): string
    {
        $user = User::where('phone', $phone)->first();

        return $user && $user->isPhoneVerified() && $user->hasPassword()
            ? self::STEP_PASSWORD
            : self::STEP_OTP;
    }

    public function isRegistered(string $phone): bool
    {
        return User::where('phone', $phone)->whereNotNull('phone_verified_at')->exists();
    }

    /**
     * Kod yuboradi. Agar oldingi kod hali yangi bo'lsa (cooldown), yangisini yubormaydi
     * va $force=false bo'lsa jim qaytadi, aks holda 429 beradi.
     *
     * @return array{expires_in:int, resend_in:int, debug_code?:string}
     */
    public function sendOtp(string $phone, bool $force = true): array
    {
        $latest = $this->latestActiveOtp($phone);
        $resendIn = $latest ? $this->resendIn($latest) : 0;

        if ($resendIn > 0) {
            if ($force) {
                throw new AuthFlowException(
                    "Kodni qayta yuborish uchun {$resendIn} soniya kuting",
                    429,
                    ['resend_in' => $resendIn],
                );
            }

            return $this->otpMeta($latest);
        }

        OtpCode::where('phone', $phone)->where('used', false)->update(['used' => true]);

        $otp = OtpCode::create([
            'phone' => $phone,
            'code' => str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT),
            'expires_at' => now()->addSeconds(self::OTP_TTL_SECONDS),
        ]);

        try {
            $this->smsService->sendOtpCode($phone, $otp->code);
        } catch (Throwable $e) {
            report($e);
            $otp->update(['used' => true]);

            throw new AuthFlowException('SMS yuborishda xatolik yuz berdi. Birozdan so\'ng urinib ko\'ring', 503);
        }

        return $this->otpMeta($otp);
    }

    /**
     * Kodni tekshiradi, kerak bo'lsa userni yaratadi va token beradi.
     *
     * @return array{user: User, token: string, is_new_user: bool, can_reset_password: bool}
     */
    public function verifyOtp(string $phone, string $code): array
    {
        $otp = $this->latestActiveOtp($phone);

        if (!$otp) {
            throw new AuthFlowException('Kod muddati o\'tgan. Yangi kod so\'rang', 422);
        }

        if (!hash_equals($otp->code, $code)) {
            $otp->increment('attempts');
            $left = self::OTP_MAX_ATTEMPTS - $otp->attempts;

            if ($left <= 0) {
                $otp->update(['used' => true]);

                throw new AuthFlowException('Urinishlar tugadi. Yangi kod so\'rang', 422, ['attempts_left' => 0]);
            }

            throw new AuthFlowException("Kod noto'g'ri. Yana {$left} ta urinish qoldi", 422, ['attempts_left' => $left]);
        }

        return DB::transaction(function () use ($otp, $phone) {
            $otp->update(['used' => true]);

            $user = User::where('phone', $phone)->lockForUpdate()->first();
            $isNew = !$user || !$user->isPhoneVerified();

            if (!$user) {
                $user = User::create([
                    'name' => 'Foydalanuvchi ' . substr($phone, -4),
                    'phone' => $phone,
                    'password' => null,
                ]);
            }

            $this->ensureNotBanned($user);

            if (!$user->isPhoneVerified()) {
                $user->update(['phone_verified_at' => now()]);
            }

            if (!$user->welcome_bonus_received) {
                $user = $this->balanceService->giveWelcomeBonus($user);
            }

            $newToken = $user->createToken('auth_token');
            $canResetPassword = $user->hasPassword();

            if ($canResetPassword) {
                Cache::put(
                    $this->resetKey($newToken->accessToken->id),
                    true,
                    self::PASSWORD_RESET_WINDOW_SECONDS,
                );
            }

            return [
                'user' => $user->fresh(),
                'token' => $newToken->plainTextToken,
                'is_new_user' => $isNew,
                'can_reset_password' => $canResetPassword,
            ];
        });
    }

    /**
     * Joriy parolsiz parol o'rnatish mumkinmi: paroli yo'q bo'lsa yoki
     * shu token SMS kod orqali yaqinda olingan bo'lsa ("parolni unutdim").
     */
    public function canSetPasswordWithoutCurrent(User $user, ?int $tokenId): bool
    {
        if (!$user->hasPassword()) {
            return true;
        }

        return $tokenId !== null && Cache::get($this->resetKey($tokenId), false);
    }

    public function setPassword(User $user, string $password, ?int $tokenId): void
    {
        $user->update(['password' => $password]);

        if ($tokenId !== null) {
            Cache::forget($this->resetKey($tokenId));
        }

        // Boshqa qurilmalardagi sessiyalar yopiladi, joriy sessiya qoladi
        $user->tokens()->when($tokenId, fn ($q) => $q->where('id', '!=', $tokenId))->delete();
    }

    public function ensureNotBanned(User $user): void
    {
        if ($user->is_banned) {
            throw new AuthFlowException(
                'Sizning hisobingiz bloklangan. Sabab: ' . ($user->ban_reason ?? 'Noma\'lum'),
                403,
            );
        }
    }

    private function latestActiveOtp(string $phone): ?OtpCode
    {
        return OtpCode::where('phone', $phone)
            ->where('used', false)
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();
    }

    private function resendIn(OtpCode $otp): int
    {
        $elapsed = (int) $otp->created_at->diffInSeconds(now(), true);

        return max(0, self::OTP_RESEND_COOLDOWN_SECONDS - $elapsed);
    }

    private function otpMeta(OtpCode $otp): array
    {
        $meta = [
            'expires_in' => max(0, (int) now()->diffInSeconds($otp->expires_at, false)),
            'resend_in' => $this->resendIn($otp),
        ];

        // Faqat dev/test muhitda va SMS o'chiq bo'lsa — kodni sinash uchun qaytaramiz
        if (!app()->isProduction() && !config('services.sms.enabled', false)) {
            $meta['debug_code'] = $otp->code;
        }

        return $meta;
    }

    private function resetKey(int $tokenId): string
    {
        return "auth:password-reset:{$tokenId}";
    }
}
