<?php

namespace App\Http\Requests\Dev;

use App\MediaAssetKind;
use App\Models\MediaAsset;
use App\Support\SeedImage;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Validates a new or replacement 2:3 portrait thumbnail for a Content.
 */
class SaveContentThumbnailRequest extends FormRequest
{
    public const int MaxImageKilobytes = 4096;

    /**
     * /dev has no sign-in while it runs only locally (decision 0003).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Each catalog row reports thumbnail errors in its own bag.
     */
    protected function prepareForValidation(): void
    {
        $this->errorBag = self::errorBagFor($this->route('mediaAsset'));
    }

    public static function errorBagFor(MediaAsset $mediaAsset): string
    {
        return "thumbnail{$mediaAsset->id}";
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'thumbnail' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'mimetypes:'.implode(',', SeedImage::MimeTypes), 'max:'.self::MaxImageKilobytes],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'thumbnail.mimes' => 'Upload a JPEG, PNG, or WebP image.',
            'thumbnail.mimetypes' => 'Upload a JPEG, PNG, or WebP image.',
            'thumbnail.max' => 'The thumbnail must be '.(self::MaxImageKilobytes / 1024).' MB or smaller.',
        ];
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->route('mediaAsset')->kind !== MediaAssetKind::Content) {
                    $validator->errors()->add('thumbnail', 'Only Content has a thumbnail.');
                }

                // Approved Content chooses among thumbnail candidates instead (decision 0011).
                if ($this->route('mediaAsset')->content_id !== null) {
                    $validator->errors()->add('thumbnail', 'Approved Content uses its thumbnail candidates.');
                }
            },
        ];
    }
}
