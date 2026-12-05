<?php

namespace App\Http\Requests\Auth;

class PhoneOtpVerifyRequest extends PhoneRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'code' => ['required', 'string', 'regex:/^[0-9]{4}$/'],
        ];
    }

    public function messages(): array
    {
        return [
            ...parent::messages(),
            'code.required' => 'Kodni kiriting',
            'code.regex' => 'Kod 4 ta raqamdan iborat bo\'lishi kerak',
        ];
    }
}
