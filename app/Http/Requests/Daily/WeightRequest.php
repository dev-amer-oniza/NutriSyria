<?php

namespace App\Http\Requests\Daily;

use Illuminate\Foundation\Http\FormRequest;

/** "سجّل وزنك": kilograms, Arabic digits and a comma accepted ("٧١٫٥", "71,5"). */
class WeightRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['weight_kg' => self::number($this->input('weight_kg'))]);
    }

    /** "٧١٫٥" and "71,5" as 71.5; empty as null. */
    protected static function number(mixed $text): ?string
    {
        $text = strtr(trim(is_scalar($text) ? (string) $text : ''), [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', ',' => '.',
        ]);

        return $text === '' ? null : $text;
    }

    public function rules(): array
    {
        $range = config('site.daily.weight_kg');

        return ['weight_kg' => ['required', 'numeric', "between:{$range['min']},{$range['max']}"]];
    }

    public function messages(): array
    {
        $range = config('site.daily.weight_kg');

        return [
            'weight_kg.required' => 'اكتب وزنك بالكيلوغرام.',
            'weight_kg.numeric' => 'اكتب وزنك بالأرقام، مثل 71.5.',
            'weight_kg.between' => "اكتب وزنك بالكيلوغرام، بين {$range['min']} و{$range['max']}، مثل 71.5.",
        ];
    }

    public function kilograms(): float
    {
        return (float) $this->validated('weight_kg');
    }
}
