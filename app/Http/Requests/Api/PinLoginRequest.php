<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Services\EmployeePinService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class PinLoginRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'pin' => ['required', 'string', 'digits:'.EmployeePinService::LENGTH],
            'device_name' => ['required', 'string', 'max:255'],
        ];
    }
}
