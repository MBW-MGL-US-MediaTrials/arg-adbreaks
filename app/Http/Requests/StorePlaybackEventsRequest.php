<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePlaybackEventsRequest extends FormRequest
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
            'page_id' => ['required', 'ulid'],
            'complete' => ['sometimes', 'boolean'],
            'events' => ['required', 'array', 'min:1', 'max:100'],
            'events.*' => ['required', 'array:sequence,event,elapsed_ms,content_ms,pause_visible_ms,pause_creative_appeared,position_seconds,creative_id,document_visible,focused,fullscreen,intersection_ratio,player_width,player_height,viewport_width,viewport_height'],
            'events.*.sequence' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'events.*.event' => ['required', Rule::in([
                'ready', 'play', 'playing', 'pause', 'seeking', 'seeked', 'ended', 'waiting', 'error',
                'creative_start', 'creative_completed', 'creative_skip', 'creative_error',
                'pause_creative_shown', 'pause_creative_hidden', 'pause_prompt_shown',
                'visibility', 'focus', 'blur', 'resize', 'fullscreen', 'heartbeat', 'pagehide', 'continue',
            ])],
            'events.*.elapsed_ms' => ['required', 'integer', 'min:0', 'max:86400000'],
            'events.*.content_ms' => ['required', 'integer', 'min:0', 'max:86400000'],
            'events.*.pause_visible_ms' => ['required', 'integer', 'min:0', 'max:86400000'],
            'events.*.pause_creative_appeared' => ['required', 'boolean'],
            'events.*.position_seconds' => ['required', 'numeric', 'min:0', 'max:86400'],
            'events.*.creative_id' => ['nullable', 'string', 'max:100'],
            'events.*.document_visible' => ['required', 'boolean'],
            'events.*.focused' => ['required', 'boolean'],
            'events.*.fullscreen' => ['required', 'boolean'],
            'events.*.intersection_ratio' => ['required', 'numeric', 'min:0', 'max:1'],
            'events.*.player_width' => ['required', 'integer', 'min:0', 'max:100000'],
            'events.*.player_height' => ['required', 'integer', 'min:0', 'max:100000'],
            'events.*.viewport_width' => ['required', 'integer', 'min:0', 'max:100000'],
            'events.*.viewport_height' => ['required', 'integer', 'min:0', 'max:100000'],
        ];
    }
}
