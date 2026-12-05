<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupportMessage extends Model
{
    public const DIRECTION_IN = 'in';
    public const DIRECTION_OUT = 'out';

    public const SOURCE_TELEGRAM = 'telegram';
    public const SOURCE_PANEL = 'panel';

    /** Brauzerda to'g'ridan-to'g'ri ko'rsatsa bo'ladigan media turlari. */
    public const PREVIEWABLE_TYPES = ['photo', 'sticker', 'voice', 'audio', 'video', 'video_note', 'animation'];

    protected $fillable = [
        'support_chat_id',
        'direction',
        'type',
        'text',
        'file_id',
        'file_name',
        'mime',
        'telegram_message_id',
        'admin_id',
        'source',
    ];

    protected function casts(): array
    {
        return [
            'telegram_message_id' => 'integer',
        ];
    }

    public function chat(): BelongsTo
    {
        return $this->belongsTo(SupportChat::class, 'support_chat_id');
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function isIncoming(): bool
    {
        return $this->direction === self::DIRECTION_IN;
    }

    public function hasFile(): bool
    {
        return ! empty($this->file_id);
    }

    public function getMediaUrlAttribute(): ?string
    {
        return $this->hasFile() ? route('admin.support.media', $this) : null;
    }
}
