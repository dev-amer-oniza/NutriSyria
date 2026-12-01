<?php

namespace App\Http\Requests\Profile;

use App\Enums\Sex;
use Illuminate\Validation\Rule;

class BodyStepRequest extends ProfileFormRequest
{
    protected array $numbers = ['birth_year', 'height_cm', 'weight_kg'];

    /** One message a number, the same from the server and while typing. */
    public const MESSAGES = [
        'birth_year' => 'اكتب سنة ميلادك بالأرقام، متل 1994.',
        'height_cm' => 'اكتب طولك بالسنتي، بين 120 و230، متل 172.',
        'weight_kg' => 'اكتب وزنك بالكيلو، بين 30 و300، متل 75.5.',
    ];

    /**
     * The accepted range of each number, also checked in the browser while the person types
     * (the body step's live hints), so both sides say the same.
     *
     * @return array<string, array{int, int}>
     */
    public static function limits(): array
    {
        $year = (int) now()->year;

        return [
            'birth_year' => [$year - 100, $year - 10],
            'height_cm' => [120, 230],
            'weight_kg' => [30, 300],
        ];
    }

    public function rules(): array
    {
        $limits = self::limits();

        return [
            'sex' => ['required', Rule::enum(Sex::class)],
            'birth_year' => ['required', 'integer', 'between:'.implode(',', $limits['birth_year'])],
            'height_cm' => ['required', 'numeric', 'between:'.implode(',', $limits['height_cm'])],
            'weight_kg' => ['required', 'numeric', 'between:'.implode(',', $limits['weight_kg'])],
        ];
    }

    public function attributes(): array
    {
        return ['sex' => 'الجنس', 'birth_year' => 'سنة الميلاد', 'height_cm' => 'الطول', 'weight_kg' => 'الوزن'];
    }

    public function messages(): array
    {
        return [
            'birth_year.between' => self::MESSAGES['birth_year'],
            'height_cm.between' => self::MESSAGES['height_cm'],
            'weight_kg.between' => self::MESSAGES['weight_kg'],
        ];
    }
}
