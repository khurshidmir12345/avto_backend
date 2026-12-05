<?php

namespace App\Services\Telegram;

/**
 * Telegram `Message` obyektidan saqlash uchun kerakli maydonlarni ajratadi.
 */
final class TelegramMessageParser
{
    /** Caption qo'shsa bo'ladigan media turlari (copyMessage caption bilan). */
    public const CAPTIONABLE = ['photo', 'video', 'document', 'audio', 'voice', 'animation'];

    private const LABELS = [
        'text' => '',
        'photo' => '🖼 Rasm',
        'video' => '🎬 Video',
        'video_note' => '⏺ Video xabar',
        'voice' => '🎤 Ovozli xabar',
        'audio' => '🎵 Audio',
        'document' => '📎 Fayl',
        'animation' => '🎞 GIF',
        'sticker' => '🙂 Stiker',
        'location' => '📍 Joylashuv',
        'contact' => '👤 Kontakt',
        'poll' => '📊 So\'rovnoma',
        'dice' => '🎲 Dice',
        'unknown' => '✉️ Xabar',
    ];

    /**
     * @return array{type: string, text: ?string, file_id: ?string, file_name: ?string, mime: ?string}
     */
    public static function parse(array $message): array
    {
        $text = $message['text'] ?? $message['caption'] ?? null;

        if (isset($message['text'])) {
            return self::result('text', $text);
        }

        if (! empty($message['photo'])) {
            $largest = collect($message['photo'])->sortByDesc(fn ($p) => $p['file_size'] ?? ($p['width'] ?? 0))->first();

            return self::result('photo', $text, $largest['file_id'] ?? null, null, 'image/jpeg');
        }

        foreach (['video', 'video_note', 'voice', 'audio', 'document', 'animation', 'sticker'] as $type) {
            if (! empty($message[$type])) {
                $file = $message[$type];
                $mime = $file['mime_type'] ?? match ($type) {
                    'sticker' => ($file['is_video'] ?? false) ? 'video/webm' : (($file['is_animated'] ?? false) ? 'application/x-tgsticker' : 'image/webp'),
                    'video_note' => 'video/mp4',
                    default => null,
                };
                $caption = $type === 'sticker' ? ($file['emoji'] ?? null) : $text;

                return self::result($type, $caption, $file['file_id'] ?? null, $file['file_name'] ?? null, $mime);
            }
        }

        if (! empty($message['location'])) {
            $loc = $message['location'];

            return self::result('location', "https://maps.google.com/?q={$loc['latitude']},{$loc['longitude']}");
        }

        if (! empty($message['contact'])) {
            $c = $message['contact'];

            return self::result('contact', trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? '')) . ' ' . ($c['phone_number'] ?? ''));
        }

        if (! empty($message['poll'])) {
            return self::result('poll', $message['poll']['question'] ?? null);
        }

        if (! empty($message['dice'])) {
            return self::result('dice', ($message['dice']['emoji'] ?? '🎲') . ' ' . ($message['dice']['value'] ?? ''));
        }

        return self::result('unknown', $text);
    }

    public static function label(string $type): string
    {
        return self::LABELS[$type] ?? self::LABELS['unknown'];
    }

    /**
     * Suhbatlar ro'yxati uchun qisqa matn.
     */
    public static function preview(string $type, ?string $text, int $limit = 80): string
    {
        $label = self::label($type);
        $text = trim((string) $text);
        $preview = $label !== '' && $text !== '' ? "{$label}: {$text}" : ($label ?: $text);

        return mb_strimwidth($preview, 0, $limit, '…');
    }

    private static function result(string $type, ?string $text, ?string $fileId = null, ?string $fileName = null, ?string $mime = null): array
    {
        return [
            'type' => $type,
            'text' => $text,
            'file_id' => $fileId,
            'file_name' => $fileName,
            'mime' => $mime,
        ];
    }
}
