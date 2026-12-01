@extends('site.layouts.app')

@section('title', 'احتياجك اليومي')

@section('content')
    <section class="ns-onboarding">
        <div class="ns-onboarding__box ns-onboarding__box--wide">
            @if ($sheet)
                @php
                    // One number and one comparison up front, the three nutrients as cards with their
                    // icon and colour, and the rest one tap away (the owner's decisions 1a 2a 3a).
                    $kcal = $sheet->get('energy_kcal');
                    $meal = (int) round($sheet->perMeal($kcal));
                    $energy = $sheet->energy;
                    $for = match ($profile->goal) {
                        \App\Enums\Goal::Lose => 'لتنزّل وزنك',
                        \App\Enums\Goal::Gain => 'لتزيد وزنك',
                        default => 'لتحافظ على وزنك',
                    };
                    $limits = [
                        'fiber_g' => 'leaf', 'sodium_mg' => 'salt', 'sugars_g' => 'candy', 'fat_sat_g' => 'droplet-half',
                    ];
                    $notes = array_values(array_filter([
                        $bmi?->warning ? ['text' => $bmi->warning, 'link' => $goalUrl ? [$goalUrl, 'غيّر هدفك'] : null] : null,
                        $energy['floored'] ? ['text' => 'ما نزّلنا تحت الحد الآمن ('.number_format($kcal->value).' سعرة)، فالتنزيل رح يكون أبطأ.', 'link' => null] : null,
                        ! $energy['floored'] && $energy['held'] ? ['text' => 'احتياجك قريب من الحد الآمن، فما نقّصنا منه. لتنزّل وزنك: زيد حركتك، أو استشير أخصائي تغذية.', 'link' => null] : null,
                        $energy['unusual'] ? ['text' => 'الرقم مو معتاد لنشاطك. راجع أجوبتك عن يومك ورياضتك.', 'link' => [route('site.onboarding.show', \App\Enums\OnboardingStep::Activity), 'رجوع لنشاطك']] : null,
                    ]));
                @endphp
                <p class="ns-eyebrow">خلص ملفك</p>
                <h1 class="t-title ns-auth__heading">احتياجك اليومي</h1>

                <div class="ns-needs ns-result">
                    @include('site.components.daily-needs', ['sheet' => $sheet, 'for' => $for])

                    <p class="ns-result__meal">
                        <span class="ns-result__meal-icon" aria-hidden="true">@include('site.partials.activity-icon', ['name' => 'tools-kitchen-2'])</span>
                        @if ($sheet->meal)
                            <span>غداؤك بخطة أخصائيّك حوالي <b class="ns-num">{{ number_format($meal) }}</b> سعرة. <a class="ns-link" href="{{ route('site.criteria') }}#plan">شوف خطتك</a></span>
                        @else
                            <span>الوجبة الرئيسية حوالي <b class="ns-num">{{ number_format($meal) }}</b> سعرة، وعلى هالرقم منقيّم كل وجبة إلك.</span>
                        @endif
                    </p>

                    @foreach ($notes as $note)
                        <p class="ns-result__note" role="note">
                            <span class="ns-result__note-icon" aria-hidden="true">@include('site.partials.activity-icon', ['name' => 'alert-circle'])</span>
                            <span>{{ $note['text'] }}@if ($note['link']) <a class="ns-link" href="{{ $note['link'][0] }}">{{ $note['link'][1] }}</a>@endif</span>
                        </p>
                    @endforeach

                    {{-- The details: flat sections with headings, no card inside the card (decision 3a). --}}
                    <details class="ns-more">
                        <summary>تفاصيل أكتر <span>كيف حسبناها، مؤشر كتلة الجسم، وحدود باقي المغذيات</span></summary>
                        <div class="ns-more__body">
                            <section class="ns-more__part">
                                <h2 class="ns-more__title">كيف حسبناها؟</h2>
                                @include('site.components.energy-steps', ['energy' => $energy])
                            </section>

                            @if ($bmi)
                                <section class="ns-more__part">
                                    @include('site.components.bmi-card', ['bmi' => $bmi, 'goalUrl' => $goalUrl, 'showWarning' => false])
                                </section>
                            @endif

                            <section class="ns-more__part">
                                @include('site.components.template-card', ['sheet' => $sheet])
                            </section>

                            <section class="ns-more__part">
                                <h2 class="ns-more__title">حدود باقي المغذيات</h2>
                                <dl class="ns-limits">
                                    @foreach ($limits as $key => $icon)
                                        @php $c = $sheet->get($key); @endphp
                                        <div>
                                            <span class="ns-limits__icon" aria-hidden="true">@include('site.partials.activity-icon', ['name' => $icon])</span>
                                            <dt>{{ $c->label }} <small>{{ config("nutrition_criteria.criteria.{$key}.info_only") ? 'للمعلومة' : ['min' => 'على الأقل', 'max' => 'لحد', 'target' => ''][$c->bound] }}</small></dt>
                                            <dd><span class="ns-num">{{ number_format($c->value) }}</span> {{ $c->unit }}</dd>
                                        </div>
                                    @endforeach
                                </dl>
                            </section>
                        </div>
                    </details>
                </div>

                <div class="ns-form__row ns-needs__actions">
                    <a class="ns-btn ns-btn--secondary" href="{{ route('site.criteria') }}">كل تفاصيل احتياجي</a>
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
