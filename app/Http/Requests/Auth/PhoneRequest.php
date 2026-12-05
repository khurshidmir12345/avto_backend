<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class PhoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['phone' => preg_replace('/\D/', '', (string) $this->input('phone'))]);
    }

    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'regex:/^998[0-9]{9}$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.required' => 'Telefon raqamni kiriting',
            'phone.regex' => 'Telefon raqam formati: 998XXXXXXXXX (12 ta raqam)',
        ];
    }
}
