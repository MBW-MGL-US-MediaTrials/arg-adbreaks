<?php

namespace App\Http\Requests\Dev;

use App\ApprovedContent;
use App\Support\SeedImage;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a new 2:3 portrait thumbnail candidate for an approved Content.
 */
class SaveContentThumbnailCandidateRequest extends FormRequest
{
    /**
     * /dev has no sign-in while it runs only locally (decision 0003).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Each approved Content reports thumbnail errors in its own bag.
     */
    protected function prepareForValidation(): void
    {
        $this->errorBag = self::errorBagFor($this->route('content'));
    }

    public static function errorBagFor(ApprovedContent $content): string
    {
        return "contentThumbnail-{$content->value}";
    }

    /**
     * The catalog page the request came from, scrolled to the Content's candidates.
     */
    public static function returnUrlFor(ApprovedContent $content): string
    {
        return url()->previous().'#thumbnails-'.$content->value;
    }

    protected function getRedirectUrl(): string
    {
        return self::returnUrlFor($this->route('content'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'thumbnail' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'mimetypes:'.implode(',', SeedImage::MimeTypes), 'max:'.SaveContentThumbnailRequest::MaxImageKilobytes],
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
            'thumbnail.max' => 'The thumbnail must be '.(SaveContentThumbnailRequest::MaxImageKilobytes / 1024).' MB or smaller.',
        ];
    }
}
