{{--
    One question at a time, opened from its own line (Alpine `profile`: `asked`). Each form is built
    when it opens, so what was typed and not saved is gone with it. The server's reason, if it
    refuses an answer, comes in `problem`. Params $profile, $weight, $full.
--}}
@php
    use App\Enums\Allergen;
    use App\Enums\DailyLife;
    use App\Enums\Sex;
    use App\Http\Requests\Profile\BodyStepRequest;

    $limits = BodyStepRequest::limits();
    $forms = [
        'who' => ['إنت', route('site.profile.body', 'who'), '{}'],
        'height' => ['الطول', route('site.profile.body', 'height'), '{}'],
        'weight' => ['وزنك اليوم', route('site.profile.weight'), '{}'],
    ];
    if ($full) {
        $answers = \App\Support\Site\ActivityAnswers::state($profile);
        $forms += [
            'day' => ['يومك', route('site.profile.activity', 'day'), \Illuminate\Support\Js::from(['day' => $answers['day'], 'work' => $answers['workDays'], 'kinds' => $answers['workDayKinds']])],
            // `sent` keeps the set-up's own draft out of it.
            'sport' => ['الرياضة', route('site.profile.activity', 'sport'), 'activityStep('.\Illuminate\Support\Js::from(['sent' => true] + $answers).')'],
        ];
    }
    $forms['allergies'] = ['الحساسية', route('site.profile.allergies'), \Illuminate\Support\Js::from(['chosen' => $profile->allergies ?? []])];
@endphp
@foreach ($forms as $key => [$title, $url, $state])
    <template x-if="asked === '{{ $key }}'">
        <form class="ns-add__in ns-ask__in" method="post" action="{{ $url }}" data-swap novalidate x-data="{{ $state }}">
            @csrf
            <div class="ns-add__head">
                <h2 id="ask-title">{{ $title }}</h2>
                <button class="ns-day__round" type="button" @click="$root.closest('dialog').close()" aria-label="إغلاق">@include('site.partials.icon', ['name' => 'close'])</button>
            </div>

            @switch($key)
                @case('who')
                    <fieldset class="ns-ask__part">
                        <legend>الجنس</legend>
                        <div class="ns-add__types">
                            @foreach (Sex::cases() as $sex)
                                <label><input class="ns-type__radio" type="radio" name="sex" value="{{ $sex->value }}" @checked($profile->sex === $sex)><span>{{ $sex->label() }}</span></label>
                            @endforeach
                        </div>
                    </fieldset>
                    <label class="ns-ask__part"><b>سنة ميلادك</b>
                        <input class="ns-input ns-num" name="birth_year" inputmode="numeric" maxlength="4" autocomplete="bday-year" value="{{ $profile->birth_year }}">
                    </label>
                    @break
                @case('height')
                    <label class="ns-ask__part"><b>طولك بالسنتيمتر</b>
                        <input class="ns-input ns-num" name="height_cm" inputmode="decimal" maxlength="5" value="{{ $profile->height_cm }}">
                        <small>من {{ $limits['height_cm'][0] }} لـ {{ $limits['height_cm'][1] }}</small>
                    </label>
                    @break
                @case('weight')
                    @include('site.components.daily.weigh-input', ['value' => (float) $weight->current])
                    <small>نفس الوزن اللي بيبيّن بـ«اليوم» و«تقدّمي».</small>
                    @break
                @case('day')
                    <fieldset class="ns-ask__part">
                        <legend>كيف بيكون يومك عادةً، بعيد عن الرياضة؟</legend>
                        <div class="ns-ask__days">
                            @foreach (DailyLife::cases() as $life)
                                <label><input class="ns-type__radio" type="radio" name="daily_life" value="{{ $life->value }}" x-model="day">
                                    <span>@include('site.partials.activity-icon', ['name' => $life->icon()])<b>{{ $life->label() }}</b><small>{{ $life->examples() }}</small></span></label>
                            @endforeach
                        </div>
                    </fieldset>
                    <fieldset class="ns-ask__part" x-show="kinds.includes(day)">
                        <legend>كم يوم بالأسبوع؟</legend>
                        <div class="ns-days ns-days--week">
                            @foreach (range(1, 7) as $n)
                                <label class="ns-chip ns-days__day"><input class="ns-type__radio" type="radio" name="work_days" value="{{ $n }}" x-model.number="work"><span class="ns-num">{{ $n }}</span></label>
                            @endforeach
                        </div>
                        <small>باقي الأيام منحسبها كأنك بالبيت.</small>
                    </fieldset>
                    @break
                @case('sport')
                    <div class="ns-ask__sport">@include('site.components.form.sport')</div>
                    @break
                @case('allergies')
                    <fieldset class="ns-ask__part">
                        <legend>شو بيحسّسك؟</legend>
                        <div class="ns-picks">
                            @foreach (Allergen::cases() as $allergen)
                                <label class="ns-pick">
                                    <input class="ns-type__radio" type="checkbox" name="allergies[]" value="{{ $allergen->value }}" x-model="chosen">
                                    <span class="ns-pick__box" aria-hidden="true"></span>
                                    <span class="ns-pick__name">{{ $allergen->label() }}</span>
                                    <span class="ns-pick__hint">{{ $allergen->examples() }}</span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    @if ($profile->health_consent_at)
                        <input type="hidden" name="consent" value="1">
                    @else
                        <label class="ns-check ns-consent" x-show="chosen.length">
                            <input type="checkbox" name="consent" value="1">
                            <span>بوافق إنو NutriSyria تحفظ هالمعلومات لتعطيني نتائج بتناسبني. بتنحفظ مشفّرة، وما حدا بيشوفها إلا أخصائي أنا بختاره، وفيني امسحها وقت ما بدي.</span>
                        </label>
                    @endif
                    <small>المنصة للبالغين الأصحاء، ومو مناسبة للحوامل والمرضعات وأصحاب الحالات المرضية هلّق.</small>
                    @break
            @endswitch

            <p class="ns-field__error" role="alert" x-show="problem" x-text="problem"></p>
            <button class="ns-prog__go ns-prof__go" type="submit">احفظ</button>
        </form>
    </template>
@endforeach
