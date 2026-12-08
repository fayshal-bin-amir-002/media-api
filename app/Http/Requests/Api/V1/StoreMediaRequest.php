<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\File;

class StoreMediaRequest extends FormRequest
{
    /**
     * Allowed file extensions (image, pdf, audio and video).
     *
     * @var list<string>
     */
    public const ALLOWED_EXTENSIONS = [
        'jpg', 'jpeg', 'png', 'gif', 'webp',
        'pdf',
        'mp3', 'wav', 'ogg', 'm4a', 'aac',
        'mp4', 'webm', 'mov',
    ];

    /**
     * Maximum file size in kilobytes.
     */
    public const MAX_SIZE_KB = 10240;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'file' => [
                'required',
                File::types(self::ALLOWED_EXTENSIONS)->max(self::MAX_SIZE_KB),
            ],
        ];
    }
}
