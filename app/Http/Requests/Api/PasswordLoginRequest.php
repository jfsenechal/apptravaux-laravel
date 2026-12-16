<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class PasswordLoginRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'max:180'],
            'password' => ['required', 'string'],
            'code' => ['nullable', 'string', 'digits:6'],
            'device_name' => ['required', 'string', 'max:255'],
        ];
    }
}
