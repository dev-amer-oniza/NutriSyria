<?php

namespace App\Http\Requests\Calculator;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * "صوّر واكتب شو أكلت": the eater's words, a photo the browser made small (a data URL, its
 * EXIF gone with the redraw), or both. Signed-in people only, like the calculator's analysis.
 */
class MealScanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $limits = config('site.calculator.scan');

        return [
            'description' => ['nullable', 'string', 'max:'.$limits['description_max']],
            'photo' => ['nullable', 'string', 'regex:#^data:image/(webp|jpeg|png);base64,[A-Za-z0-9+/=]+$#'],
        ];
    }

    public function messages(): array
    {
        return [
            'description.max' => 'الوصف طويل. اختصره لـ '.config('site.calculator.scan.description_max').' حرف.',
            'photo.regex' => 'الصورة ما انقرأت. اختار صورة تانية (JPG أو PNG أو WebP).',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $words = trim((string) $this->input('description'));
            $photo = $this->input('photo');
            if ($words === '' && blank($photo)) {
                $validator->errors()->add('description', 'صوّر صحنك أو اكتب شو أكلت.');

                return;
            }
            if (is_string($photo) && $photo !== '') {
                $bytes = base64_decode((string) substr($photo, strpos($photo, ',') + 1), true);
                $max = (int) config('site.calculator.scan.photo_max_kb') * 1024;
                if ($bytes === false || strlen($bytes) > $max || @getimagesizefromstring($bytes) === false) {
                    $validator->errors()->add('photo', 'الصورة ما انقرأت أو كبيرة كتير. جرّب صورة تانية.');
                }
            }
        }];
    }
}
