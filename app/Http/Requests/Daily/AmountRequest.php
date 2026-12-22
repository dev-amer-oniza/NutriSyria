<?php

namespace App\Http\Requests\Daily;

use Illuminate\Foundation\Http\FormRequest;

/** "عدّل الكمية" on a line of the day. Which amounts it takes is DailyLog's to say. */
class AmountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return ['amount' => ['required', 'numeric']];
    }

    public function messages(): array
    {
        return ['amount.required' => 'اختار قديش أكلت منها.', 'amount.numeric' => 'اختار قديش أكلت منها.'];
    }

    public function amount(): float
    {
        return (float) $this->validated('amount');
    }
}
