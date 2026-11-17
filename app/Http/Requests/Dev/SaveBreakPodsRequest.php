<?php

namespace App\Http\Requests\Dev;

use App\Models\MediaAsset;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates the Creative pods chosen for each of a Content's breaks. A break left without pods plays nothing.
 */
class SaveBreakPodsRequest extends FormRequest
{
    /**
     * /dev has no sign-in while it runs only locally (decision 0003).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Drops blank pod choices. Positions are submitted from 0 in break order.
     */
    protected function prepareForValidation(): void
    {
        $breaks = $this->input('breaks', []);

        if (! is_array($breaks)) {
            return;
        }

        ksort($breaks);

        $this->merge(['breaks' => array_map(
            fn (mixed $podIds): mixed => is_array($podIds)
                ? array_values(array_filter($podIds, fn (mixed $id): bool => $id !== null && $id !== ''))
                : $podIds,
            $breaks,
        )]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $content = $this->route('mediaAsset');
        $breakCount = $content instanceof MediaAsset ? $content->creativeBreaks()->count() : 0;

        return [
            'breaks' => ['present', 'array', function (string $attribute, mixed $value, Closure $fail) use ($breakCount): void {
                foreach (array_keys((array) $value) as $index) {
                    if (! is_int($index) || $index < 0 || $index >= $breakCount) {
                        $fail('This Content has fewer breaks than were submitted. Reload the page and try again.');

                        return;
                    }
                }
            }],
            'breaks.*' => ['array', 'list'],
            'breaks.*.*' => ['integer', Rule::exists('creative_pods', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'breaks.*.*.integer' => 'Choose a pod from the list.',
            'breaks.*.*.exists' => 'That pod no longer exists. Reload the page and choose again.',
        ];
    }

    /**
     * @return array<int, list<int>> Pod IDs in play order, keyed by break position from 1.
     */
    public function podIdsByPosition(): array
    {
        $byPosition = [];

        foreach ($this->validated('breaks') as $index => $podIds) {
            $byPosition[$index + 1] = array_map(intval(...), $podIds);
        }

        return $byPosition;
    }
}
