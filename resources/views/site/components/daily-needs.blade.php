{{--
    The day's calories as a split donut and the three main nutrients as cards (the "daily needs"
    result and "my criteria" share it). Params: $sheet (CriteriaSheet), $for (the goal in words),
    $why (bool: a "how we got it" under each card, on "my criteria").
    The shares come from the grams themselves, so a nutritionist's plan draws right too.
--}}
@php
    $kcal = $sheet->get('energy_kcal');
    $macros = [
        ['key' => 'protein_g', 'part' => 'protein', 'name' => 'بروتين', 'icon' => 'meat', 'per_g' => 4],
        ['key' => 'carbohydrate_g', 'part' => 'carbs', 'name' => 'كربوهيدرات', 'icon' => 'wheat', 'per_g' => 4],
        ['key' => 'fat_g', 'part' => 'fat', 'name' => 'دهون', 'icon' => 'droplet', 'per_g' => 9],
    ];
    $from = array_map(fn ($m) => $sheet->get($m['key'])->value * $m['per_g'], $macros);
    $total = max(1, array_sum($from));
    $split = ['protein' => (int) round($from[0] / $total * 100), 'carbs' => (int) round($from[1] / $total * 100)];
    $split['fat'] = 100 - $split['protein'] - $split['carbs'];
    $why ??= false;
@endphp
<div class="ns-result__top">
    <div class="ns-donut" role="img"
         aria-label="{{ number_format($kcal->value) }} سعرة باليوم: بروتين {{ $split['protein'] }}%، كربوهيدرات {{ $split['carbs'] }}%، دهون {{ $split['fat'] }}%"
         style="--protein: {{ $split['protein'] }}; --carbs: {{ $split['carbs'] }}; --fat: {{ $split['fat'] }}">
        <div class="ns-donut__center">
            <span class="ns-num ns-donut__kcal" data-count>{{ number_format($kcal->value) }}</span>
            <span class="ns-donut__unit">سعرة باليوم</span>
            <span class="ns-donut__for">{{ $for }}</span>
        </div>
    </div>

    <ul class="ns-result__macros">
        @foreach ($macros as $macro)
            @php $c = $sheet->get($macro['key']); @endphp
            <li class="ns-macro ns-macro--{{ $macro['part'] }}">
                <span class="ns-macro__icon" aria-hidden="true">@include('site.partials.activity-icon', ['name' => $macro['icon']])</span>
                <span class="ns-macro__name">{{ $macro['name'] }}</span>
                <span class="ns-macro__value"><b class="ns-num">{{ number_format($c->value) }}</b> غ</span>
                <span class="ns-macro__share"><bdi class="ns-num" dir="ltr">{{ $split[$macro['part']] }}%</bdi> من سعراتك</span>
                <span class="ns-macro__bar" aria-hidden="true"><span style="width: {{ $split[$macro['part']] }}%"></span></span>
                @if ($why)
                    <details class="ns-how">
                        <summary>كيف حسبناه؟</summary>
                        <p>{{ $c->source === \App\Enums\CriterionSource::Default ? $c->basis : $c->source->label() }}</p>
                        <p>{{ $sheet->meal ? $sheet->meal['name'] : 'بالوجبة الرئيسية' }}: <span class="ns-num">{{ number_format(round($sheet->perMeal($c))) }}</span> غ</p>
                        @if ($c->note)<p>{{ $c->note }}</p>@endif
                    </details>
                @endif
            </li>
        @endforeach
    </ul>
</div>
