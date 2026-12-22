<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Models\FollowUp;
use App\Models\Intervention;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Same rules as the follow-up form of the panel.
 */
final class SaveFollowUpRequest extends FormRequest
{
    public function authorize(): bool
    {
        $followUp = $this->route('followUp');

        return $followUp instanceof FollowUp
            ? Gate::allows('view', $this->route('intervention')) && Gate::allows('update', $followUp)
            : Gate::allows('create', [FollowUp::class, $this->route('intervention')]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'content' => ['required', 'string', 'max:10000'],
        ];
    }

    public function intervention(): Intervention
    {
        /** @var Intervention $intervention */
        $intervention = $this->route('intervention');

        return $intervention;
    }
}
