<?php

namespace App\Http\Requests\Daily;

use Illuminate\Foundation\Http\FormRequest;

/**
 * What the food section is asked for: a search, one restaurant or brand, "بتناسبني", the order, and
 * how many to show. Odd input is dropped, never refused, so any link opens.
 */
class FoodSearchRequest extends FormRequest
{
    /** The orders, the default first; "الأنسب إلك" needs the person's criteria. */
    public const ORDERS = ['fit' => 'الأنسب إلك', 'kcal' => 'الأقل سعرات', 'protein' => 'الأعلى بروتين'];

    /** How many meals at first, and with each "اعرض كمان". */
    public const STEP = 24;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [];
    }

    public function search(): string
    {
        $q = $this->query('q');

        return is_string($q) ? mb_substr(trim(preg_replace('/\s+/u', ' ', $q) ?? ''), 0, 60) : '';
    }

    public function maker(): ?int
    {
        $id = $this->query('maker');

        return is_string($id) && ctype_digit($id) ? (int) $id : null;
    }

    public function onlySuiting(): bool
    {
        return $this->boolean('fits');
    }

    public function order(): string
    {
        $order = $this->query('order');

        return is_string($order) && isset(self::ORDERS[$order]) ? $order : array_key_first(self::ORDERS);
    }

    public function count(): int
    {
        $show = $this->query('show');
        $show = is_string($show) && ctype_digit($show) ? (int) min(1200, (int) $show) : self::STEP;

        return max(self::STEP, $show);
    }
}
