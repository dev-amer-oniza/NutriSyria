{{--
    "عدّل الكمية" for one line of the day (DailyLog::changeAmount). Opened by the page's Alpine
    `sheet` = 'amount-{id}'. Param $entry (MealLog, counted).
--}}
@php($kcal = $entry->energy_kcal / $entry->amount)
<div class="ns-sheet-wrap" x-show="sheet === 'amount-{{ $entry->id }}'" x-cloak @keydown.escape.window="sheet = null"
     x-data="{ amount: {{ $entry->amount }}, kcal: {{ $kcal }} }">
    <div class="ns-sheet-dim" @click="sheet = null"></div>
    <div class="ns-sheet" role="dialog" aria-modal="true" aria-labelledby="amount-title-{{ $entry->id }}">
        <span class="ns-sheet__grab" aria-hidden="true"></span>
        <div class="ns-sheet__head">
            <span class="ns-sheet__mark">@include('site.partials.icon', ['name' => 'bowl'])</span>
            <div>
                <h2 class="ns-sheet__title" id="amount-title-{{ $entry->id }}">قديش أكلت من {{ $entry->name }}؟</h2>
                <p class="ns-sheet__lead">مسجّلة هلّق: {{ \App\Services\Daily\DailyLog::amountLabel($entry->amount, $entry->per_100g, $entry->serving_unit) }}.</p>
            </div>
            <button class="ns-sheet__close" type="button" @click="sheet = null" aria-label="إغلاق">@include('site.partials.icon', ['name' => 'close'])</button>
        </div>
        <form class="ns-form ns-sheet__form" method="post" action="{{ route('site.daily.update', $entry->id) }}">
            @csrf @method('PATCH')
            <fieldset class="ns-field">
                <legend class="ns-field__label">{{ $entry->per_100g ? 'الوزن' : 'الكمية' }}</legend>
                @include('site.components.daily.amounts', [
                    'amounts' => \App\Services\Daily\DailyLog::amountsOf($entry->per_100g, $entry->serving_unit),
                    'kcal' => $kcal, 'per100g' => $entry->per_100g, 'unit' => $entry->serving_unit, 'chosen' => $entry->amount,
                ])
            </fieldset>
            <button class="ns-btn ns-btn--primary ns-sheet__submit" type="submit">احفظ · <span class="ns-num" x-text="Math.round(kcal * amount)">{{ round($entry->energy_kcal) }}</span> سعرة</button>
        </form>
    </div>
</div>
