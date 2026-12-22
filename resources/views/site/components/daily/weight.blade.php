{{--
    "وزنك": one sentence on how it moved, the way from the start to the goal weight with "هلّق" on it,
    and today's weight right here (− / +, the slider, or typed). The goal weight is optional, and
    only for someone losing or gaining. Params $weight (WeightCard), $managed (a nutritionist manages
    the profile: the weight goes to them, and the goal is theirs to set).
--}}
@php
    $kg = fn (float $n) => rtrim(rtrim(number_format($n, 1), '0'), '.');
    $at = $weight->goal !== null ? $weight->percent() : null;
    $value = (float) (is_numeric(old('weight_kg')) ? old('weight_kg') : ($weight->current ?? 70));
    $goal = auth()->user()->profile?->goal;
    $sets = ! $managed && $weight->current !== null && in_array($goal, [\App\Enums\Goal::Lose, \App\Enums\Goal::Gain], true);
    $weeks = $weight->changeWeeks.' '.($weight->changeWeeks <= 10 ? 'أسابيع' : 'أسبوع');
@endphp
<section class="ns-day__card ns-way" id="weight" aria-labelledby="weight-title">
    <div class="ns-way__head">
        <h2 id="weight-title">وزنك</h2>
        @if ($weight->due)
            <span class="ns-way__due">صار وقت توزن</span>
        @endif
    </div>

    <p class="ns-way__text">
        @if ($weight->goal !== null)
            @if ($weight->left() <= 0)
                وصلت لهدفك
            @else
                @if ($weight->done() > 0)
                    {{ $weight->goal < $weight->start ? 'نزلت' : 'زدت' }} <b class="ns-num">{{ $kg($weight->done()) }}</b> كغ،
                @endif
                باقيلك <b class="ns-num">{{ $kg($weight->left()) }}</b> كغ
            @endif
        @elseif ($weight->change !== null)
            @if ($weight->change == 0)
                ثابت
            @else
                {{ $weight->change < 0 ? 'نزلت' : 'زدت' }} <b class="ns-num">{{ $kg(abs($weight->change)) }}</b> كغ
            @endif
            {{ $weight->changeWeeks === 1 ? 'بأسبوع' : ($weight->changeWeeks === 2 ? 'بأسبوعين' : 'بـ'.$weeks) }}
        @elseif ($weight->daysSince === null)
            سجّله مرة بالأسبوع، ومنحدّث احتياجك عليه لحاله.
        @endif
    </p>

    @if ($at !== null)
        <div class="ns-way__road" role="img" aria-label="من {{ $kg($weight->start) }} لـ{{ $kg($weight->goal) }} كغ، وصلت {{ $at }}%">
            <i style="width: {{ $at }}%"></i>
            <b style="inset-inline-start: {{ max(14, min(86, $at)) }}%">هلّق <span class="ns-num">{{ $kg($weight->current) }}</span></b>
        </div>
        <p class="ns-way__ends">
            <span>بلّشت <b class="ns-num">{{ $kg($weight->start) }}</b></span>
            <span>هدفك <b class="ns-num">{{ $kg($weight->goal) }}</b> كغ</span>
        </p>
    @endif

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
