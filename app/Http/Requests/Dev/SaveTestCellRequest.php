<?php

namespace App\Http\Requests\Dev;

use App\Models\MediaExperience;
use App\Models\TestCell;
use App\Support\SetupKey;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validates a test cell against the owner's rules (decision 0008, DEC-20261117T224401Z-pine-frame).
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
        return [
            'test_cell_id' => ['required', 'string', 'regex:'.TestCell::SurveyIdPattern],
            'pause_creative_id' => ['required', 'integer', Rule::exists('pause_creatives', 'id')],
            'creative_pod_lineup_id' => ['required', 'integer', Rule::exists('creative_pod_lineups', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'test_cell_id.regex' => 'Use '.TestCell::SurveyIdRule.'.',
            'pause_creative_id.required' => 'Choose a pause Creative. Control cells use a filler from another brand.',
            'creative_pod_lineup_id.required' => 'Choose the Creative pod lineup this test cell plays at breaks.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['test_cell_id' => 'test cell ID', 'pause_creative_id' => 'pause Creative', 'creative_pod_lineup_id' => 'Creative pod lineup'];
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('test_cell_id')) {
                    return;
                }

                $testCellId = (string) $this->input('test_cell_id');
                $existing = $this->route('testCell');
                $existing = $existing instanceof TestCell ? $existing : null;

                if (SetupKey::hasBlockedWord($testCellId)) {
                    $validator->errors()->add('test_cell_id', 'Choose a test cell ID without “ad”, “ads”, or “advert”; ad blockers can block requests that carry them.');
                } elseif (TestCell::query()->whereRaw('lower(test_cell_id) = ?', [strtolower($testCellId)])->when($existing, fn ($query) => $query->whereKeyNot($existing->id))->exists()) {
                    $validator->errors()->add('test_cell_id', "Test cell ID {$testCellId} already exists.");
                } elseif ($existing !== null && $testCellId !== $existing->test_cell_id && MediaExperience::query()->where('test_cell_key', $existing->test_cell_id)->exists()) {
                    $validator->errors()->add('test_cell_id', "Participants were already assigned to {$existing->test_cell_id}, so its ID can’t change. Add a new test cell instead.");
                }
            },
        ];
    }
}
