<?php

namespace App\Http\Controllers;

use App\Enums\BotType;
use App\Models\TelegramBot;
use App\Services\Support\SupportBotService;
use App\Services\TelegramBotService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Throwable;

class TelegramWebhookController extends Controller
{
    public function __construct(
        private readonly TelegramBotService $telegramBotService,
        private readonly SupportBotService $supportBotService,
    ) {}

    public function __invoke(Request $request, string $botType): Response
    {
        $bot = TelegramBot::where('bot_type', $botType)->first();

        if (! $bot) {
            return response('', 404);
        }

        try {
            match ($botType) {
                BotType::SetProfileBot->value => $this->telegramBotService->handleSetProfileBotMessage($request->all()),
                BotType::Support->value => $this->supportBotService->handleUpdate($bot, $request->all()),
                default => null,
            };
        } catch (Throwable $e) {
            // Telegram 200 olmasa update'ni qayta-qayta yuboradi — xatoni log qilib, 200 qaytaramiz.
            Log::error("Telegram webhook xatosi ({$botType})", [
                'error' => $e->getMessage(),
                'file' => $e->getFile() . ':' . $e->getLine(),
            ]);
        }

        return response('', 200);
    }
}
