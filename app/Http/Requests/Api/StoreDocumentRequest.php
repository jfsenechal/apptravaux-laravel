<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Models\Document;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Same file types and size as the upload of the panel. The type is read from the content of the file.
 */
final class StoreDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', [Document::class, $this->route('intervention')]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimetypes:'.implode(',', Document::ACCEPTED_TYPES), 'max:'.Document::MAX_KILOBYTES],
        ];
    }
}
