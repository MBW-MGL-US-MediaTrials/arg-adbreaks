<?php

namespace App\Http\Requests;

use App\ApprovedContent;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMediaExperienceRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'respondent_id' => ['required', 'string', 'max:200'],
            'list' => ['nullable', 'string', 'max:200'],
            'test_cell_id' => ['required', 'string', 'max:100', 'exists:test_cells,test_cell_id'],
            'experience_id' => ['missing'],
            'content_id' => ['required', 'string', Rule::enum(ApprovedContent::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'content_id.enum' => 'Choose a content_id from the approved Content list.',
            'test_cell_id.exists' => 'Choose a test_cell_id from the configured Test Cell IDs.',
        ];
    }
}
