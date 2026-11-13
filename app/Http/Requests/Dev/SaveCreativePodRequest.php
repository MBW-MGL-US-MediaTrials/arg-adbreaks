<?php

namespace App\Http\Requests\Dev;

use App\Models\CreativePod;
use App\Models\MediaAsset;
use App\Support\Timecode;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Validates one pod time when marking a new pod or editing an existing one.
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
     * Each pod row is its own edit form, so its errors go to a bag named for the pod.
     */
    protected function prepareForValidation(): void
    {
        $pod = $this->route('creativePod');
        $this->errorBag = $pod instanceof CreativePod ? self::errorBagFor($pod) : 'mark';
    }

    public static function errorBagFor(CreativePod $pod): string
    {
        return "pod{$pod->id}";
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
                    $validator->errors()->add('time', 'The pod must be before the end of the Content ('.Timecode::format(Timecode::fromSeconds($content->duration_seconds)).').');

                    return;
                }

                $editing = $this->route('creativePod');
                $clash = $content->creativePods()
                    ->when($editing instanceof CreativePod, fn ($query) => $query->whereKeyNot($editing->getKey()))
                    ->get()
                    ->first(fn (CreativePod $pod): bool => Timecode::fromSeconds($pod->at_seconds) === $milliseconds);

                if ($clash !== null) {
                    $validator->errors()->add('time', "Pod {$clash->position} is already at ".Timecode::format($milliseconds).'.');
                }
            },
        ];
    }

    public function milliseconds(): int
    {
        return (int) Timecode::toMilliseconds((string) $this->validated('time'));
    }
}
