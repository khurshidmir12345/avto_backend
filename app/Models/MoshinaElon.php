<?php

namespace App\Models;

use App\Enums\ElonStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MoshinaElon extends Model
{
    protected $fillable = [
        'user_id',
        'category_id',
        'marka',
        'model',
        'yil',
        'probeg',
        'narx',
        'valyuta',
        'rang',
        'yoqilgi_turi',
        'uzatish_qutisi',
        'kraska_holati',
        'shahar',
        'latitude',
        'longitude',
        'location_address',
        'location_approx',
        'telefon',
        'tavsif',
        'holati',
        'bank_kredit',
        'general',
    ];

    protected function casts(): array
    {
        return [
            'narx' => 'decimal:2',
            'bank_kredit' => 'boolean',
            'general' => 'boolean',
            'yil' => 'integer',
            'probeg' => 'integer',
            'latitude' => 'float',
            'longitude' => 'float',
            'location_approx' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(CarImage::class, 'car_id')->orderBy('sort_order');
    }

    public function telegramSentMessages(): HasMany
    {
        return $this->hasMany(TelegramSentElon::class);
    }

    public function isSold(): bool
    {
        return $this->holati === ElonStatus::Sold->value;
    }

    /**
     * Narxni formatlangan ko'rinishda qaytaradi: $7 900 yoki 79 000 000 so'm.
     */
    public function getFormattedNarxAttribute(): string
    {
        $amount = number_format((float) $this->narx, 0, '.', ' ');

        return match ($this->valyuta) {
            'USD' => "\${$amount}",
            'UZS' => "{$amount} so'm",
            default => $amount,
        };
    }

    /**
     * Probegni formatlangan ko'rinishda: 62 000 km.
     */
    public function getFormattedProbegAttribute(): string
    {
        return number_format($this->probeg, 0, '.', ' ') . ' km';
    }

    /**
     * Chatda ko'rsatiladigan qisqa e'lon kartasi.
     */
    public function toChatCard(): array
    {
        $image = $this->relationLoaded('images') ? $this->images->sortBy('sort_order')->first() : null;

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'marka' => $this->marka,
            'model' => $this->model,
            'yil' => $this->yil,
            'narx' => $this->narx,
            'valyuta' => $this->valyuta,
            'holati' => $this->holati,
            'thumb' => $image?->thumb_url,
        ];
    }
}
