<?php

namespace App\Http\Requests\Dev;

use App\Models\CreativePodLineup;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validates a Creative pod lineup's description and the pods chosen for each break number. A break left without pods plays nothing.
 */
class SaveCreativePodLineupRequest extends FormRequest
{
    public const int MaxBreaks = 99;

    /**
     * /dev has no sign-in while it runs only locally (decision 0003).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Trims the description and drops blank pod choices. Breaks are submitted from 0 in break order.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('description'))) {
            $this->merge(['description' => trim($this->input('description'))]);
        }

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
        return [
            'description' => ['required', 'string', 'max:255'],
            'breaks' => ['present', 'array', function (string $attribute, mixed $value, Closure $fail): void {
                foreach (array_keys((array) $value) as $index) {
                    if (! is_int($index) || $index < 0 || $index >= self::MaxBreaks) {
                        $fail('A lineup can have at most '.self::MaxBreaks.' breaks.');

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
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('description')) {
                    return;
                }

                $lineup = $this->route('creativePodLineup');
                $description = (string) $this->input('description');
                $isTaken = CreativePodLineup::query()
                    ->whereRaw('lower(description) = ?', [mb_strtolower($description)])
                    ->when($lineup instanceof CreativePodLineup, fn ($query) => $query->whereKeyNot($lineup->id))
                    ->exists();

                if ($isTaken) {
                    $validator->errors()->add('description', "A Creative pod lineup called {$description} already exists.");
                }
            },
        ];
    }

    /**
     * @return array<int, list<int>> Pod IDs in play order, keyed by break number from 1.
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
