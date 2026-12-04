{{--
    One person's verdict on one meal (MealFit), in three layers (the owner's decision 5a): the
    verdict, what to eat (the plate), and why (one reason, its two figures and where it mostly
    comes from); then what to change, and "كيف حسبناها؟" with the steps, the other limits by
    name and the notes. $focus (MealFit::$focus) and $basis (MealFit::$basis) are optional.
    Params: $level 1..4, $headline (the leading reason; else the first of $reasons), $why
    ({steps, refs} or null), $reasons (list), $notes (list, optional), $share (energy, protein,
    carbs, fat: percent or null), $portion ({fraction, grams, kcal, whole} or null), $who
    (optional), $meal (MealFacts), $causes (reason index => nutrient), for "من أين الدهون؟"
    under a reason; $fitSuggestions (MealSuggestion list) and $editor (inside "اطبخها على
    طريقتك"), for "ماذا تستطيع أن تفعل".
--}}
@php
    $headline = ($headline ?? '') !== '' ? $headline : ($reasons[0] ?? '');
    $focus ??= null;
    $basis ??= null;
    $caution ??= null;
    $refs = collect($why['refs'] ?? [])->map(fn ($key) => config("nutrition_references.$key"))->filter()
        ->unique(fn ($ref) => $ref['org'].$ref['year'])->values();
@endphp
@include('site.components.fit-verdict', ['level' => $level])

<div class="ns-plate" data-fill>
    @if ($portion === null)
        <span class="ns-plate__pie ns-plate__pie--none" aria-hidden="true"></span>
        <p><b>لا ننصح بها لك الآن</b></p>
    @else
        <span class="ns-plate__pie" style="--fill: {{ (int) round(min(1, $portion['fraction'] ?? 1) * 100) }}%" aria-hidden="true"></span>
        @if ($portion['per100g'] ?? false)
            {{-- No serving weight: the values are per 100 g, so the grams say it, not a plate. --}}
            <p><b>كُل حتى <span class="ns-num">{{ $portion['grams'] }}</span> غ</b><span>لا نعرف وزن حصتها، فالحساب لكل 100 غ.</span></p>
        @else
            <p>
                <b>كُل {{ \App\Services\Nutrition\Fit\MealFitCalculator::plate($portion['fraction'] ?? 1, ($meal ?? null) instanceof \App\Data\Nutrition\MealFacts ? $meal->servingUnit : null) }}</b>
                <span>حوالي <span class="ns-num">{{ $portion['grams'] }}</span> غ@if (($portion['kcal'] ?? null) !== null) · <span class="ns-num">{{ $portion['kcal'] }}</span> سعرة@endif</span>
            </p>
        @endif
    @endif
</div>

{{-- Why, in one place: the leading reason, its two figures (in the meal, the person's share),
     and where it mostly comes from (the owner's decision 5a). --}}
<div class="ns-fit__why">
    <p class="ns-fit__headline">{{ $headline }}</p>
    @if ($focus)
        @php $n = fn (float $v) => \App\Services\Nutrition\Fit\MealFitCalculator::number($v); @endphp
        @php $unit = ['غ' => 'غرام'][$focus['unit']] ?? $focus['unit']; @endphp
        <p class="ns-fit__figures">حصتك بالوجبة نحو <b class="ns-num">{{ $n($focus['limit']) }}</b> {{ $unit }}، وهذه الوجبة فيها <b class="ns-num">{{ $n($focus['amount']) }}</b> {{ $unit }}.</p>
        @if ($focus['over'] && ($meal ?? null) instanceof \App\Data\Nutrition\MealFacts && ($top = array_slice(array_column($meal->sourcesOf($focus['code']), 'label'), 0, 2)))
            <p class="ns-fit__from">أغلب {{ $focus['name'] }} من: {{ implode('، ', $top) }}</p>
        @endif
    @endif
    @if ($caution && $caution !== $headline)
        <p class="ns-fit__caution">{{ $caution }}</p>
    @endif
</div>

@if (($meal ?? null) instanceof \App\Data\Nutrition\MealFacts && ! empty($fitSuggestions))
    @include('site.components.meal-suggestions', ['suggestions' => $fitSuggestions, 'meal' => $meal, 'editor' => $editor ?? false])
@endif

@php
    // The other limits it goes over, by name only; the rest of the detail is in "كيف حسبناها؟".
    $others = collect($causes ?? [])->reject(fn ($code) => $code === ($focus['code'] ?? null))
        ->map(fn ($code) => \App\Services\Site\MealCatalog::nutrientName($code)[0])->unique()->values();
@endphp
@if (! empty($why['steps']) || $others->isNotEmpty() || ! empty($notes) || ! empty($basis))
    <details class="ns-why">
        <summary>كيف حسبناها؟</summary>
        @if (! empty($why['steps']))
            <ol>
                @foreach ($why['steps'] as $step)
                    <li>{{ $step }}</li>
                @endforeach
            </ol>
        @endif
        @if ($others->isNotEmpty())
            <p class="ns-why__also">وكمان أكثر من حصتك: {{ $others->join('، ') }}.</p>
        @endif
        @foreach ($notes ?? [] as $note)
            <p class="ns-why__note">{{ $note }}</p>
        @endforeach
        @if (! empty($basis))
            <p class="ns-why__note">مقارنةً ب{{ $basis }}.</p>
        @endif
        @if ($refs->isNotEmpty())
            <p class="ns-why__refs">المرجع:
                @foreach ($refs as $ref)
                    <a href="{{ $ref['url'] }}" rel="noopener" target="_blank">{{ $ref['org'] }} {{ $ref['year'] }}</a>@if (! $loop->last)، @endif
                @endforeach
            </p>
        @endif
    </details>
@endif
