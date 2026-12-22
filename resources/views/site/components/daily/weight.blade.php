{{--
    "وزنك": one sentence on how it moved, the way from the start to the goal weight with "هلّق" on it,
    and today's weight right here (− / +, the slider, or typed). The goal weight is optional, and
    only for someone losing or gaining. Params $weight (WeightCard), $managed (a nutritionist manages
    the profile: the weight goes to them, and the goal is theirs to set).
--}}
@php
    $kg = fn (float $n) => rtrim(rtrim(number_format($n, 1), '0'), '.');
    $value = (float) (is_numeric(old('weight_kg')) ? old('weight_kg') : ($weight->current ?? 70));
    $goal = auth()->user()->profile?->goal;
    $sets = ! $managed && $weight->current !== null && in_array($goal, [\App\Enums\Goal::Lose, \App\Enums\Goal::Gain], true);
@endphp
<section class="ns-day__card ns-way" id="weight" aria-labelledby="weight-title">
    <div class="ns-way__head">
        <h2 id="weight-title">وزنك</h2>
        @if ($weight->due)
            <span class="ns-way__due">صار وقت توزن</span>
        @endif
    </div>

    @include('site.components.daily.way')

    <form class="ns-way__form" method="post" action="{{ route('site.daily.weight') }}" data-swap
          x-data="{ kg: {{ $value }}, low: {{ max(30, floor($value) - 5) }}, high: {{ min(300, ceil($value) + 5) }}, move(d) { this.kg = Math.min(300, Math.max(30, Math.round((Number(this.kg) + d) * 10) / 10)); } }">
        @csrf
        <div class="ns-way__set">
            <button class="ns-day__round" type="button" @click="move(0.1)" aria-label="زيد 100 غرام">@include('site.partials.icon', ['name' => 'plus'])</button>
            <label><input class="ns-num" type="number" name="weight_kg" inputmode="decimal" step="0.1" min="30" max="300" x-model="kg" value="{{ $value }}" aria-label="وزنك اليوم بالكيلوغرام"> كغ</label>
            <button class="ns-day__round" type="button" @click="move(-0.1)" aria-label="نقّص 100 غرام">@include('site.partials.icon', ['name' => 'minus'])</button>
        </div>
        <input class="ns-way__range" type="range" :min="low" :max="high" step="0.1" x-model.number="kg" aria-label="وزنك اليوم">
        @error('weight_kg')<p class="ns-field__error">{{ $message }}</p>@enderror
        <button class="ns-day__soft" type="submit">سجّل وزن اليوم</button>
    </form>

    <p class="ns-way__when">
        @if ($weight->daysSince === 0)
            وزنت اليوم.
        @elseif ($weight->daysSince === 1)
            آخر مرة مبارح.
        @elseif ($weight->daysSince !== null)
            آخر مرة من <span class="ns-num">{{ $weight->daysSince }}</span> {{ $weight->daysSince <= 10 ? 'أيام' : 'يوم' }}.
        @endif
        @if ($managed)
            بيوصل وزنك لأخصائيّك، وهو بيحدّث ملفك.
        @endif
    </p>

    @if ($sets)
        <details class="ns-way__goal" @if ($errors->has('goal_weight_kg')) open @endif>
            <summary>{{ $weight->goal !== null ? 'غيّر وزن هدفك' : 'لأي وزن بدك توصل؟' }}</summary>
            <form method="post" action="{{ route('site.daily.goal-weight') }}" data-swap>
                @csrf
                <label class="ns-sr" for="goal_weight_kg">وزن هدفك بالكيلوغرام</label>
                <input class="ns-input" id="goal_weight_kg" name="goal_weight_kg" inputmode="decimal" value="{{ old('goal_weight_kg', $weight->goal !== null ? $kg($weight->goal) : '') }}" placeholder="مثلاً: {{ $goal === \App\Enums\Goal::Lose ? max(auth()->user()->profile->bmi()?->healthyMinKg ?? 0, (int) round($weight->current - 5)) : (int) round($weight->current + 5) }}">
                <button class="ns-day__soft" type="submit">احفظ</button>
            </form>
            @error('goal_weight_kg')<p class="ns-field__error">{{ $message }}</p>@enderror
            @if ($weight->goal !== null)
                <small>اتركه فاضي واحفظ لتشيله.</small>
            @endif
        </details>
    @endif
</section>
