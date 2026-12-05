<?php

namespace App\Jobs;

use App\Models\Message;
use App\Services\Support\AppChatBridge;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Ilovada Avto Vodiy'ga yozilgan xabarni admin Telegram'iga yetkazadi.
 * Javob qaytgandan keyin (dispatchAfterResponse) ishlaydi — API tezligiga ta'sir qilmaydi.
 */
class NotifySupportAboutAppMessage
{
    use Dispatchable;

    public function __construct(private readonly int $messageId) {}

    public function handle(AppChatBridge $bridge): void
    {
        try {
            $message = Message::with(['conversation', 'sender:id,name,phone'])->find($this->messageId);

            if ($message) {
                $bridge->notifyAdmin($message);
            }
        } catch (Throwable $e) {
            Log::warning('Support: ilova xabarini Telegramga yuborib bo\'lmadi', [
                'message_id' => $this->messageId,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
