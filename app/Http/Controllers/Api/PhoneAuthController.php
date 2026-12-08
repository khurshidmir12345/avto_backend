<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\NotifyNewUserRegistered;
use App\Http\Requests\Auth\PhoneOtpVerifyRequest;
use App\Http\Requests\Auth\PhoneRequest;
use App\Http\Resources\AuthUserResource;
use App\Services\Auth\PhoneAuthService;
use Illuminate\Http\JsonResponse;

/**
 * Yangi soddalashtirilgan kirish: avval faqat telefon raqam, keyin parol yoki SMS kod.
 */
class PhoneAuthController extends Controller
{
    public function __construct(private readonly PhoneAuthService $auth) {}

    /** POST /auth/phone — keyingi qadamni aniqlaydi; OTP kerak bo'lsa kodni darhol yuboradi. */
    public function check(PhoneRequest $request): JsonResponse
    {
        $phone = $request->validated('phone');
        $step = $this->auth->nextStep($phone);

        $response = [
            'phone' => $phone,
            'next_step' => $step,
            'is_registered' => $this->auth->isRegistered($phone),
        ];

        if ($step === PhoneAuthService::STEP_OTP) {
            $response['otp'] = $this->auth->sendOtp($phone, force: false);
        }

        return response()->json($response);
    }

    /** POST /auth/otp/send — kodni qayta yuborish yoki "parolni unutdim". */
    public function sendOtp(PhoneRequest $request): JsonResponse
    {
        $phone = $request->validated('phone');

        return response()->json([
            'message' => 'Tasdiqlash kodi yuborildi',
            'phone' => $phone,
            'otp' => $this->auth->sendOtp($phone),
        ]);
    }

    /** POST /auth/otp/verify — kodni tasdiqlaydi va token qaytaradi (yangi bo'lsa ro'yxatdan o'tkazadi). */
    public function verifyOtp(PhoneOtpVerifyRequest $request): JsonResponse
    {
        $result = $this->auth->verifyOtp($request->validated('phone'), $request->validated('code'));

        if ($result['is_new_user']) {
            NotifyNewUserRegistered::dispatchAfterResponse($result['user']->id);
        }

        return response()->json([
            'message' => $result['is_new_user'] ? 'Xush kelibsiz!' : 'Muvaffaqiyatli kirildi',
            'token' => $result['token'],
            'user' => new AuthUserResource($result['user']),
            'is_new_user' => $result['is_new_user'],
            'can_reset_password' => $result['can_reset_password'],
        ]);
    }
}
