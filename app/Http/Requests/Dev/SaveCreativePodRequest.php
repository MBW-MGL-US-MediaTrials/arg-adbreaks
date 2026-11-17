<?php

namespace App\Http\Requests\Dev;

use App\MediaAssetKind;
use App\Models\CreativePod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validates a Creative pod's description and its Creatives in play order.
 */
class SaveCreativePodRequest extends FormRequest
{
    /**
     * /dev has no sign-in while it runs only locally (decision 0003).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Trims the description and drops blank Creative choices, keeping the submitted order.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('description'))) {
            $this->merge(['description' => trim($this->input('description'))]);
        }

        $creatives = $this->input('creatives');

        if (is_array($creatives)) {
            $this->merge(['creatives' => array_values(array_filter($creatives, fn (mixed $id): bool => $id !== null && $id !== ''))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'description' => ['required', 'string', 'max:255'],
            'creatives' => ['required', 'array', 'list'],
            'creatives.*' => ['integer', Rule::exists('media_assets', 'id')->where('kind', MediaAssetKind::Creative->value)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'creatives.required' => 'Add at least one Creative.',
            'creatives.*.integer' => 'Choose a Creative from the list.',
            'creatives.*.exists' => 'Choose a Creative from the list.',
        ];
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('description')) {
                    return;
                }

                $pod = $this->route('creativePod');
                $description = (string) $this->input('description');
                $isTaken = CreativePod::query()
                    ->whereRaw('lower(description) = ?', [mb_strtolower($description)])
                    ->when($pod instanceof CreativePod, fn ($query) => $query->whereKeyNot($pod->id))
                    ->exists();

                if ($isTaken) {
                    $validator->errors()->add('description', "A Creative pod called {$description} already exists.");
                }
            },
        ];
    }

    /**
     * @return list<int> Creative IDs in play order.
     */
    public function creativeIds(): array
    {
        return array_map(intval(...), $this->validated('creatives'));
    }
}
