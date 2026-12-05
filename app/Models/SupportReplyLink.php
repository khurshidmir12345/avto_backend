<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Admin Telegram chatidagi xabar qaysi suhbatga tegishli ekanini saqlaydi.
 * Admin shu xabarga reply qilsa, javob to'g'ri foydalanuvchiga boradi.
 */
class SupportReplyLink extends Model
{
    public const TARGET_SUPPORT_CHAT = 'support_chat';
    public const TARGET_CONVERSATION = 'conversation';

    public const UPDATED_AT = null;

    protected $fillable = [
        'admin_chat_id',
        'admin_message_id',
        'target_type',
        'target_id',
    ];

    protected function casts(): array
    {
        return [
            'admin_chat_id' => 'integer',
            'admin_message_id' => 'integer',
            'target_id' => 'integer',
        ];
    }

    public static function remember(int|string $adminChatId, ?int $adminMessageId, string $targetType, int $targetId): void
    {
        if (! $adminMessageId) {
            return;
        }

        static::query()->updateOrCreate(
            ['admin_chat_id' => (int) $adminChatId, 'admin_message_id' => $adminMessageId],
            ['target_type' => $targetType, 'target_id' => $targetId],
        );
    }

    public static function resolve(int|string $adminChatId, int $adminMessageId): ?self
    {
        return static::query()
            ->where('admin_chat_id', (int) $adminChatId)
            ->where('admin_message_id', $adminMessageId)
            ->first();
    }
}
