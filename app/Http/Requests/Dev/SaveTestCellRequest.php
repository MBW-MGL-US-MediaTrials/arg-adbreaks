<?php

namespace App\Http\Requests\Dev;

use App\Models\TestCell;
use App\Support\SetupKey;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validates a test cell against the owner's rules (decision 0008).
 */
class SaveTestCellRequest extends FormRequest
{
    /**
     * /dev has no sign-in while it runs only locally (decision 0003).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $isNew = ! $this->route('testCell') instanceof TestCell;

        return [
            ...$isNew ? ['key' => ['required', 'string', 'regex:'.SetupKey::Pattern]] : [],
            'label' => ['required', 'string', 'max:255'],
            'pause_creative_id' => ['required', 'integer', Rule::exists('pause_creatives', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'key.regex' => 'Use '.SetupKey::Rule.'.',
            'pause_creative_id.required' => 'Choose a pause Creative. Control cells use a filler from another brand.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['pause_creative_id' => 'pause Creative'];
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('key') || $this->route('testCell') instanceof TestCell) {
                    return;
                }

                $key = (string) $this->input('key');

                if (SetupKey::hasBlockedWord($key)) {
                    $validator->errors()->add('key', 'Choose a key without “ad”, “ads”, or “advert”; ad blockers can block requests that carry them.');
                } elseif (TestCell::query()->whereRaw('lower(key) = ?', [strtolower($key)])->exists()) {
                    $validator->errors()->add('key', "A test cell with the key {$key} already exists.");
                }
            },
        ];
    }
}
