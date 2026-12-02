{{--
    The hero's own meal card (the owner's request: a card made for the first screen): the meal on its
    photo, its calories and three nutrients, then who it is for (the three example people, or just you)
    and how much of the serving to eat, as a bowl filled to that level. Param $meal (FitPanel).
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
    <div class="ns-hcard__photo">
        @if ($meal['image'] ?? null)
            <img src="{{ $meal['image'] }}" alt="{{ $meal['name'] }}">
        @else
            @include('site.components.chain-tiles', ['pattern' => \App\Support\Site\ChainPatterns::dishCover(0)])
        @endif
        <span class="ns-hcard__badge">@include('site.components.verify-badge', ['level' => $meal['verification']])</span>
        <span class="ns-hcard__kcal"><b class="ns-num" data-count>{{ $meal['kcal'] }}</b><span>سعرة</span></span>
        <div class="ns-hcard__title">
            <h2 id="panel-title">{{ $meal['name'] }}</h2>
            <p>@if ($meal['brandUrl'] ?? null)<a href="{{ $meal['brandUrl'] }}">{{ $meal['brand'] }}</a>@else{{ $meal['brand'] }}@endif · الحصة <span class="ns-num">{{ $meal['portion'] }}</span> غ</p>
        </div>
    </div>

    <ul class="ns-hcard__nutrients">
        @foreach ($nutrients as $key => [$label, $icon])
            <li class="ns-hcard__nutrient ns-hcard__nutrient--{{ $key }}">
                <span class="ns-hcard__nicon" aria-hidden="true">@include('site.partials.activity-icon', ['name' => $icon])</span>
                <span><span class="ns-hcard__nval"><b class="ns-num">{{ $meal['macros'][$key] }}</b> غ</span><small>{{ $label }}</small></span>
            </li>
        @endforeach
    </ul>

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
                @include('site.components.portion-bowl', ['fraction' => $portion === null ? null : ($portion['fraction'] ?? 1), 'size' => 64])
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

    <a class="ns-hcard__more" href="{{ $meal['link'] ?? route('site.method') }}">
        {{ isset($meal['link']) ? 'التفاصيل كاملة' : 'كيف نحسبها؟' }}
        @include('site.partials.icon', ['name' => 'arrow', 'size' => 'sm'])
    </a>
</article>
