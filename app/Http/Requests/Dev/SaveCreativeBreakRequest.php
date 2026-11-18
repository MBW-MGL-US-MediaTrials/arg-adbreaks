<?php

namespace App\Http\Requests\Dev;

use App\Models\CreativeBreak;
use App\Models\MediaAsset;
use App\Support\Timecode;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Validates one break time when marking a new break or editing an existing one.
 */
class SaveCreativeBreakRequest extends FormRequest
{
    /**
     * /dev has no sign-in while it runs only locally (decision 0003).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Each break row is its own edit form, so its errors go to a bag named for the break.
     */
    protected function prepareForValidation(): void
    {
        $creativeBreak = $this->route('creativeBreak');
        $this->errorBag = $creativeBreak instanceof CreativeBreak ? self::errorBagFor($creativeBreak) : 'mark';
    }

    public static function errorBagFor(CreativeBreak $creativeBreak): string
    {
        return "break{$creativeBreak->id}";
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'time' => ['required', 'string', 'max:20'],
            'source' => ['nullable', 'string', 'max:20'],
        ];
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $milliseconds = Timecode::toMilliseconds((string) $this->input('time'));

                if ($milliseconds === null) {
                    $validator->errors()->add('time', 'Enter a time such as 10:05.250 or 605.25.');

                    return;
                }

                /** @var MediaAsset $content */
                $content = $this->route('mediaAsset');

                if ($content->duration_seconds !== null && $milliseconds >= Timecode::fromSeconds($content->duration_seconds)) {
                    $validator->errors()->add('time', 'The break must be before the end of the Content ('.Timecode::format(Timecode::fromSeconds($content->duration_seconds)).').');

                    return;
                }

                $editing = $this->route('creativeBreak');
                $clash = $content->creativeBreaks()
                    ->when($editing instanceof CreativeBreak, fn ($query) => $query->whereKeyNot($editing->getKey()))
                    ->get()
                    ->first(fn (CreativeBreak $creativeBreak): bool => Timecode::fromSeconds($creativeBreak->at_seconds) === $milliseconds);

                if ($clash !== null) {
                    $validator->errors()->add('time', "Break {$clash->position} is already at ".Timecode::format($milliseconds).'.');
                }
            },
        ];
    }

    public function milliseconds(): int
    {
        return (int) Timecode::toMilliseconds((string) $this->validated('time'));
    }
}
