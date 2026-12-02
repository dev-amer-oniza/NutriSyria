{{--
    The hero's own meal card, calm (the owner's request): a light card with the meal on a round plate,
    its calories and three nutrients, then who it is for (the three example people, or just you) and
    how much of the serving to eat, shown on the meal's own plate. Param $meal (FitPanel).
--}}
@php
    $nutrients = [
        'protein' => ['بروتين', 'meat'],
        'carbs' => ['كربوهيدرات', 'wheat'],
        'fat' => ['دهون', 'droplet'],
    ];
    $people = $meal['people'];
    // How much of the serving to eat, in the owner's words ("كُل نص الحصة").
    $share = fn (?array $portion) => match (true) {
        $portion === null => 'لا ننصح بها لك الآن',
        (bool) ($portion['per100g'] ?? false) => 'كُل حتى '.$portion['grams'].' غ',
        ($portion['fraction'] ?? 1) >= 1 => 'كُل الحصة كاملة',
        ($portion['fraction'] ?? 1) >= 0.75 => 'كُل ¾ الحصة',
        ($portion['fraction'] ?? 1) >= 0.5 => 'كُل نص الحصة',
        default => 'كُل ربع الحصة',
    };
@endphp
<article class="ns-hcard" aria-labelledby="panel-title">
    <div class="ns-hcard__head">
        <span class="ns-hcard__plate">
            @if ($meal['image'] ?? null)<img src="{{ $meal['image'] }}" alt="{{ $meal['name'] }}">@endif
        </span>
        <div class="ns-hcard__title">
            @include('site.components.verify-badge', ['level' => $meal['verification']])
            <h2 id="panel-title">{{ $meal['name'] }}</h2>
            <p>@if ($meal['brandUrl'] ?? null)<a class="ns-brand-link" href="{{ $meal['brandUrl'] }}">{{ $meal['brand'] }}</a>@else{{ $meal['brand'] }}@endif · الحصة <span class="ns-num">{{ $meal['portion'] }}</span> غ</p>
        </div>
    </div>

    <div class="ns-hcard__values">
        <p class="ns-hcard__kcal"><b class="ns-num" data-count>{{ $meal['kcal'] }}</b> سعرة</p>
        <ul class="ns-hcard__nutrients">
            @foreach ($nutrients as $key => [$label])
                <li class="ns-hcard__nutrient--{{ $key }}"><b class="ns-num">{{ $meal['macros'][$key] }}</b> غ {{ $label }}</li>
            @endforeach
        </ul>
    </div>

    <div class="ns-hcard__fit">
        @if (count($people) > 1)
            <p class="ns-hcard__ask" id="fit-ask">لمن تريد أن تراها؟</p>
            <div class="ns-hcard__people" role="radiogroup" aria-labelledby="fit-ask">
                @foreach ($people as $i => $person)
                    <button class="ns-chip" type="button" role="radio" aria-checked="{{ $i === 0 ? 'true' : 'false' }}"
                            :aria-checked="active === {{ $i }}" @click="choose({{ $i }})">{{ $person['label'] }}</button>
                @endforeach
            </div>
        @else
            <p class="ns-hcard__ask">{{ $meal['ask'] ?? 'مدى مناسبتها لك:' }}</p>
        @endif

        @foreach ($people as $i => $person)
            @php $portion = $person['portion'] ?? null; @endphp
            <div class="ns-hcard__verdict" data-level="{{ $person['level'] }}" x-show="active === {{ $i }}" @if ($i > 0) x-cloak @endif aria-live="polite">
                @include('site.components.portion-plate', ['fraction' => $portion === null ? null : ($portion['fraction'] ?? 1), 'image' => $meal['image'] ?? null, 'size' => 92])
                <div>
                    <span class="ns-hcard__level">{{ config("site.fit_levels.{$person['level']}") }}</span>
                    <b class="ns-hcard__share">{{ $share($portion) }}</b>
                    @if ($portion && ! ($portion['per100g'] ?? false))
                        <span class="ns-hcard__grams">حوالي <span class="ns-num">{{ $portion['grams'] }}</span> غ@if (($portion['kcal'] ?? null) !== null) · <span class="ns-num">{{ $portion['kcal'] }}</span> سعرة@endif</span>
                    @endif
                    <p>{{ ($person['headline'] ?? '') !== '' ? $person['headline'] : ($person['reasons'][0] ?? '') }}</p>
                </div>
            </div>
        @endforeach
    </div>

    <a class="ns-link ns-hcard__more" href="{{ $meal['link'] ?? route('site.method') }}">{{ isset($meal['link']) ? 'التفاصيل كاملة' : 'كيف نحسبها؟' }}</a>
</article>
