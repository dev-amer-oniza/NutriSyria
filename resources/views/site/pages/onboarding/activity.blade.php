@extends('site.layouts.onboarding')

@section('title', 'نشاطي وهدفي')
@section('heading', 'نشاطك وهدفك')

@section('form')
    @php
        $state = \App\Support\Site\ActivityAnswers::state($profile);
        $workDays = (int) $state['workDays'];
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

            @include('site.components.form.sport')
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

        {{-- Each day's picture, for the summary (the sports' come with their question) --}}
        @foreach ($options['days'] as $dayOption)
            <template data-day-icon="{{ $dayOption->value }}">@include('site.partials.activity-icon', ['name' => $dayOption->icon()])</template>
        @endforeach

        <div class="ns-form__row">
            <a class="ns-btn ns-btn--ghost" href="{{ route('site.onboarding.show', \App\Enums\OnboardingStep::Body) }}">السابق</a>
            <button class="ns-btn ns-btn--primary" type="submit">التالي</button>
        </div>
    </form>
@endsection
