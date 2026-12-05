<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SupportMessage;
use App\Services\Support\SupportBotService;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Support xabarlaridagi Telegram fayllarini admin panelga proxy qiladi
 * (bot token brauzerga chiqmasligi uchun).
 */
class SupportMediaController extends Controller
{
    public function __invoke(SupportMessage $message): StreamedResponse
    {
        $bot = SupportBotService::bot();

        abort_unless($bot && $message->hasFile(), 404, 'Media topilmadi');

        $api = SupportBotService::api($bot);
        $filePath = $api->getFilePath($message->file_id);

        abort_unless($filePath, 404, 'Fayl Telegram\'da topilmadi (20 MB dan katta bo\'lishi mumkin)');

        $response = Http::timeout(60)->withOptions(['stream' => true])->get($api->fileDownloadUrl($filePath));

        abort_unless($response->successful(), 502, 'Faylni yuklab bo\'lmadi');

        $body = $response->toPsrResponse()->getBody();
        $filename = $message->file_name ?: basename($filePath);
        $mime = $message->mime ?: ($response->header('Content-Type') ?: 'application/octet-stream');

        return response()->stream(function () use ($body) {
            while (! $body->eof()) {
                echo $body->read(65536);
                flush();
            }
        }, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="' . addslashes($filename) . '"',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
