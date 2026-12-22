{{--
    "شو أكلت؟": a plate for each meal of the day. Nothing opens under them until a plate is pressed;
    pressing it again closes it. Then the meal's lines (picture, calories, source, P C F, remove,
    − / +), a way to add one, and what the person usually eats at it.
    Params $day (DayLog), $plates and $usual (DailyView).
--}}
@php
    $icon = ['restaurant' => 'is-restaurant', 'brand' => 'is-brand', 'kitchen' => 'is-restaurant'];
    $date = $day->date->toDateString();
@endphp
<section class="ns-day__card ns-plates" aria-labelledby="plates-title">
    <h2 id="plates-title">شو أكلت؟</h2>
    <div class="ns-plates__row">
        @foreach (\App\Enums\MealType::cases() as $t)
            @php($lines = $plates[$t->value])
            @php($photo = collect($lines)->map(fn ($l) => $l['meal']?->image)->filter()->first())
            <button class="ns-mealpick" type="button" id="plate-{{ $t->value }}" aria-controls="panel-{{ $t->value }}"
                    aria-expanded="false" :aria-expanded="open === '{{ $t->value }}'" @click="open = open === '{{ $t->value }}' ? null : '{{ $t->value }}'">
                <span @class(['ns-mealpick__dish', 'is-empty' => ! $lines])>
                    @if ($photo)
                        <img src="{{ $photo }}" alt="" width="96" height="96">
                    @else
                        @include('site.partials.icon', ['name' => $lines ? 'bowl' : 'plus'])
                    @endif
                    @if (count($lines) > 1)
                        <em class="ns-num" aria-label="{{ count($lines) }} أكلات">{{ count($lines) }}</em>
                    @endif
                </span>
                {{ $t->label() }}
                <small>
                    @if (! $lines)
                        فاضي
                    @elseif (collect($lines)->contains(fn ($l) => $l['log']->counted()))
                        <span class="ns-num" x-text="format(total('energy_kcal', '{{ $t->value }}'))">{{ number_format(collect($lines)->sum(fn ($l) => round((float) $l['log']->energy_kcal))) }}</span> سعرة
                    @else
                        ما انحسبت
                    @endif
                </small>
            </button>
        @endforeach
    </div>

    <p class="ns-plates__hint" x-show="! open">{{ $day->open ? 'اضغط على صحن لتضيف أو تعدّل' : 'اضغط على صحن لتشوف شو أكلت فيه' }}</p>

    @foreach (\App\Enums\MealType::cases() as $t)
        <div class="ns-plates__panel" id="panel-{{ $t->value }}" role="region" aria-labelledby="plate-{{ $t->value }}" x-show="open === '{{ $t->value }}'" x-cloak>
            <div class="ns-plates__foods">
                @foreach ($plates[$t->value] as ['log' => $log, 'meal' => $meal])
                    <article class="ns-food">
                        <span class="ns-food__photo">
                            @if ($meal?->image)
                                <img src="{{ $meal->image }}" alt="" width="60" height="60" loading="lazy">
                            @else
                                @include('site.partials.icon', ['name' => 'bowl'])
                            @endif
                        </span>
                        <h3 class="ns-food__name">
                            @if ($meal)
                                <a href="{{ route('site.meals.show', $meal->id) }}">{{ $log->name }}</a>
                            @else
                                {{ $log->name }}
                            @endif
                        </h3>
                        @if ($log->counted())
                            <p class="ns-food__kcal"><b class="ns-num" x-text="format(value({{ $log->id }}, 'energy_kcal'))">{{ number_format(round($log->energy_kcal)) }}</b> سعرة</p>
                        @else
                            <p class="ns-food__asked">طلبنا إضافتها، ما انحسبت لسا</p>
                        @endif
                        @if ($log->source)
                            <span class="ns-food__source {{ $icon[$log->source->value] }}">{{ $log->source->label() }}</span>
                        @endif
                        <div class="ns-food__foot">
                            @if ($log->counted())
                                <p class="ns-food__pcf" dir="ltr">
                                    @foreach ([['P', 'بروتين', 'protein_g', 'protein'], ['C', 'كربوهيدرات', 'carbohydrate_g', 'carbs'], ['F', 'دهون', 'fat_g', 'fat']] as [$letter, $name, $code, $key])
                                        <span title="{{ $name }}"><i class="is-{{ $key }}" aria-hidden="true">{{ $letter }}</i><span class="ns-sr">{{ $name }}</span> <b class="ns-num" x-text="format(value({{ $log->id }}, '{{ $code }}'))">{{ round($log->{$code}) }}</b></span>
                                    @endforeach
                                </p>
                            @endif
                            <form method="post" action="{{ route('site.daily.destroy', $log->id) }}" data-swap>
                                @csrf @method('DELETE')
                                <button class="ns-food__remove" type="submit" aria-label="احذف {{ $log->name }}" title="احذف">@include('site.partials.icon', ['name' => 'trash'])</button>
                            </form>
                            @if ($log->counted())
                                <div class="ns-food__amount" role="group" aria-label="كمية {{ $log->name }}">
                                    <button type="button" @click="step({{ $log->id }}, 1)" :disabled="! next({{ $log->id }}, 1)" aria-label="أكتر">@include('site.partials.icon', ['name' => 'plus'])</button>
                                    <b class="ns-num" aria-live="polite" title="{{ \App\Services\Daily\DailyLog::amountLabel($log->amount, $log->per_100g, $log->serving_unit) }}"
                                       :title="now({{ $log->id }}).label" :aria-label="now({{ $log->id }}).label" x-text="now({{ $log->id }}).short">{{ \App\Services\Daily\DailyLog::amountShort($log->amount, $log->per_100g) }}</b>
                                    <button type="button" @click="step({{ $log->id }}, -1)" :disabled="! next({{ $log->id }}, -1)" aria-label="أقل">@include('site.partials.icon', ['name' => 'minus'])</button>
                                </div>
                            @endif
                        </div>
                    </article>
                @endforeach

                @if ($day->open)
                    <a class="ns-food ns-food--add" href="{{ route('site.daily.add', ['day' => $date, 'meal' => $t->value]) }}">@include('site.partials.icon', ['name' => 'plus'])أضف أكلة</a>
                @endif
            </div>

            @if ($day->open)
                @if ($usual[$t->value])
                    <h3 class="ns-plates__usual-title">أكلاتك المعتادة، بضغطة</h3>
                    <div class="ns-plates__usual">
                        @foreach ($usual[$t->value] as ['meal' => $meal, 'amount' => $amount])
                            <form method="post" action="{{ route('site.daily.store', $meal->id) }}" data-swap>
                                @csrf
                                <input type="hidden" name="amount" value="{{ $amount }}">
                                <input type="hidden" name="meal_type" value="{{ $t->value }}">
                                <input type="hidden" name="day" value="{{ $date }}">
                                <button type="submit" aria-label="سجّل {{ $meal->name }}">
                                    <span class="ns-food__photo">
                                        @if ($meal->image)
                                            <img src="{{ $meal->image }}" alt="" width="40" height="40" loading="lazy">
                                        @else
                                            @include('site.partials.icon', ['name' => 'bowl'])
                                        @endif
                                    </span>
                                    <span>
                                        <strong>{{ $meal->name }}</strong>
                                        <small>{{ \App\Services\Daily\DailyLog::amountLabel($amount, $meal->servingGrams === null, $meal->servingUnit) }} · <span class="ns-num">{{ number_format(round(($meal->nutrients['energy_kcal'] ?? 0) * $amount)) }}</span> سعرة</small>
                                    </span>
                                </button>
                            </form>
                        @endforeach
                    </div>
                @endif
                <button class="ns-plates__ask" type="button" @click="askType = '{{ $t->value }}'; sheet = 'request'">أكلت شي مو موجود؟</button>
            @elseif (! $plates[$t->value])
                <p class="ns-plates__hint">ما سجّلت شي. فيك تضيف أكل لآخر {{ config('site.daily.log_back_days') }} أيام بس.</p>
            @endif
        </div>
    @endforeach
</section>
