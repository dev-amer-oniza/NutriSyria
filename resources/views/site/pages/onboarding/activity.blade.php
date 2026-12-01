@extends('site.layouts.onboarding')

@section('title', 'نشاطي وهدفي')
@section('heading', 'نشاطك وهدفك')

@section('form')
    @php
        // The saved rows as the question's answers (rows of one sport from before are joined),
        // or what was just sent when the form comes back with an error.
        $saved = \App\Services\Nutrition\Criteria\SportAnswers::fromRows($profile->exercises, $profile->training_days);
        $sent = session()->hasOldInput();
        $chosen = $sent ? array_values((array) old('sports', [])) : array_keys($saved['sports']);
        $sports = [];
        foreach ($options['exercises'] as $key => $exercise) {
            $sports[$key] = [
                'days' => (int) ($sent ? old("sport_days.$key") : ($saved['sports'][$key]['days'] ?? 0)),
                'minutes' => (int) ($sent ? old("sport_minutes.$key") : ($saved['sports'][$key]['minutes'] ?? 0)),
            ];
        }
        $workDays = (int) old('work_days', $profile->work_days ?? 0);
        $state = [
            'day' => old('daily_life', $profile->daily_life?->value),
            'workDays' => $workDays ?: null,
            'days' => $sent ? (old('training_days') === null || old('training_days') === '' ? null : (int) old('training_days')) : ($profile->daily_life ? $saved['days'] : null),
            'chosen' => $chosen,
            'sports' => $sports,
            'perHour' => $options['perHour'],
            'max' => (int) config('nutrition_criteria.max_exercises'),
            'more' => collect($chosen)->contains(fn ($k) => empty($options['exercises'][$k]['popular'])),
            'names' => collect($options['exercises'])->map(fn ($e) => $e['label'])->all(),
            'asks' => collect($options['exercises'])->map(fn ($e) => $e['ask'])->all(),
            'dayNames' => collect($options['days'])->mapWithKeys(fn ($d) => [$d->value => $d->label()])->all(),
            'workDayKinds' => collect($options['days'])->filter(fn ($d) => $d->hasWorkDays())->map(fn ($d) => $d->value)->values()->all(),
            'goal' => old('goal', $profile->goal?->value),
            'draftKey' => 'ns-draft:'.auth()->id().':activity',
            'sent' => $sent,
        ];
        // Cards by kind (move, strength, ball), each kind with its colour; the popular ones first.
        $groupOrder = array_flip(array_keys(config('nutrition_criteria.exercise_groups')));
        $byGroup = fn (array $list) => collect($list)->sortBy(fn ($e) => $groupOrder[$e['group']])->all();
        $popular = $byGroup(array_filter($options['exercises'], fn ($e) => ! empty($e['popular'])));
        $others = $byGroup(array_filter($options['exercises'], fn ($e) => empty($e['popular'])));
        $minutes = \App\Services\Nutrition\Criteria\SportAnswers::minuteOptions();
    @endphp
    <form class="ns-form ns-activity" method="post" action="{{ route('site.onboarding.activity') }}" novalidate
          x-data="activityStep(@js($state))" x-effect="saveDraft()" @submit="clearDraft()">
        @csrf
        @include('site.partials.draft-note')

        {{-- 1. The day without exercise (each part on its own colour, the owner's decision a) --}}
        <div class="ns-act-panel ns-act-panel--sage">
        @include('site.components.form.choice-cards', [
            'name' => 'daily_life', 'legend' => 'نشاطك اليومي', 'cols' => 2, 'model' => 'day',
            'question' => 'كيف بيكون يومك عادةً بعيداً عن الرياضة؟',
            'hint' => 'اختار الوصف الأقرب لحياتك اليومية، بدون ما تحسب وقت التمرين.',
            'selected' => $profile->daily_life?->value,
            'options' => collect($options['days'])->mapWithKeys(fn ($d) => [$d->value => ['label' => $d->label(), 'hint' => $d->examples(), 'icon' => $d->icon()]])->all(),
        ])

        <fieldset class="ns-field ns-activity__sub" x-show="hasWorkDays()" x-cloak>
            <legend class="ns-field__label">كم يوم بالأسبوع عندك دوام أو دراسة؟</legend>
            <p class="ns-field__hint">باقي الأيام منحسبها كأنك بالبيت.</p>
            <div class="ns-days ns-days--week">
                @foreach (range(1, 7) as $n)
                    <label class="ns-chip ns-days__day">
                        <input class="ns-type__radio" type="radio" name="work_days" value="{{ $n }}" x-model.number="workDays" @checked($workDays === $n)>
                        <span class="ns-num">{{ $n }}</span>
                    </label>
                @endforeach
            </div>
            @error('work_days')<p class="ns-field__error">{{ $message }}</p>@enderror
        </fieldset>
        </div>

        {{-- 2. Exercise --}}
        <fieldset class="ns-field ns-train ns-act-panel ns-act-panel--sand">
            <legend class="ns-field__label">الرياضة</legend>
            <p class="ns-field__question">هل بتمارس رياضة خلال الأسبوع؟</p>
            <p class="ns-field__hint">إذا إي، حدّد نوع الرياضة وعدد المرات بالأسبوع.</p>

            <p class="ns-train__q" id="train-days">كم يوم بالأسبوع بتتمرّن؟</p>
            <div class="ns-days ns-days--training" role="radiogroup" aria-labelledby="train-days">
                @foreach (range(0, 7) as $n)
                    <label @class(['ns-chip', 'ns-days__day', 'ns-days__none' => $n === 0])>
                        <input class="ns-type__radio" type="radio" name="training_days" value="{{ $n }}" x-model.number="days">
                        @if ($n === 0)<span>ولا يوم</span>@else<span class="ns-num">{{ $n }}</span>@endif
                    </label>
                @endforeach
            </div>
            @error('training_days')<p class="ns-field__error">{{ $message }}</p>@enderror

            <div class="ns-train__more" x-show="days > 0" x-cloak>
                <p class="ns-train__q" id="train-what">شو نوع الرياضة؟</p>
                <p class="ns-field__hint">اختار وحدة أو أكتر، لحد {{ config('nutrition_criteria.max_exercises') }}.</p>
                <div class="ns-sports" role="group" aria-labelledby="train-what">
                    @foreach ([$popular, $others] as $group => $list)
                        @foreach ($list as $key => $exercise)
                            <label class="ns-sportcard" @if ($group === 1) x-show="more || chosen.includes('{{ $key }}')" x-cloak @endif
                                   :class="{ 'is-off': ! chosen.includes('{{ $key }}') && chosen.length >= max }">
                                <input class="ns-type__radio" type="checkbox" name="sports[]" value="{{ $key }}" x-model="chosen"
                                       :disabled="! chosen.includes('{{ $key }}') && chosen.length >= max">
                                <span class="ns-sportcard__check" aria-hidden="true"></span>
                                <span class="ns-sportcard__icon">@include('site.partials.activity-icon', ['name' => $exercise['icon']])</span>
                                <span class="ns-sportcard__name">{{ $exercise['label'] }}</span>
                            </label>
                        @endforeach
                    @endforeach
                </div>
                <button class="ns-btn ns-btn--secondary ns-btn--sm ns-train__others" type="button" x-show="! more" @click="more = true">رياضات تانية</button>
                <p class="ns-field__hint ns-train__full" x-show="chosen.length >= max" x-cloak>اخترت {{ config('nutrition_criteria.max_exercises') }} رياضات. لتبدّل وحدة، شيل غيرها أول.</p>
                @error('sports')<p class="ns-field__error">{{ $message }}</p>@enderror

                <template x-for="key in chosen" :key="key">
                    <div class="ns-sportq">
                        <div class="ns-sportq__head">
                            <span class="ns-sportq__icon" x-html="iconOf(key)"></span>
                            <p class="ns-sportq__title" x-text="names[key]"></p>
                            <button class="ns-sportq__remove" type="button" @click="remove(key)" :aria-label="'شيل ' + names[key]">شيل</button>
                        </div>

                        <template x-if="asksDays()">
                            <div>
                                <p class="ns-sportq__ask" x-text="'كم يوم من ' + ofDays() + ' ' + asks[key] + '؟'"></p>
                                <div class="ns-days">
                                    <template x-for="n in days" :key="n">
                                        <label class="ns-chip ns-days__day">
                                            <input class="ns-type__radio" type="radio" :name="`sport_days[${key}]`" :value="n" x-model.number="sports[key].days">
                                            <span class="ns-num" x-text="n"></span>
                                        </label>
                                    </template>
                                </div>
                            </div>
                        </template>
                        <template x-if="! asksDays()">
                            <div>
                                <input type="hidden" :name="`sport_days[${key}]`" :value="days">
                                <p class="ns-sportq__auto" x-text="allDaysText(key)"></p>
                            </div>
                        </template>

                        <p class="ns-sportq__ask">كم دقيقة تقريباً بكل مرة؟</p>
                        <div class="ns-days ns-days--minutes">
                            @foreach ($minutes as $m)
                                <label class="ns-chip ns-days__day ns-days__min">
                                    <input class="ns-type__radio" type="radio" :name="`sport_minutes[${key}]`" value="{{ $m }}" x-model.number="sports[key].minutes">
                                    <span><bdi class="ns-num" dir="ltr">{{ $m }}{{ $loop->last ? '+' : '' }}</bdi> د</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                </template>
                @foreach ($errors->get('sport_days.*') + $errors->get('sport_minutes.*') as $messages)
                    <p class="ns-field__error">{{ $messages[0] }}</p>
                @endforeach
            </div>
        </fieldset>

        {{-- What was chosen so far, as the person reads it: one row a thing, each with its icon. --}}
        <section class="ns-actsum" x-show="day || days !== null" x-cloak aria-live="polite" aria-labelledby="actsum-title">
            <h2 class="ns-actsum__title" id="actsum-title">ملخّص نشاطك</h2>
            <ul class="ns-actsum__rows">
                <li class="ns-actsum__row ns-actsum__row--day" x-show="day">
                    <span class="ns-actsum__icon" x-html="dayIconOf(day)"></span>
                    <span class="ns-actsum__text">
                        <small>يومك</small>
                        <b x-text="dayNames[day]"></b>
                        <span x-show="hasWorkDays() && workDays" x-text="dayCountText(workDays) + ' دوام أو دراسة بالأسبوع'"></span>
                    </span>
                </li>
                <li class="ns-actsum__row ns-actsum__row--rest" x-show="days === 0">
                    <span class="ns-actsum__icon">@include('site.partials.activity-icon', ['name' => 'calendar-week'])</span>
                    <span class="ns-actsum__text"><small>رياضتك</small><b>بلا رياضة</b></span>
                </li>
                <li class="ns-actsum__row ns-actsum__row--rest" x-show="days > 0 && chosen.length === 0">
                    <span class="ns-actsum__icon">@include('site.partials.activity-icon', ['name' => 'calendar-week'])</span>
                    <span class="ns-actsum__text"><small>رياضتك</small><b x-text="dayCountText(days) + ' تمرين بالأسبوع'"></b><span>اختار نوع الرياضة.</span></span>
                </li>
                <template x-for="key in chosen" :key="key">
                    <li class="ns-actsum__row ns-actsum__row--sport">
                        <span class="ns-actsum__icon" x-html="iconOf(key)"></span>
                        <span class="ns-actsum__text">
                            <b x-text="names[key]"></b>
                            <span class="ns-actsum__facts">
                                <span>@include('site.partials.activity-icon', ['name' => 'calendar-week'])<span x-text="daysOf(key) ? dayCountText(daysOf(key)) + ' بالأسبوع' : 'كم يوم؟'"></span></span>
                                <span>@include('site.partials.activity-icon', ['name' => 'clock'])<span x-text="minutesText(key)"></span></span>
                            </span>
                        </span>
                    </li>
                </template>
            </ul>
            <p class="ns-actsum__extra" x-show="extra() > 0">
                <span class="ns-actsum__icon">@include('site.partials.activity-icon', ['name' => 'flame'])</span>
                <span class="ns-actsum__text"><b><span dir="ltr">+<span class="ns-num" x-text="extra()"></span></span> سعرة باليوم</b><span>هيك بتزيد رياضتك احتياجك.</span></span>
            </p>
        </section>

        {{-- 3. The goal --}}
        <div class="ns-act-panel ns-act-panel--blush ns-act-panel--goal">
        @include('site.components.form.choice-cards', [
            'name' => 'goal', 'legend' => 'هدفك', 'selected' => $profile->goal?->value, 'model' => 'goal',
            'options' => collect($options['goals'])->mapWithKeys(fn ($g) => [$g->value => ['label' => $g->label(), 'icon' => $g->icon()]])->all(),
        ])
        </div>

        {{-- Each day's and sport's picture, for the question cards and the summary --}}
        @foreach ($options['days'] as $dayOption)
            <template data-day-icon="{{ $dayOption->value }}">@include('site.partials.activity-icon', ['name' => $dayOption->icon()])</template>
        @endforeach
        @foreach ($options['exercises'] as $key => $exercise)
            <template data-sport-icon="{{ $key }}">@include('site.partials.activity-icon', ['name' => $exercise['icon']])</template>
        @endforeach

        <div class="ns-form__row">
            <a class="ns-btn ns-btn--ghost" href="{{ route('site.onboarding.show', \App\Enums\OnboardingStep::Body) }}">السابق</a>
            <button class="ns-btn ns-btn--primary" type="submit">التالي</button>
        </div>
    </form>
@endsection
