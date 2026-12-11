<?php

namespace App\Http\Requests\Calculator;

use App\Data\Nutrition\RecipeDraft;
use App\Data\Nutrition\RecipeLine;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A meal from "حاسبة الوجبات": blank or started from a kitchen dish ("from"), with its name. Only
 * shapes and limits here; whether the dish and each ingredient may be used is checked by
 * CustomRecipeAnalyzer. Signed-in people only (the owner's decision 1a).
 */
class CalculatorRequest extends FormRequest
{
    public const MAX_LINES = 30;

    public const MAX_NAME = 80;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1', 'max:'.self::MAX_LINES],
            'lines.*.record_id' => ['required', 'integer', 'min:1'],
            'lines.*.unit_id' => ['required', 'integer', 'min:1'],
            'lines.*.amount' => ['required', 'numeric', 'gt:0', 'max:10000'],
            'lines.*.portion_id' => ['nullable', 'integer', 'min:1'],
            'lines.*.after' => ['boolean'],
            'servings' => ['required', 'numeric', 'min:0.5', 'max:50'],
            'weight_after' => ['nullable', 'numeric', 'min:1', 'max:50000'],
            'from' => ['nullable', 'integer', 'min:1'],
            'name' => ['nullable', 'string', 'max:'.self::MAX_NAME],
            // The free trial the page's last analysis went to (CalculatorTrials): this one is an edit of it.
            'trial' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'lines.required' => 'أضف مكوّناً واحداً على الأقل.',
            'lines.max' => 'الوصفة تقبل حتى '.self::MAX_LINES.' مكوّناً.',
            'lines.*.record_id.required' => 'اختر المكوّن من القائمة في كل سطر.',
            'lines.*.unit_id.required' => 'اختر وحدة القياس في كل سطر.',
            'lines.*.amount.required' => 'اكتب الكمية في كل سطر.',
            'lines.*.amount.gt' => 'الكمية يجب أن تكون أكبر من صفر.',
            'lines.*.amount.max' => 'الكمية كبيرة جداً.',
            'servings.*' => 'عدد الحصص بين 0.5 و50.',
            'weight_after.*' => 'الوزن بعد الطبخ بين 1 و50000 غرام، أو اتركه فارغاً.',
            'name.max' => 'اسم الوجبة حتى '.self::MAX_NAME.' حرفاً.',
        ];
    }

    public function draft(): RecipeDraft
    {
        $data = $this->validated();

        return new RecipeDraft(
            lines: array_map(fn (array $l) => new RecipeLine(
                recordId: (int) $l['record_id'],
                unitId: (int) $l['unit_id'],
                amount: (float) $l['amount'],
                portionId: isset($l['portion_id']) ? (int) $l['portion_id'] : null,
                addedAfterCooking: (bool) ($l['after'] ?? false),
            ), array_values($data['lines'])),
            servings: (float) $data['servings'],
            weightAfterCookingG: isset($data['weight_after']) ? (float) $data['weight_after'] : null,
        );
    }

    /** The kitchen dish they started from; null for a blank meal. */
    public function startDish(): ?int
    {
        $from = $this->validated('from');

        return $from === null ? null : (int) $from;
    }

    public function trial(): ?int
    {
        $trial = $this->validated('trial');

        return $trial === null ? null : (int) $trial;
    }

    public function mealName(): ?string
    {
        return $this->validated('name');
    }
}
