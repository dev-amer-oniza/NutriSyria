<?php

namespace App\Http\Requests\Calculator;

use Illuminate\Validation\Validator;

/**
 * "احفظ بوجباتي": the meal being built (as CalculatorRequest reads it), the saved meal it was
 * opened from, and its photo as the browser made it small (a data: URL of WebP, JPEG or PNG).
 */
class SaveMealRequest extends CalculatorRequest
{
    private const PHOTO = '/^data:image\/(webp|jpeg|png);base64,([A-Za-z0-9+\/=]+)$/';

    public function rules(): array
    {
        $maxKb = (int) config('site.calculator.saved_photo_max_kb');

        return [
            ...parent::rules(),
            'saved' => ['nullable', 'integer', 'min:1'],
            'photo' => ['nullable', 'string', 'max:'.(int) ceil($maxKb * 1024 * 4 / 3 + 64), 'regex:'.self::PHOTO],
            'keep_photo' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            ...parent::messages(),
            'photo.*' => 'ما قدرنا نحفظ الصورة. جرّب صورة تانية.',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $bytes = $this->photoBytes();
            if ($this->filled('photo') && ($bytes === null || strlen($bytes) > (int) config('site.calculator.saved_photo_max_kb') * 1024)) {
                $validator->errors()->add('photo', 'الصورة كبيرة أو مو مقروءة. جرّب صورة تانية.');
            }
        }];
    }

    public function savedId(): ?int
    {
        $saved = $this->input('saved');

        return $saved === null ? null : (int) $saved;
    }

    /** The new photo's bytes, or null when none came. */
    public function photoBytes(): ?string
    {
        if (! is_string($photo = $this->input('photo')) || ! preg_match(self::PHOTO, $photo, $m)) {
            return null;
        }
        $bytes = base64_decode($m[2], true);

        return $bytes === false ? null : $bytes;
    }

    public function keepsPhoto(): bool
    {
        return $this->boolean('keep_photo');
    }
}
