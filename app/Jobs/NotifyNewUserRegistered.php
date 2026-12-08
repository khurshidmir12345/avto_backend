<?php

namespace App\Jobs;

use App\Models\TelegramBot;
use App\Models\User;
use App\Services\Telegram\TelegramApi;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Yangi ro'yxatdan o'tgan (telefoni birinchi marta tasdiqlangan) foydalanuvchi haqida
 * Telegram kanalga qisqa xabar yuboradi. Kanal: TELEGRAM_SIGNUP_CHAT_ID (bo'sh bo'lsa — o'chiq).
 * Javob qaytgandan keyin (dispatchAfterResponse) ishlaydi — kirish tezligiga ta'sir qilmaydi.
 */
class NotifyNewUserRegistered
{
    use Dispatchable;

    public function __construct(private readonly int $userId) {}

    public function handle(): void
    {
        try {
            $chatId = config('services.telegram.signup_chat_id');
            $bot = $chatId ? TelegramBot::supportBot() : null;
            $user = $bot ? User::find($this->userId) : null;

            if (! $user) {
                return;
            }

            (new TelegramApi($bot->token))->sendMessage($chatId, self::text($user));
        } catch (Throwable $e) {
            Log::warning('Yangi foydalanuvchi haqida Telegramga xabar yuborib bo\'lmadi', [
                'user_id' => $this->userId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public static function text(User $user): string
    {
        $total = User::whereNotNull('phone_verified_at')->count();
        $phone = '+' . ltrim((string) $user->phone, '+');

        return implode("\n", [
            '🆕 <b>Yangi foydalanuvchi</b>',
            '👤 ' . e($user->name),
            '📞 ' . e($phone),
            '🕒 ' . now()->timezone('Asia/Tashkent')->format('d.m.Y H:i'),
            '👥 Jami: <b>' . number_format($total, 0, '.', ' ') . '</b> ta',
        ]);
    }
}
