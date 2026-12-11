<?php

namespace App\Http\Requests\Calculator;

use Illuminate\Foundation\Http\FormRequest;

/** The Sham Cash receipt for the calculator subscription: a picture or a PDF. */
class ReceiptRequest extends FormRequest
{
    public const TYPES = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'receipt' => ['required', 'file', 'mimetypes:'.implode(',', self::TYPES), 'max:'.(int) config('site.calculator.receipt_max_kb')],
        ];
    }

    public function messages(): array
    {
        $mb = (int) round((int) config('site.calculator.receipt_max_kb') / 1024);

        return [
            'receipt.required' => 'اختار صورة الإيصال أو ملف الـPDF.',
            'receipt.uploaded' => "ما قدرنا نرفع الملف. جرّب صورة أصغر من {$mb} ميغا.",
            'receipt.file' => 'اختار صورة الإيصال أو ملف الـPDF.',
            'receipt.mimetypes' => 'الإيصال لازم يكون صورة (JPG أو PNG أو WebP) أو PDF.',
            'receipt.max' => "الملف أكبر من {$mb} ميغا. صوّر الإيصال لقطة شاشة وارفعها.",
        ];
    }
}
