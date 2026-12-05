<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Faqat userning o'ziga qaytariladigan ma'lumot (has_password boshqalarga ko'rsatilmaydi).
 *
 * @mixin \App\Models\User
 */
class AuthUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'has_password' => $this->resource->hasPassword(),
        ];
    }
}
