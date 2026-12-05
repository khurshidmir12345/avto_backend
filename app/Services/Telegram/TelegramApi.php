<?php

namespace App\Services\Telegram;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Telegram Bot API uchun yupqa klient.
 * Har bir chaqiruv `result` ni yoki xatoda null qaytaradi (xato log qilinadi).
 */
class TelegramApi
{
    private const BASE_URL = 'https://api.telegram.org';

    public function __construct(private readonly string $token) {}

    public function call(string $method, array $params = []): ?array
    {
        $response = $this->send($method, $params);

        return $response?->json('result');
    }

    /**
     * Xato tavsifini ham qaytaruvchi variant: [result|null, errorDescription|null].
     */
    public function callWithError(string $method, array $params = []): array
    {
        $response = $this->send($method, $params);

        if ($response === null) {
            return [null, 'Telegram bilan aloqa yo\'q'];
        }

        if ($response->json('ok') !== true) {
            return [null, (string) $response->json('description', 'Noma\'lum xato')];
        }

        $result = $response->json('result');

        return [is_array($result) ? $result : ['value' => $result], null];
    }

    public function sendMessage(int|string $chatId, string $text, array $extra = []): ?array
    {
        return $this->call('sendMessage', [
            'chat_id' => $chatId,
            'text' => $text,
            'parse_mode' => 'HTML',
            'link_preview_options' => json_encode(['is_disabled' => true]),
            ...$extra,
        ]);
    }

    public function copyMessage(int|string $toChatId, int|string $fromChatId, int $messageId, array $extra = []): ?array
    {
        return $this->call('copyMessage', [
            'chat_id' => $toChatId,
            'from_chat_id' => $fromChatId,
            'message_id' => $messageId,
            ...$extra,
        ]);
    }

    public function sendPhotoFile(int|string $chatId, string $path, string $filename, ?string $caption = null): array
    {
        $response = $this->sendMultipart('sendPhoto', $chatId, 'photo', $path, $filename, $caption);

        if ($response === null) {
            return [null, 'Telegram bilan aloqa yo\'q'];
        }

        if ($response->json('ok') !== true) {
            return [null, (string) $response->json('description', 'Noma\'lum xato')];
        }

        return [$response->json('result'), null];
    }

    public function setReaction(int|string $chatId, int $messageId, string $emoji): void
    {
        $this->call('setMessageReaction', [
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'reaction' => json_encode([['type' => 'emoji', 'emoji' => $emoji]]),
        ]);
    }

    /**
     * Telegram fayl yo'lini oladi (1 soat amal qiladi, shuning uchun 50 daqiqa keshlanadi).
     */
    public function getFilePath(string $fileId): ?string
    {
        return Cache::remember('tg_file_path_' . md5($this->token . $fileId), now()->addMinutes(50), function () use ($fileId) {
            return $this->call('getFile', ['file_id' => $fileId])['file_path'] ?? null;
        });
    }

    public function fileDownloadUrl(string $filePath): string
    {
        return self::BASE_URL . "/file/bot{$this->token}/{$filePath}";
    }

    public function getMe(): ?array
    {
        return Cache::remember('tg_get_me_' . md5($this->token), now()->addDay(), fn () => $this->call('getMe'));
    }

    private function send(string $method, array $params): ?Response
    {
        try {
            $response = Http::timeout(15)
                ->asForm()
                ->post(self::BASE_URL . "/bot{$this->token}/{$method}", $params);
        } catch (Throwable $e) {
            Log::warning("Telegram {$method} ulanish xatosi", ['error' => $e->getMessage()]);

            return null;
        }

        if ($response->json('ok') !== true) {
            Log::warning("Telegram {$method} xatosi", [
                'status' => $response->status(),
                'description' => $response->json('description'),
            ]);
        }

        return $response;
    }

    private function sendMultipart(string $method, int|string $chatId, string $field, string $path, string $filename, ?string $caption): ?Response
    {
        try {
            $request = Http::timeout(60)->attach($field, fopen($path, 'r'), $filename);

            return $request->post(self::BASE_URL . "/bot{$this->token}/{$method}", array_filter([
                'chat_id' => $chatId,
                'caption' => $caption,
            ], fn ($v) => $v !== null && $v !== ''));
        } catch (Throwable $e) {
            Log::warning("Telegram {$method} yuklash xatosi", ['error' => $e->getMessage()]);

            return null;
        }
    }
}
