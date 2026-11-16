<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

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
            'id' => ['required', 'string', 'max:200'],
            'list' => ['nullable', 'string', 'max:200'],
            'test_cell' => ['required', 'string', 'max:100', 'exists:test_cells,key'],
            'content' => ['required', 'regex:/^[0-9]{1,20}$/'],
        ];
    }
}
