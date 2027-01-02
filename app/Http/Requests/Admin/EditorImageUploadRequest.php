<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Upload from the admin editor. Jodit posts files[0], files[1], …; JPEG, PNG and WebP only (GIF would lose
 * its animation in WebP, SVG can carry scripts). Errors use Jodit's answer envelope so the editor shows them.
 */
class EditorImageUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('employees') !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'files' => ['required', 'array', 'min:1', 'max:'.(int) config('media_storage.editor_images.max_files', 10)],
            'files.*' => [
                'required',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:'.(int) config('media_storage.editor_images.max_upload_kb', 10240),
                'dimensions:max_width=12000,max_height=12000',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $megabytes = max(1, (int) round((int) config('media_storage.editor_images.max_upload_kb', 10240) / 1024));

        return [
            'files.required' => __('admin.rich_editor.upload_none'),
            'files.max' => __('admin.rich_editor.upload_too_many', ['count' => (int) config('media_storage.editor_images.max_files', 10)]),
            'files.*.image' => __('admin.rich_editor.upload_type'),
            'files.*.mimes' => __('admin.rich_editor.upload_type'),
            'files.*.max' => __('admin.rich_editor.upload_size', ['size' => $megabytes]),
            'files.*.dimensions' => __('admin.rich_editor.upload_dimensions'),
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'data' => ['messages' => array_values(array_unique($validator->errors()->all()))],
        ], 422));
    }
}
