{{--
    "أكلتها" on a meal's page: how much of it, and which meal of the day (this hour's meal is
    chosen first), then "سجّل · 337 سعرة". Param $meal (MealFacts). Logs to today, or to a past day
    chosen here or come from (LogDay); a past day's meal is not guessed from this hour.
--}}
@php
    $per100g = $meal->servingGrams === null;
    $kcal = (float) ($meal->nutrients['energy_kcal'] ?? 0);
    $amounts = \App\Services\Daily\DailyLog::amountsFor($meal);
    $now = \App\Enums\MealType::forHour(\App\Services\Daily\DailyLog::now()->hour)->value;
    $first = old('amount', 1.0);
    $days = \App\Services\Daily\LogDay::open();
    $today = $days[0]->toDateString();
    $kept = app(\App\Services\Daily\LogDay::class)->current();
    $day = \App\Services\Daily\LogDay::parse(old('day'))?->toDateString() ?? $kept->toDateString();
    $from = app(\App\Services\Daily\LogDay::class)->type()?->value;
    $type = old('meal_type', $from ?? ($day === $today ? $now : ''));
@endphp
<div class="ns-ate" x-data="{ sheet: {{ $errors->hasAny(['amount', 'day', 'meal_type']) ? "'ate'" : 'null' }}, amount: {{ (float) $first }}, kcal: {{ $kcal }}, sending: false, day: '{{ $day }}', type: '{{ $type }}', picked: {{ $from ? 'true' : 'false' }} }">
    <button class="ns-btn ns-btn--primary ns-ate__go" type="button" @click="sheet = 'ate'">
        @include('site.partials.icon', ['name' => 'plus'])أكلتها
    </button>
    @if ($kept->toDateString() === $today)
        <p class="ns-ate__hint">بتنحسب من احتياجك اليوم، بـ<a class="ns-link" href="{{ route('site.daily') }}">متابعتي</a>.</p>
    @else
        <p class="ns-ate__hint">رح تتسجّل على <b>{{ \App\Support\Site\SyrianDate::near($kept, $days[0]) }}</b>. <a class="ns-link" href="{{ route('site.daily') }}">رجوع لليوم</a></p>
    @endif

    <div class="ns-sheet-wrap" x-show="sheet === 'ate'" x-cloak @keydown.escape.window="sheet = null">
        <div class="ns-sheet-dim" @click="sheet = null"></div>
        <div class="ns-sheet" role="dialog" aria-modal="true" aria-labelledby="ate-title">
            <span class="ns-sheet__grab" aria-hidden="true"></span>
            <div class="ns-sheet__head">
                <span class="ns-sheet__mark">@include('site.partials.icon', ['name' => 'bowl'])</span>
                <div>
                    <h2 class="ns-sheet__title" id="ate-title">قديش أكلت من {{ $meal->name }}؟</h2>
                    <p class="ns-sheet__lead">{{ $per100g ? 'قيمها لكل 100 غ، فاختار الوزن تقريباً.' : ($meal->servingUnit->countable() ? 'كم '.$meal->servingUnit->getLabel().' أكلت؟' : $meal->servingUnit->one().' = اللي بيقدّمه المطعم.') }}</p>
                </div>
                <button class="ns-sheet__close" type="button" @click="sheet = null" aria-label="إغلاق">@include('site.partials.icon', ['name' => 'close'])</button>
            </div>

            <form class="ns-form ns-sheet__form" method="post"
                  action="{{ route('site.daily.store', $meal->id) }}"
                  @submit="if (sending) $event.preventDefault(); sending = true">
                @csrf
                <fieldset class="ns-field">
                    <legend class="ns-field__label">{{ $per100g ? 'الوزن' : ($meal->servingUnit->countable() ? 'العدد' : 'من '.$meal->servingUnit->definite()) }}</legend>
                    @include('site.components.daily.amounts', ['amounts' => $amounts, 'kcal' => $kcal, 'per100g' => $per100g, 'unit' => $meal->servingUnit, 'chosen' => $first])
                    @error('amount')<p class="ns-field__error">{{ $message }}</p>@enderror
                </fieldset>

                <div class="ns-field ns-sheet__day">
                    <label class="ns-field__label" for="ate-day">أي يوم؟</label>
                    <select class="ns-input" id="ate-day" name="day" x-model="day"
                            @change="if (! picked) type = day === '{{ $today }}' ? '{{ $now }}' : ''">
                        @foreach ($days as $d)
                            <option value="{{ $d->toDateString() }}" @selected($d->toDateString() === $day)>{{ \App\Support\Site\SyrianDate::near($d, $days[0]) }}</option>
                        @endforeach
                    </select>
                    @error('day')<p class="ns-field__error">{{ $message }}</p>@enderror
                </div>

                <fieldset class="ns-field">
                    <legend class="ns-field__label">أي وجبة؟</legend>
                    <div class="ns-choice-chips">
                        @foreach (\App\Enums\MealType::cases() as $t)
                            <label class="ns-choice-chip">
                                <input type="radio" name="meal_type" value="{{ $t->value }}" x-model="type" @change="picked = true" required @checked($type === $t->value)>
                                <span>{{ $t->label() }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('meal_type')<p class="ns-field__error">{{ $message }}</p>@enderror
                </fieldset>

                <button class="ns-btn ns-btn--primary ns-sheet__submit" type="submit" :disabled="sending">
                    <span x-show="!sending">سجّل · <span class="ns-num" x-text="Math.round(kcal * amount)">{{ round($kcal * $first) }}</span> سعرة</span>
                    <span x-show="sending" x-cloak>عم نسجّل…</span>
                </button>
            </form>
        </div>
    </div>
</div>
