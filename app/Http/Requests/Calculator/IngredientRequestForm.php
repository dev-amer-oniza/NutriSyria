<?php

namespace App\Http\Requests\Calculator;

use App\Http\Requests\Auth\AuthFormRequest;

/** "ما لقيت المكوّن؟": the ingredient's name and what the person knows of it, so we add the right one. */
class IngredientRequestForm extends AuthFormRequest
{
    public const NAME_MAX = 120;

    public const DETAILS_MAX = 500;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $this->merge([
            'ingredient' => preg_replace('/\s+/u', ' ', trim((string) $this->input('ingredient'))),
            'details' => preg_replace('/[ \t]+/u', ' ', trim((string) $this->input('details'))),
        ]);
    }

    public function rules(): array
    {
        return [
            'ingredient' => ['required', 'string', 'min:2', 'max:'.self::NAME_MAX],
            'details' => ['nullable', 'string', 'max:'.self::DETAILS_MAX],
            ...$this->honeypotRules(),
        ];
    }

    public function messages(): array
    {
        return [
            'ingredient.required' => 'اكتب اسم المكوّن.',
            'ingredient.min' => 'اسم المكوّن قصير جداً.',
            'ingredient.max' => 'اسم المكوّن حتى '.self::NAME_MAX.' حرفاً.',
            'details.max' => 'التفاصيل حتى '.self::DETAILS_MAX.' حرفاً.',
        ];
    }
}
