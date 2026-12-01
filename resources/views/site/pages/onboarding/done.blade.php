@extends('site.layouts.app')

@section('title', 'احتياجك اليومي')

@section('content')
    <section class="ns-onboarding">
        <div class="ns-onboarding__box ns-onboarding__box--wide">
            @if ($sheet)
                @php
                    // A person needs one number and one comparison they can act on; the rest is one
                    // tap away under "تفاصيل أكتر" (the owner's decision 1a).
                    $kcal = $sheet->get('energy_kcal');
                    $meal = (int) round($sheet->perMeal($kcal));
                    $energy = $sheet->energy;
                    $for = match ($profile->goal) {
                        \App\Enums\Goal::Lose => 'لتنزّل وزنك',
                        \App\Enums\Goal::Gain => 'لتزيد وزنك',
                        default => 'لتحافظ على وزنك',
                    };
                    $macros = [
                        ['key' => 'protein_g', 'name' => 'بروتين', 'class' => 'ns-key-protein'],
                        ['key' => 'carbohydrate_g', 'name' => 'كربوهيدرات', 'class' => 'ns-key-carbs'],
                        ['key' => 'fat_g', 'name' => 'دهون', 'class' => 'ns-key-fat'],
                    ];
                @endphp
                <p class="ns-eyebrow">خلص ملفك</p>
                <h1 class="t-title ns-auth__heading">هيدا احتياجك اليومي</h1>

                <div class="ns-needs ns-result">
                    <div class="ns-needs__energy">
                        <span class="ns-num t-figure-xl" data-count>{{ number_format($kcal->value) }}</span>
                        <span class="ns-energy__unit">سعرة باليوم {{ $for }}</span>
                    </div>
                    @if ($sheet->meal)
                        <p class="ns-needs__meal">يعني غداؤك بخطة أخصائيّك حوالي <b class="ns-num">{{ number_format($meal) }}</b> سعرة. <a class="ns-link" href="{{ route('site.criteria') }}#plan">شوف خطتك</a></p>
                    @else
                        <p class="ns-needs__meal">يعني الوجبة الرئيسية حوالي <b class="ns-num">{{ number_format($meal) }}</b> سعرة، وعلى هالرقم منقيّم كل وجبة إلك.</p>
                    @endif

                    <ul class="ns-result__macros" aria-label="البروتين والكربوهيدرات والدهون باليوم">
                        @foreach ($macros as $macro)
                            <li>
                                <span class="ns-result__key {{ $macro['class'] }}" aria-hidden="true"></span>
                                <span class="ns-result__name">{{ $macro['name'] }}</span>
                                <span class="ns-result__value"><b class="ns-num">{{ number_format($sheet->get($macro['key'])->value) }}</b> غ</span>
                            </li>
                        @endforeach
                    </ul>

                    {{-- What the person should know now stays in view: a goal that does not suit their weight, or a held deficit. --}}
                    @if ($bmi?->warning)
                        <p class="ns-result__note" role="note">{{ $bmi->warning }}@if ($goalUrl) <a class="ns-link" href="{{ $goalUrl }}">غيّر هدفك</a>@endif</p>
                    @endif
                    @if ($energy['floored'])
                        <p class="ns-result__note" role="note">ما نزّلنا تحت الحد الآمن (<span class="ns-num">{{ number_format($kcal->value) }}</span> سعرة)، فالتنزيل رح يكون أبطأ.</p>
                    @elseif ($energy['held'])
                        <p class="ns-result__note" role="note">احتياجك قريب من الحد الآمن، فما نقّصنا منه. لتنزّل وزنك: زيد حركتك، أو استشير أخصائي تغذية.</p>
                    @endif
                    @if ($energy['unusual'])
                        <p class="ns-result__note" role="note">الرقم مو معتاد لنشاطك. راجع أجوبتك عن يومك ورياضتك. <a class="ns-link" href="{{ route('site.onboarding.show', \App\Enums\OnboardingStep::Activity) }}">رجوع لنشاطك</a></p>
                    @endif

                    <details class="ns-more">
                        <summary>تفاصيل أكتر <span>كيف حسبناها، مؤشر كتلة الجسم، وحدود باقي المغذيات</span></summary>
                        <div class="ns-more__body">
                            <div class="ns-needs__how">
                                <h2 class="t-label">كيف حسبناها؟</h2>
                                @include('site.components.energy-steps', ['energy' => $energy])
                            </div>

                            @if ($bmi)
                                @include('site.components.bmi-card', ['bmi' => $bmi, 'goalUrl' => $goalUrl, 'showWarning' => false])
                            @endif

                            @include('site.components.template-card', ['sheet' => $sheet])

                            <dl class="ns-needs__grid">
                                @foreach (['fiber_g', 'sodium_mg', 'sugars_g', 'fat_sat_g'] as $key)
                                    @php $c = $sheet->get($key); @endphp
                                    <div>
                                        <dt>{{ $c->label }} <small>{{ config("nutrition_criteria.criteria.{$key}.info_only") ? 'للمعلومة' : ['min' => 'على الأقل', 'max' => 'لحد', 'target' => ''][$c->bound] }}</small></dt>
                                        <dd><span class="ns-num">{{ number_format($c->value) }}</span> {{ $c->unit }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                        </div>
                    </details>
                </div>

                <div class="ns-form__row ns-needs__actions">
                    <a class="ns-btn ns-btn--secondary" href="{{ route('site.criteria') }}">كل معاييري</a>
                    <a class="ns-btn ns-btn--primary" href="{{ route('site.meals', ['suits' => 1]) }}">شوف الوجبات اللي بتناسبك</a>
                </div>

                @include('site.components.nutritionist-cta')
            @else
                <h1 class="t-title ns-auth__heading">شكراً، انحفظ ملفك</h1>
                <p class="t-body ns-muted">حساب الاحتياج اليومي متاح من عمر <span class="ns-num">{{ config('nutrition_criteria.min_age') }}</span> سنة، لأن المعادلات معمولة للكبار. فيك تتصفّح الوجبات وقيمها، ومنتمنى تستشير أخصائي تغذية بشو بيناسب عمرك.</p>
                @include('site.components.nutritionist-cta')
                <a class="ns-btn ns-btn--primary" href="{{ route('home') }}">شوف الوجبات</a>
            @endif
        </div>
    </section>
@endsection
