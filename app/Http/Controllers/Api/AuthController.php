<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Requests\Auth\VerifyOtpRequest;
use App\Http\Resources\AuthUserResource;
use App\Jobs\NotifyNewUserRegistered;
use App\Models\OtpCode;
use App\Models\User;
use App\Services\Auth\PhoneAuthService;
use App\Services\BalanceService;
use App\Services\SmsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use Throwable;

class AuthController extends Controller
{
    public function __construct(
        private readonly SmsService $smsService,
        private readonly BalanceService $balanceService,
        private readonly PhoneAuthService $phoneAuth,
    ) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $user = User::where('phone', $request->phone)->first();
        $isResend = $user !== null;

        if ($user && $user->phone_verified_at) {
            return response()->json([
                'message' => 'Bu telefon raqam allaqachon tasdiqlangan. Iltimos, login qiling.',
            ], 409);
        }

        if (!$user) {
            $user = User::create([
                'name' => $request->name,
                'phone' => $request->phone,
                'password' => $request->password,
            ]);
        } else {
            $user->update([
                'name' => $request->name,
                'password' => $request->password,
            ]);
        }

        $otp = $this->generateOtp($request->phone);

        try {
            $this->smsService->sendOtpCode($request->phone, $otp->code);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'OTP kodni SMS orqali yuborishda xatolik yuz berdi',
            ], 500);
        }

        return response()->json([
            'message' => 'Telefon raqamni tasdiqlash uchun OTP kod yuborildi',
            'phone' => $request->phone,
            'is_resend' => $isResend,
        ], $isResend ? 200 : 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('phone', $request->phone)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json([
                'message' => 'Telefon raqam yoki parol noto\'g\'ri',
            ], 401);
        }

        if ($user->is_banned) {
            return response()->json([
                'message' => 'Sizning hisobingiz bloklangan. Sabab: ' . ($user->ban_reason ?? 'Noma\'lum'),
            ], 403);
        }

        if (!$user->phone_verified_at) {
            return response()->json([
                'message' => 'Telefon raqam tasdiqlanmagan. Iltimos, avval ro\'yxatdan o\'ting.',
            ], 403);
        }

        if (!$user->welcome_bonus_received) {
            $user = $this->balanceService->giveWelcomeBonus($user);
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'message' => 'Muvaffaqiyatli kirildi',
            'token' => $token,
            'user' => new AuthUserResource($user),
        ]);
    }

    public function verifyOtp(VerifyOtpRequest $request): JsonResponse
    {
        $otp = OtpCode::where('phone', $request->phone)
            ->where('code', $request->code)
            ->where('used', false)
            ->latest()
            ->first();

        if (!$otp || !$otp->isValid()) {
            return response()->json([
                'message' => 'OTP kod noto\'g\'ri yoki muddati o\'tgan',
            ], 422);
        }

        $otp->update(['used' => true]);

        $user = User::where('phone', $request->phone)->first();

        if (!$user) {
            return response()->json([
                'message' => 'Foydalanuvchi topilmadi',
            ], 404);
        }

        $isNew = !$user->isPhoneVerified();
        $user->update(['phone_verified_at' => now()]);

        if ($isNew) {
            NotifyNewUserRegistered::dispatchAfterResponse($user->id);
        }

        if (!$user->welcome_bonus_received) {
            $user = $this->balanceService->giveWelcomeBonus($user);
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'message' => 'Telefon raqam muvaffaqiyatli tasdiqlandi',
            'token' => $token,
            'user' => new AuthUserResource($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Muvaffaqiyatli chiqildi',
        ]);
    }

    public function user(Request $request): JsonResponse
    {
        return response()->json([
            'user' => new AuthUserResource($request->user()),
            'app_config' => [
                'balance_topup_enabled' => filter_var(env('BALANCE_TOPUP_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
            ],
        ]);
    }

    public function updateProfile(UpdateProfileRequest $request): JsonResponse
    {
        $request->user()->update([
            'name' => $request->name,
        ]);

        return response()->json([
            'message' => 'Profil muvaffaqiyatli yangilandi',
            'user' => new AuthUserResource($request->user()->fresh()),
        ]);
    }

    public function uploadAvatar(Request $request): JsonResponse
    {
        $request->validate([
            'avatar' => ['required', 'image', 'mimes:jpeg,jpg,png,webp,gif,bmp,heic,heif,tiff', 'max:10240'],
        ], [
            'avatar.required' => 'Avatar rasmi yuborilishi kerak',
            'avatar.image' => 'Avatar fayli rasm bo\'lishi kerak',
            'avatar.mimes' => 'Rasm formati noto\'g\'ri',
            'avatar.max' => 'Avatar maksimum 10MB bo\'lishi kerak',
        ]);

        $user = $request->user();
        $disk = config('moshina_elon.images.disk', 'r2');
        $pathPrefix = config('moshina_elon.images.path_prefix_avatar', 'avatars');
        $path = $request->file('avatar')->store("{$pathPrefix}/{$user->id}", $disk);

        if (!$path) {
            return response()->json([
                'message' => 'Rasm yuklashda xatolik yuz berdi',
            ], 500);
        }

        if (!empty($user->avatar_path)) {
            try {
                Storage::disk($user->avatar_disk ?: $disk)->delete($user->avatar_path);
            } catch (Throwable) {
                // Ignore delete errors for old avatar
            }
        }

        $user->update([
            'avatar_path' => $path,
            'avatar_disk' => $disk,
        ]);

        return response()->json([
            'message' => 'Profil rasmi muvaffaqiyatli yuklandi',
            'user' => new AuthUserResource($user->fresh()),
        ]);
    }

    /**
     * Parol o'rnatish / o'zgartirish.
     * Joriy parol faqat user paroli bo'lsa va "parolni unutdim" oynasi ochiq bo'lmasa talab qilinadi.
     */
    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $user = $request->user();
        $token = $user->currentAccessToken();
        $tokenId = $token instanceof PersonalAccessToken ? (int) $token->id : null;

        if (!$this->phoneAuth->canSetPasswordWithoutCurrent($user, $tokenId)) {
            if (!$request->filled('current_password')) {
                return response()->json(['message' => 'Joriy parolni kiriting'], 422);
            }

            if (!Hash::check($request->current_password, $user->password)) {
                return response()->json(['message' => 'Joriy parol noto\'g\'ri'], 422);
            }
        }

        $hadPassword = $user->hasPassword();
        $this->phoneAuth->setPassword($user, $request->password, $tokenId);

        return response()->json([
            'message' => $hadPassword ? 'Parol muvaffaqiyatli o\'zgartirildi' : 'Parol o\'rnatildi',
            'user' => new AuthUserResource($user->fresh()),
        ]);
    }

    public function deleteProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $user->tokens()->delete();

        $user->delete();

        return response()->json([
            'message' => 'Profil muvaffaqiyatli o\'chirildi',
        ]);
    }

    private function generateOtp(string $phone): OtpCode
    {
        OtpCode::where('phone', $phone)
            ->where('used', false)
            ->update(['used' => true]);

        return OtpCode::create([
            'phone' => $phone,
            'code' => str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT),
            'expires_at' => now()->addMinutes(5),
        ]);
    }
}
