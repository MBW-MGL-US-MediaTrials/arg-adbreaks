<?php

namespace App\Http\Requests\Dev;

use App\MediaAssetKind;
use App\Models\TestCell;
use App\Support\SetupKey;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validates a test cell and its Creative lineup against the owner's rules (decision 0008).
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
     * Drops blank Creative choices and trailing empty positions, then numbers positions from 1 in submitted order.
     */
    protected function prepareForValidation(): void
    {
        $creativeBreaks = $this->input('breaks');

        if (! is_array($creativeBreaks)) {
            return;
        }

        ksort($creativeBreaks);
        $positions = array_values(array_map(
            fn (mixed $creativeIds): mixed => is_array($creativeIds)
                ? array_values(array_filter($creativeIds, fn (mixed $id): bool => $id !== null && $id !== ''))
                : $creativeIds,
            $creativeBreaks,
        ));

        while ($positions !== [] && end($positions) === []) {
            array_pop($positions);
        }

        $this->merge(['breaks' => $positions]);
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
            'breaks' => ['required', 'array', 'list'],
            'breaks.*' => ['required', 'array', 'list'],
            'breaks.*.*' => ['integer', Rule::exists('media_assets', 'id')->where('kind', MediaAssetKind::Creative->value)],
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
            'breaks.required' => 'Add at least one Creative to position 1.',
            'breaks.*.required' => 'Position :position needs at least one Creative. Control cells use filler.',
            'breaks.*.*.integer' => 'Choose a Creative from the list for position :position.',
            'breaks.*.*.exists' => 'Choose a Creative from the list for position :position.',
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

    /**
     * @return list<list<int>> Creative IDs in play order for each break position, starting with position 1.
     */
    public function lineup(): array
    {
        return array_map(
            fn (array $creativeIds): array => array_map(intval(...), $creativeIds),
            $this->validated('breaks'),
        );
    }
}
