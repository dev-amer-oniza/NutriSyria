{{-- What $food (IngredientShare) gives of the nutrient $code; $top: more than any other row does. --}}
@php
    $amount = $food->amounts[$code] ?? null;
    $from = $food->filled[$code] ?? null;
    [, , $key] = \App\Filament\Support\NutrientColumns::ALL[$code];
@endphp
<td @class(['ns-num', 'ns-top' => $top, "ns-top--{$key}" => $top && $key !== '', 'ns-breakdown__more' => $code === \App\Filament\Support\NutrientColumns::FIRST_DETAIL])>
    @if ($amount === null)
        <span class="ns-breakdown__unknown" title="المصدر ما ذكره"><span aria-hidden="true">؟</span><span class="sr-only">مو معروفة</span></span>
    @else
        <span dir="ltr">{{ \App\Support\Amount::value($amount, isset($food->partial[$code])) }}</span>@if ($from !== null) <span class="ns-breakdown__from" title="{{ $from === '' ? 'محسوبة من البروتين والكارب والدهون' : 'من '.\App\Support\SourceNote::source($from) }}">↺</span>@endif
    @endif
</td>
