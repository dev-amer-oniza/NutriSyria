{{--
    The hero's meal card: the meal card, larger, with how it fits (the example people, two at most,
    or just you). Param $meal (FitPanel). The rest is on the meal's page.
--}}
@php
    $parts = ['protein' => [4, 'بروتين'], 'carbs' => [4, 'كربوهيدرات'], 'fat' => [9, 'دهون']];
    $from = [];
    foreach ($parts as $field => [$perGram]) {
        $from[$field] = ($meal['macros'][$field] ?? 0) * $perGram;
    }
    $total = array_sum($from);
    $people = array_slice($meal['people'], 0, 2);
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
<article class="ns-dish ns-dish--featured" aria-labelledby="panel-title">
    <div class="ns-dish__cover">
        @if ($meal['image'] ?? null)
            <img src="{{ $meal['image'] }}" alt="{{ $meal['name'] }}">
        @else
            @include('site.components.chain-tiles', ['pattern' => \App\Support\Site\ChainPatterns::dishCover(0)])
        @endif
        <span class="ns-dish__badge">@include('site.components.verify-badge', ['level' => $meal['verification']])</span>
        <span class="ns-dish__kcal"><b class="ns-num" data-count>{{ $meal['kcal'] }}</b> سعرة</span>
    </div>
    <div class="ns-dish__body">
        <h2 class="ns-dish__name" id="panel-title">{{ $meal['name'] }}</h2>
        <p class="ns-dish__brand">@if ($meal['brandUrl'] ?? null)<a class="ns-brand-link" href="{{ $meal['brandUrl'] }}">{{ $meal['brand'] }}</a>@else{{ $meal['brand'] }}@endif · الحصة <span class="ns-num">{{ $meal['portion'] }}</span> غ</p>
        @if ($total > 0)
            <span class="ns-dish__bar" aria-hidden="true">
                @foreach ($from as $part => $kcal)
                    <span class="ns-key-{{ $part }}" style="flex-grow: {{ round($kcal / $total * 100) }}"></span>
                @endforeach
            </span>
        @endif
        <ul class="ns-dish__macros">
            @foreach ($parts as $field => [, $label])
                <li class="ns-dish__macro ns-dish__macro--{{ $field }}"><b><span class="ns-num">{{ $meal['macros'][$field] }}</span> <small>غ</small></b>{{ $label }}</li>
            @endforeach
        </ul>

        @if (count($people) === 1 && ($meal['ask'] ?? null))
            <p class="ns-dish__ask">{{ $meal['ask'] }}</p>
        @endif

        @if (count($people) > 1)
            <div class="ns-fit__people" role="radiogroup" aria-label="لمن تريد أن تراها؟">
                @foreach ($people as $i => $person)
                    <button class="ns-chip" type="button" role="radio" aria-checked="{{ $i === 0 ? 'true' : 'false' }}"
                            :aria-checked="active === {{ $i }}" @click="choose({{ $i }})">{{ $person['label'] }}</button>
                @endforeach
            </div>
        @endif

        @foreach ($people as $i => $person)
            <div class="ns-dish__verdict" data-level="{{ $person['level'] }}" x-show="active === {{ $i }}" @if ($i > 0) x-cloak @endif aria-live="polite">
                <span class="ns-plate__pie" style="--fill: {{ (int) round(($person['portion']['fraction'] ?? 0) * 100) }}%" aria-hidden="true"></span>
                <p>
                    <b>{{ config("site.fit_levels.{$person['level']}") }} · {{ $share($person['portion'] ?? null) }}</b>
                    <span>{{ ($person['headline'] ?? '') !== '' ? $person['headline'] : ($person['reasons'][0] ?? '') }}</span>
                </p>
            </div>
        @endforeach

        <a class="ns-link ns-dish__more" href="{{ $meal['link'] ?? route('site.method') }}">{{ isset($meal['link']) ? 'التفاصيل كاملة' : 'كيف نحسبها؟' }}</a>
    </div>
</article>
