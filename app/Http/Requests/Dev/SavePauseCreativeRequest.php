<?php

namespace App\Http\Requests\Dev;

use App\Models\PauseCreative;
use App\Support\SetupKey;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Validates a new pause Creative, or a new label, fill colour or replacement image for an existing one.
 */
class SavePauseCreativeRequest extends FormRequest
{
    public const int MaxImageKilobytes = 2048;

    /**
     * /dev has no sign-in while it runs only locally (decision 0003).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The add form and each listed pause Creative report errors in their own bag.
     */
    protected function prepareForValidation(): void
    {
        $pause = $this->route('pauseCreative');
        $this->errorBag = $pause instanceof PauseCreative ? self::errorBagFor($pause) : 'add';

        if (is_string($this->input('fill_color'))) {
            $this->merge(['fill_color' => strtolower(trim($this->input('fill_color')))]);
        }
    }

    public static function errorBagFor(PauseCreative $pause): string
    {
        return "pause{$pause->id}";
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $isNew = ! $this->route('pauseCreative') instanceof PauseCreative;

        return [
            ...$isNew ? ['key' => ['required', 'string', 'regex:'.SetupKey::Pattern]] : [],
            'label' => ['required', 'string', 'max:255'],
            'fill_color' => ['required', 'string', 'regex:'.PauseCreative::FillColorPattern],
            'image' => [$isNew ? 'required' : 'nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:'.self::MaxImageKilobytes, 'dimensions:ratio=6/5'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'key.regex' => 'Use '.SetupKey::Rule.'.',
            'fill_color.regex' => 'Choose a fill colour such as #091125.',
            'image.mimes' => 'Upload a JPEG, PNG, or WebP image.',
            'image.mimetypes' => 'Upload a JPEG, PNG, or WebP image.',
            'image.max' => 'The image must be '.(self::MaxImageKilobytes / 1024).' MB or smaller.',
            'image.dimensions' => 'The image must be 6:5, for example 5184 × 4320 px.',
        ];
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('key') || $this->route('pauseCreative') instanceof PauseCreative) {
                    return;
                }

                $key = (string) $this->input('key');

                if (SetupKey::hasBlockedWord($key)) {
                    $validator->errors()->add('key', 'Choose a key without “ad”, “ads”, or “advert”; ad blockers block files named with them.');
                } elseif (PauseCreative::query()->whereRaw('lower(key) = ?', [strtolower($key)])->exists()) {
                    $validator->errors()->add('key', "A pause Creative with the key {$key} already exists.");
                }
            },
        ];
    }
}
