@extends('site.layouts.track')

@section('title', 'متابعتي: ملفي')

{{--
    "ملفي" (ProfileView), as designed in docs/design/yawmi.html: the goal with what it makes of the
    day before it is saved, the limits and the working behind them, then the body and the activity,
    a line and a question each. Alpine `profile` opens the questions and saves without a reload;
    without it each line leads to its step of the set-up.
--}}
@php
    use App\Enums\OnboardingStep;

    $stepOf = fn (string $row) => route('site.onboarding.show', in_array($row, ['day', 'sport'], true) ? OnboardingStep::Activity : OnboardingStep::Body);
@endphp

@section('track-data')
    x-data="profile" @click="press($event)" @submit.window="send($event)"
@endsection

@section('track')
    <h1 class="ns-day__date ns-prog__title">ملفي وهدفي</h1>

    <div id="profile-body" class="ns-prof ns-day__in" :class="busy && 'is-busy'">
        <div class="ns-prof__side">
            @if ($sheet)
                @include('site.components.profile.goal')
                @include('site.components.profile.limits')
            @elseif ($full)
                <section class="ns-day__card">
                    <h2>احتياجك</h2>
                    <p class="ns-prof__mute">حساب الاحتياج اليومي متاح من عمر {{ config('nutrition_criteria.min_age') }} سنة.</p>
                </section>
            @else
                <section class="ns-day__card">
                    <h2>{{ $profile->hasBody() ? 'باقي خطوة وحدة لتعرف احتياجك' : 'خطوتين وبتعرف احتياجك' }}</h2>
                    <ul class="ns-prof__steps">
                        <li @class(['is-done' => $profile->hasBody()])><i aria-hidden="true">{{ $profile->hasBody() ? '✓' : 1 }}</i>جسمك @if ($profile->hasBody())<span class="ns-sr">، تم</span>@endif</li>
                        <li><i aria-hidden="true">2</i>يومك ورياضتك وهدفك</li>
                    </ul>
                    <a class="ns-prog__go" href="{{ route('site.onboarding.show', $profile->nextStep()) }}">كمّل ملفك</a>
                </section>
            @endif
        </div>

        <div class="ns-prof__side">
            @if ($rows)
                <section class="ns-day__card" aria-labelledby="body-title">
                    <h2 id="body-title">جسمك{{ $full ? ' ونشاطك' : '' }}</h2>
                    <p class="ns-prof__mute">اضغط على أي سطر لتعدّله</p>
                    <ul class="ns-prof__rows">
                        @foreach ($rows as $row => [$name, $value])
                            <li><a href="{{ $stepOf($row) }}" data-ask="{{ $row }}">
                                <span>{{ $name }}</span><b>{{ $value }}</b>@include('site.partials.icon', ['name' => 'arrow'])
                            </a></li>
                        @endforeach
                    </ul>
                    @if ($bmi)
                        <p class="ns-prof__bmi">وزنك <b>{{ $bmi->label }}</b> لطولك
                            <small>الوزن الصحي لطولك بين <span class="ns-num">{{ $bmi->healthyMinKg }}</span> و<span class="ns-num">{{ $bmi->healthyMaxKg }}</span> كغ. هاد تقدير عام، ما بيفرّق بين العضل والدهون.</small>
                        </p>
                    @endif
                </section>

                <section class="ns-day__card" aria-labelledby="allergy-title">
                    <h2 id="allergy-title">الحساسية</h2>
                    @if ($allergies)
                        <ul class="ns-prof__tags">
                            @foreach ($allergies as $allergy)<li>{{ $allergy }}</li>@endforeach
                        </ul>
                        <p class="ns-prof__mute">منحذّرك بكل وجبة فيها شي منها.</p>
                    @else
                        <p class="ns-prof__mute">ما حدّدت حساسية. إذا عندك، منحذّرك من الوجبات اللي فيها.</p>
                    @endif
                    <div class="ns-prof__acts">
                        <a class="ns-day__soft ns-prof__soft" href="{{ route('site.onboarding.show', $profile->nextStep() ?? OnboardingStep::Health) }}" data-ask="allergies">{{ $allergies ? 'عدّل الحساسية' : 'ضيف حساسية' }}</a>
                        @if ($profile->allergies || $profile->health_consent_at)
                            <form method="post" action="{{ route('site.health.destroy') }}" data-swap x-data="{ sure: false }"
                                  @submit="if (! sure) { sure = true; $event.preventDefault(); $event.stopPropagation(); }">
                                @csrf @method('delete')
                                <button class="ns-eat__link ns-prof__wipe" type="submit"><span x-text="sure ? 'متأكد؟ اضغط كمان مرة لتنحذف' : 'احذف بياناتي الصحية'" aria-live="polite">احذف بياناتي الصحية</span></button>
                            </form>
                        @endif
                    </div>
                </section>
            @endif

            @if ($consultation)
                <section class="ns-day__card">
                    <h2>طلبك عند {{ $consultation->nutritionist->nutritionistProfile?->display_name ?? $consultation->nutritionist->name }}</h2>
                    <p class="ns-prof__mute">ناطرين رده. بس يقبل، بيصير يحدد أرقامك معك.</p>
                    <div class="ns-prof__acts"><a class="ns-day__soft ns-prof__soft" href="{{ route('site.my-nutritionist') }}">شوف الطلب</a></div>
                </section>
            @elseif (! auth()->user()->allows(\App\Auth\Access::CONSULTATIONS_PROVIDE))
                <section class="ns-day__card">
                    <h2>بدك حدا يتابع معك؟</h2>
                    <p class="ns-prof__mute">الأخصائي بيشوف يومك وبيكتبلك خطة على قياسك.</p>
                    <div class="ns-prof__acts"><a class="ns-day__soft ns-prof__soft" href="{{ route('site.nutritionists') }}">اختار أخصائي</a></div>
                </section>
            @endif
        </div>

        @if ($rows)
            <dialog class="ns-add ns-ask" id="ask" aria-labelledby="ask-title" @close="asked = null" @click.self="$el.close()">
                @include('site.components.profile.questions')
            </dialog>
        @endif
    </div>
@endsection
