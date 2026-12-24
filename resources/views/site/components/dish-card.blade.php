{{--
    Meal card, the same for every meal on the site (the owner's design): the photo first, with the
    calories, the verification and the person's fit on it; then the name and the restaurant, one bar
    of protein / carbohydrates / fat by their calories, and the three numbers in their colours.
    Param $dish: name, brand, brandUrl (the restaurant's page, or null), kcal, protein, carbs, fat
    (null when missing), verification, image (url or null), url, key, fit (the signed-in person's
    level 1..4, or null), price (new pounds, or null). $showBrand: false on the restaurant's own page. The whole card opens the
    meal (a stretched link on the name); the restaurant's name is its own link above it.
--}}
@php
    $showBrand = $showBrand ?? true;
    $parts = ['protein' => [4, 'بروتين'], 'carbs' => [4, 'كربوهيدرات'], 'fat' => [9, 'دهون']];
    $from = [];
    foreach ($parts as $field => [$perGram]) {
        $from[$field] = ($dish[$field] ?? 0) * $perGram;
    }
    $total = array_sum($from);
@endphp
<article class="ns-dish">
    <div class="ns-dish__cover">
        @if ($dish['image'])
            <img src="{{ $dish['image'] }}" alt="{{ $dish['name'] }}، {{ $dish['brand'] }}" loading="lazy">
        @else
            @include('site.components.chain-tiles', ['pattern' => \App\Support\Site\ChainPatterns::dishCover($dish['key'])])
        @endif
        <span class="ns-dish__badge">@include('site.components.verify-badge', ['level' => $dish['verification']])</span>
        @if ($dish['fit'] ?? null)
            <span class="ns-dish__fit" data-level="{{ $dish['fit'] }}">{{ config("site.fit_levels.{$dish['fit']}") }}</span>
        @endif
        <span class="ns-dish__kcal"><b class="ns-num">{{ $dish['kcal'] ?? '—' }}</b> سعرة</span>
    </div>
    <div class="ns-dish__body">
        <div class="ns-dish__head">
            <h3 class="ns-dish__name"><a class="ns-dish__link" href="{{ $dish['url'] }}">{{ $dish['name'] }}</a></h3>
            {{-- Says the whole card opens: an arrow that grows into "التفاصيل" on hover. --}}
            <span class="ns-dish__go" aria-hidden="true"><span>التفاصيل</span>@include('site.partials.icon', ['name' => 'arrow', 'size' => 'sm'])</span>
        </div>
        @if ($showBrand)
            <p class="ns-dish__brand">
                @if ($dish['brandUrl'] ?? null)
                    <a class="ns-brand-link" href="{{ $dish['brandUrl'] }}">{{ $dish['brand'] }}</a>
                @else
                    {{ $dish['brand'] }}
                @endif
                @if ($dish['brandKind'] ?? null)<span class="ns-dish__kind">· {{ $dish['brandKind'] }}</span>@endif
            </p>
        @endif
        {{-- On its own line, right after what it is and who sells it (the owner's request: clearer). --}}
        @if ($dish['price'] ?? null)
            <p class="ns-dish__price"><span>السعر</span>@include('site.components.price', ['price' => $dish['price'], 'labelled' => true])</p>
        @endif
        @if ($total > 0)
            <span class="ns-dish__bar" aria-hidden="true">
                @foreach ($from as $part => $kcal)
                    <span class="ns-key-{{ $part }}" style="flex-grow: {{ round($kcal / $total * 100) }}"></span>
                @endforeach
            </span>
        @endif
        <ul class="ns-dish__macros">
            @foreach ($parts as $field => [, $label])
                <li class="ns-dish__macro ns-dish__macro--{{ $field }}"><b><span class="ns-num">{{ $dish[$field] ?? '—' }}</span> <small>غ</small></b>{{ $label }}</li>
            @endforeach
        </ul>
    </div>
</article>
