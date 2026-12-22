{{--
    The three taps about sport: the training days a week, the sports, and for each how many of those
    days and minutes. Inside Alpine `activityStep` (App\Support\Site\ActivityAnswers::state), in the
    set-up's activity step and on "ملفي". Cards by kind (move, strength, ball), the popular ones first.
--}}
@php
    $exercises = config('nutrition_criteria.exercises');
    $max = (int) config('nutrition_criteria.max_exercises');
    $minutes = \App\Services\Nutrition\Criteria\SportAnswers::minuteOptions();
    $groupOrder = array_flip(array_keys(config('nutrition_criteria.exercise_groups')));
    $byGroup = fn (bool $popular) => collect($exercises)->filter(fn ($e) => $popular !== empty($e['popular']))
        ->sortBy(fn ($e) => $groupOrder[$e['group']])->all();
@endphp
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
    <p class="ns-field__hint">اختار وحدة أو أكتر، لحد {{ $max }}.</p>
    <div class="ns-sports" role="group" aria-labelledby="train-what">
        @foreach ([$byGroup(true), $byGroup(false)] as $group => $list)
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
    <p class="ns-field__hint ns-train__full" x-show="chosen.length >= max" x-cloak>اخترت {{ $max }} رياضات. لتبدّل وحدة، شيل غيرها أول.</p>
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
@foreach ($exercises as $key => $exercise)
    <template data-sport-icon="{{ $key }}">@include('site.partials.activity-icon', ['name' => $exercise['icon']])</template>
@endforeach
