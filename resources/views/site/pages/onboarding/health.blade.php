@extends('site.layouts.onboarding')

@section('title', 'صحتي')
@section('heading', 'صحتك')
@section('lead', 'إذا عندك حساسية من أكل، منعلّمك بكل وجبة فيها شي بيضرّك.')

@section('form')
    @php
        $sent = session()->hasOldInput();
        $chosen = array_values((array) ($sent ? old('allergies', []) : ($profile->allergies ?? [])));
        $state = [
            'chosen' => $chosen,
            // "ما عندي حساسية" is said once the step was answered with nothing (decision 2a).
            'none' => ! $chosen && ! $sent && $profile->completed_at !== null,
            'consent' => (bool) old('consent', $profile->health_consent_at),
            'draftKey' => 'ns-draft:'.auth()->id().':health',
            'sent' => $sent,
        ];
    @endphp
    <form class="ns-form" method="post" action="{{ route('site.onboarding.health') }}" novalidate
          x-data="healthStep(@js($state))" x-effect="saveDraft()" @submit="clearDraft()">
        @csrf
        @include('site.partials.draft-note')

        <fieldset class="ns-field">
            <legend class="ns-field__label">الحساسية</legend>
            <p class="ns-field__question">عندك حساسية من شي أكل؟</p>
            <p class="ns-field__hint">اختار كل اللي عندك، أو «ما عندي حساسية».</p>
            <div class="ns-picks">
                <label class="ns-pick ns-pick--none">
                    <input class="ns-type__radio" type="checkbox" x-model="none" @change="if (none) chosen = []">
                    <span class="ns-pick__box" aria-hidden="true"></span>
                    <span class="ns-pick__name">ما عندي حساسية</span>
                </label>
                @foreach ($options['allergens'] as $allergen)
                    <label class="ns-pick">
                        <input class="ns-type__radio" type="checkbox" name="allergies[]" value="{{ $allergen->value }}"
                               x-model="chosen" @change="if (chosen.length) none = false" @checked(in_array($allergen->value, $chosen, true))>
                        <span class="ns-pick__box" aria-hidden="true"></span>
                        <span class="ns-pick__name">{{ $allergen->label() }}</span>
                        <span class="ns-pick__hint">{{ $allergen->examples() }}</span>
                    </label>
                @endforeach
            </div>
            @error('allergies')<p class="ns-field__error">{{ $message }}</p>@enderror
            @error('allergies.*')<p class="ns-field__error">{{ $message }}</p>@enderror
        </fieldset>

        <div x-show="chosen.length" x-cloak>
            <label class="ns-check ns-consent">
                <input type="checkbox" name="consent" value="1" x-model="consent" @checked($state['consent'])>
                <span>بوافق إنو NutriSyria تحفظ هالمعلومات لتعطيني نتائج بتناسبني. بتنحفظ مشفّرة، وما حدا بيشوفها إلا أخصائي أنا بختاره، وفيني امسحها وقت ما بدي.</span>
            </label>
            @error('consent')<p class="ns-field__error">{{ $message }}</p>@enderror
        </div>

        {{-- The owner's decision: the platform is for healthy adults and people who train, not yet for pregnancy. --}}
        <div class="ns-notice" role="note">
            <span class="ns-notice__icon">@include('site.partials.icon', ['name' => 'heart'])</span>
            <p class="ns-notice__text"><b>قبل ما تكمّل:</b> NutriSyria هلق للكبار الأصحاء واللي بيتمرّنوا. إذا كنتِ حامل أو مرضعة، أو عندك حالة صحية، احتياجك بيحدده طبيبك أو أخصائي تغذية، مو هالحساب.</p>
        </div>

        <div class="ns-form__row">
            <a class="ns-btn ns-btn--ghost" href="{{ route('site.onboarding.show', \App\Enums\OnboardingStep::Activity) }}">السابق</a>
            <button class="ns-btn ns-btn--primary" type="submit" x-text="chosen.length || none ? 'احسب احتياجي' : 'تخطّى واحسب احتياجي'">احسب احتياجي</button>
        </div>
    </form>
@endsection
