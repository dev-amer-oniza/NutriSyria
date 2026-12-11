{{--
    The analysis of a meal from "حاسبة الوجبات", returned to the page as HTML and never stored.
    Signed-in people only (the owner's decision 1a). Param: $result (App\Data\Nutrition\CustomRecipeResult).
--}}
@php
    $mine = $result->meal;
    $ours = $result->original;
    $number = fn (?float $v) => $v !== null ? \App\Services\Nutrition\Fit\MealFitCalculator::number($v) : '—';
    $compare = [
        'energy_kcal' => ['السعرات', 'سعرة'], 'protein_g' => ['البروتين', 'غ'], 'carbohydrate_g' => ['الكربوهيدرات', 'غ'],
        'fat_g' => ['الدهون', 'غ'], 'fiber_g' => ['الألياف', 'غ'], 'sodium_mg' => ['الصوديوم', 'ملغ'],
    ];
@endphp

<div class="ns-mine">
    <h2 class="t-heading ns-mine__title">نتيجة {{ $mine->name }}</h2>
    @if ($result->unconverted)
        <div class="ns-mine__warn" role="alert">
            <p>لم نستطع حساب وزن هذه المكوّنات، فلم تدخل في الأرقام:</p>
            <ul>
                @foreach ($result->unconverted as $line)
                    <li><strong>{{ $line['label'] }}</strong>@if ($line['problem']): {{ $line['problem'] }}@endif</li>
                @endforeach
            </ul>
        </div>
    @endif

    @include('site.components.meal-values', [
        'meal' => $mine,
        'titleId' => 'mine-values',
        'note' => 'حسب وصفتك: هالتحليل غير معتمد وما بينحفظ.',
    ])

    @if ($result->weightBasis === \App\Data\Nutrition\CustomRecipeResult::FROM_INGREDIENTS)
        <p class="ns-calc-weight">حسبنا على <strong>وزن المكوّنات قبل الطبخ</strong> (<span class="ns-num">{{ number_format($result->weightAfterCookingG) }}</span> غ)، لأنك ما كتبت وزنها بعد الطبخ. الطبخ بيغيّر الوزن، فإذا وزنت طبختك اكتب وزنها لتطلع الحصة مضبوطة.</p>
    @elseif ($result->weightBasis === \App\Data\Nutrition\CustomRecipeResult::FROM_OURS)
        <p class="ns-calc-weight">قدّرنا وزن طبختك بعد الطبخ بـ <span class="ns-num">{{ number_format($result->weightAfterCookingG) }}</span> غ بنسبة ما بتخسره وصفتنا بالطبخ. إذا وزنتها، اكتب الوزن لنتيجة أدق.</p>
    @endif

    @if ($ours)
        <section class="ns-mine__compare" aria-labelledby="mine-compare">
            <h3 class="ns-meal__group-title" id="mine-compare">مقارنة بوصفتنا (للحصة)</h3>
            <table>
                <thead>
                    <tr><th scope="col"></th><th scope="col">وصفتك <small>({{ $number($mine->portionGrams()) }} غ)</small></th><th scope="col">وصفتنا <small>({{ $number($ours->portionGrams()) }} غ)</small></th></tr>
                </thead>
                <tbody>
                    @foreach ($compare as $code => [$label, $unit])
                        <tr>
                            <th scope="row">{{ $label }}</th>
                            <td><span class="ns-num">{{ $number($mine->amount($code)) }}</span> {{ $mine->amount($code) !== null ? $unit : '' }}</td>
                            <td><span class="ns-num">{{ $number($ours->amount($code)) }}</span> {{ $ours->amount($code) !== null ? $unit : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif

    <section class="ns-mine__fit" aria-labelledby="mine-fit">
        <h3 class="ns-advice__title" id="mine-fit">مدى مناسبتها لك</h3>
        @if ($result->fit)
            @if ($result->originalLevel !== null && $result->originalLevel !== $result->fit->level)
                <p class="ns-mine__was">بوصفتنا كانت: {{ config('site.fit_levels.'.$result->originalLevel) }}</p>
            @endif
            <div class="ns-fit">
                @include('site.components.fit-result', [
                    'level' => $result->fit->level, 'reasons' => $result->fit->reasons, 'notes' => $result->fit->notes,
                    'share' => $result->fit->share, 'portion' => $result->fit->portion, 'who' => $result->fit->who(),
                    'headline' => $result->fit->headline, 'why' => $result->fit->why, 'focus' => $result->fit->focus, 'basis' => $result->fit->basis, 'caution' => $result->fit->caution,
                    'meal' => $result->meal, 'causes' => $result->fit->causes,
                    'fitSuggestions' => $result->suggestions, 'editor' => true,
                ])
            </div>
        @else
            <p class="t-body">كمّل بياناتك (العمر والطول والوزن والنشاط والهدف) لنقيّم وجبتك على جسمك وهدفك.</p>
            <a class="ns-btn ns-btn--primary" href="{{ route('site.criteria') }}">كمّل ملفك</a>
        @endif
        {{-- "أكلتها": the person's own serving of this meal, logged with values worked out again on the server. --}}
        @include('site.components.daily.eaten-sheet', ['meal' => $result->meal, 'custom' => true])
    </section>
</div>
