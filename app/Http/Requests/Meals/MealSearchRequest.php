<?php

namespace App\Http\Requests\Meals;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The meals page's source (the Syrian kitchen by default, brands or restaurants), search and
 * "only what suits me" filter. Odd input is trimmed or dropped
 * rather than refused, so a shared or hand-typed link always opens.
 */
class MealSearchRequest extends FormRequest
{
    public const MAX_SEARCH = 80;

    /** Where the meals come from: the platform's kitchen (the default, the owner's request), brands or restaurants. */
    public const SOURCES = ['kitchen', 'brand', 'restaurant'];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $q = preg_replace('/\s+/u', ' ', trim((string) $this->query('q')));

        $this->merge([
            'q' => $q === '' ? null : mb_substr($q, 0, self::MAX_SEARCH),
            'suits' => $this->boolean('suits'),
            'from' => in_array($this->query('from'), self::SOURCES, true) ? $this->query('from') : self::SOURCES[0],
        ]);
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:'.self::MAX_SEARCH],
            'suits' => ['boolean'],
            'from' => ['in:'.implode(',', self::SOURCES)],
        ];
    }

    public function search(): ?string
    {
        return $this->validated('q');
    }

    /** 'kitchen', 'brand' or 'restaurant'. */
    public function source(): string
    {
        return $this->validated('from');
    }

    /** Only meals that suit the person (very well or in moderation). */
    public function onlySuiting(): bool
    {
        return (bool) $this->validated('suits');
    }
}
