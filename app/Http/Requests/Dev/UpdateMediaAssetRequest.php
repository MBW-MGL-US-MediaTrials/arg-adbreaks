<?php

namespace App\Http\Requests\Dev;

use App\ApprovedContent;
use App\MediaAssetKind;
use App\Models\MediaAsset;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMediaAssetRequest extends FormRequest
{
    /**
     * /dev has no sign-in while it runs only locally (decision 0003).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Each catalog row is its own form, so its errors go to a bag named for the row.
     */
    protected function prepareForValidation(): void
    {
        $this->errorBag = self::errorBagFor($this->route('mediaAsset'));
    }

    public static function errorBagFor(MediaAsset $mediaAsset): string
    {
        return "asset{$mediaAsset->id}";
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
            'content_id' => [
                'nullable',
                Rule::prohibitedIf($this->route('mediaAsset')->kind !== MediaAssetKind::Content),
                Rule::enum(ApprovedContent::class),
                Rule::unique('media_assets', 'content_id')->ignore($this->route('mediaAsset')),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'is_active' => 'active',
            'content_id' => 'Content ID',
        ];
    }

    protected function passedValidation(): void
    {
        $this->merge(['title' => trim((string) $this->input('title'))]);
    }
}
