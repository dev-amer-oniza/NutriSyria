<?php

namespace App\Http\Requests\Profile;

/** One line of the body on "ملفي" ("إنت" or "الطول"): the body step's own rules, for that line only. */
class BodyPartRequest extends BodyStepRequest
{
    public const PARTS = ['who' => ['sex', 'birth_year'], 'height' => ['height_cm']];

    public function rules(): array
    {
        return array_intersect_key(parent::rules(), array_flip($this->fields()));
    }

    /** @return list<string> */
    public function fields(): array
    {
        return self::PARTS[$this->route('part')];
    }
}
