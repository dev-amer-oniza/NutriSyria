@extends('site.layouts.app')

@section('title', 'احتياجك اليومي')

@section('content')
    @php
        // Four parts (the owner's layout): you and your goal, your daily needs, your limits, how we got them.
        // The plain number first; the reasoning one tap away for whoever wants it.
        $days = fn (int $n) => match (true) {
            $n === 1 => 'يوم بالأسبوع',
            $n === 2 => 'يومين بالأسبوع',
            default => $n.' أيام بالأسبوع',
        };
        $editUrl = $managed ? null : route('site.onboarding.show', \App\Enums\OnboardingStep::Body);
        $allergies = collect($profile->allergies ?? [])->map(fn ($a) => \App\Enums\Allergen::from($a)->label());
        $aside = $plan ? 'plan' : ($consultation ? null : 'advice');
    @endphp
    <section class="ns-section">
        <div class="ns-wrap ns-cp">
            <div class="ns-section__head">
                <div>
                    <p class="ns-eyebrow">حسابي</p>
                    <h1 class="t-title">احتياجك اليومي</h1>
                    <p class="t-lead ns-muted">هالأرقام منستعملها لنعرف قديش كل وجبة بتناسب جسمك وهدفك.</p>
                </div>
            </div>

            @if ($managed)
                <p class="ns-alert ns-alert--ok ns-managed">{{ \App\Http\Middleware\EnsureProfileUnlocked::MESSAGE }}</p>
            @endif

            <div @class(['ns-cp__top', 'ns-cp__top--solo' => ! $aside])>
                {{-- 1. You and your goal --}}
                <section class="ns-card ns-me" aria-labelledby="me-title">
                    <div class="ns-me__head">
                        <h2 class="ns-cp__title" id="me-title">جسمك وهدفك</h2>
                        @if ($editUrl)
                            <a class="ns-btn ns-btn--secondary ns-btn--sm ns-me__edit" href="{{ $editUrl }}">
                                @include('site.partials.activity-icon', ['name' => 'pencil'])
                                عدّل بياناتي
                            </a>
                        @endif
                    </div>

                    <dl class="ns-me__facts">
                        <div>
                            <dt><span class="ns-me__icon" aria-hidden="true">@include('site.partials.activity-icon', ['name' => 'user'])</span>أنت</dt>
                            <dd>{{ $profile->sex?->label() }}، <span class="ns-num">{{ $profile->age() }}</span> سنة</dd>
                        </div>
                        <div>
                            <dt><span class="ns-me__icon" aria-hidden="true">@include('site.partials.activity-icon', ['name' => 'ruler-2'])</span>الطول</dt>
                            <dd><span class="ns-num">{{ (float) $profile->height_cm }}</span> سم</dd>
                        </div>
                        <div>
                            <dt><span class="ns-me__icon" aria-hidden="true">@include('site.partials.activity-icon', ['name' => 'scale'])</span>الوزن</dt>
                            <dd><span class="ns-num">{{ (float) $profile->weight_kg }}</span> كغ</dd>
                        </div>
                        @if ($profile->goal)
                            <div>
                                <dt><span class="ns-me__icon" aria-hidden="true">@include('site.partials.activity-icon', ['name' => $profile->goal->icon()])</span>هدفك</dt>
                                <dd>{{ $profile->goal->label() }}</dd>
                            </div>
                        @endif
                    </dl>

                    @if ($bmi)
                        <div class="ns-me__part">
                            @include('site.components.bmi-card', ['bmi' => $bmi, 'goalUrl' => $managed ? null : route('site.onboarding.show', \App\Enums\OnboardingStep::Activity)])
                        </div>
                    @endif

                    <div class="ns-me__part">
                        <h3 class="ns-me__subtitle">نشاطك</h3>
                        <ul class="ns-me__acts">
                            @if ($profile->daily_life)
                                <li>
                                    <span class="ns-me__icon" aria-hidden="true">@include('site.partials.activity-icon', ['name' => $profile->daily_life->icon()])</span>
                                    <span><b>{{ $profile->daily_life->label() }}</b>
                                        @if ($profile->daily_life->hasWorkDays() && $profile->work_days)<small>{{ $days((int) $profile->work_days) }}</small>@endif
                                    </span>
                                </li>
                            @endif
                            @forelse ($profile->exercises ?? [] as $exercise)
                                @php $sport = config("nutrition_criteria.exercises.{$exercise['type']}"); @endphp
                                <li>
                                    <span class="ns-me__icon" aria-hidden="true">@include('site.partials.activity-icon', ['name' => $sport['icon'] ?? 'walk'])</span>
                                    <span><b>{{ $sport['label'] ?? $exercise['type'] }}</b>
                                        <small>{{ $days((int) $exercise['times']) }} · <span class="ns-num">{{ $exercise['minutes'] }}</span> دقيقة كل مرة</small>
                                    </span>
                                </li>
                            @empty
                                <li>
                                    <span class="ns-me__icon" aria-hidden="true">@include('site.partials.activity-icon', ['name' => 'sofa'])</span>
                                    <span><b>بلا رياضة</b></span>
                                </li>
                            @endforelse
                        </ul>
                    </div>

                    <div class="ns-me__part">
                        <h3 class="ns-me__subtitle">الحساسية</h3>
                        @if ($allergies->isEmpty())
                            <p class="ns-muted">ما حدّدت حساسية.
                                @unless ($managed)<a class="ns-link" href="{{ route('site.onboarding.show', \App\Enums\OnboardingStep::Health) }}">ضيفها</a>@endunless
                            </p>
                        @else
                            <ul class="ns-me__tags">
                                @foreach ($allergies as $allergy)<li>{{ $allergy }}</li>@endforeach
                            </ul>
                            @unless ($managed)
                                <div class="ns-form__row ns-me__health-actions">
                                    <a class="ns-link" href="{{ route('site.onboarding.show', \App\Enums\OnboardingStep::Health) }}">عدّل الحساسية</a>
                                    <form method="post" action="{{ route('site.health.destroy') }}" x-data
                                          @submit="if (! confirm('رح تنحذف حساسياتك نهائياً. متأكد؟')) $event.preventDefault()">
                                        @csrf @method('delete')
                                        <button class="ns-btn ns-btn--ghost ns-btn--sm" type="submit">احذف بياناتي الصحية</button>
                                    </form>
                                </div>
                            @endunless
                        @endif
                    </div>
                </section>

                @if ($aside === 'plan')
                    <div class="ns-cp__aside">@include('site.components.plan-card', ['plan' => $plan, 'by' => $planBy])</div>
                @elseif ($aside === 'advice')
                    <div class="ns-cp__aside">@include('site.components.nutritionist-cta')</div>
                @endif
            </div>

            @unless ($sheet)
                <p class="ns-alert ns-alert--error">حساب الاحتياج اليومي متاح من عمر {{ config('nutrition_criteria.min_age') }} سنة.</p>
            @else
                @php
                    $kcal = $sheet->get('energy_kcal');
                    $for = match ($profile->goal) {
                        \App\Enums\Goal::Lose => 'لتنزّل وزنك',
                        \App\Enums\Goal::Gain => 'لتزيد وزنك',
                        default => 'لتحافظ على وزنك',
                    };
                    $template = $sheet->template;
                    $main = ['energy_kcal', 'protein_g', 'carbohydrate_g', 'fat_g'];
                    $icons = [
                        'protein_min_g' => 'meat', 'fat_sat_g' => 'droplet-half', 'sugars_g' => 'candy', 'fiber_g' => 'leaf',
                        'sodium_mg' => 'salt', 'meal_carbohydrate_g' => 'wheat', 'meal_fat_g' => 'droplet',
                    ];
                    $limits = collect($sheet->criteria)->except($main);
                @endphp

                {{-- 2. Your daily needs --}}
                <section class="ns-needs ns-result ns-cp__part" aria-labelledby="needs-title">
                    <h2 class="ns-cp__title" id="needs-title">احتياجك اليومي</h2>
                    <p class="ns-cp__lead">هدفك من الأكل كل يوم.</p>
                    @include('site.components.daily-needs', ['sheet' => $sheet, 'for' => $for, 'why' => true])

                    <p class="ns-cp__template">
                        توزيعك الغذائي: <b>{{ $template['label'] }}</b>
                        @if ($template['source'] === \App\Enums\CriterionSource::Nutritionist)<span class="ns-source ns-source--nutritionist">اختاره أخصائيّك</span>@endif
                        · {{ $template['description'] }}
                    </p>
                    @if (! empty($template['note']))
                        <p class="ns-field__hint">ملاحظة أخصائيّك: {{ $template['note'] }}</p>
                    @endif

                    <p class="ns-result__meal">
                        <span class="ns-result__meal-icon" aria-hidden="true">@include('site.partials.activity-icon', ['name' => 'tools-kitchen-2'])</span>
                        @if ($sheet->meal)
                            <span>غداؤك بخطة أخصائيّك حوالي <b class="ns-num">{{ number_format(round($sheet->perMeal($kcal))) }}</b> سعرة، وعليه منقيّم وجبات المطاعم.</span>
                        @else
                            <span>الوجبة الرئيسية حوالي <b class="ns-num">{{ number_format(round($sheet->perMeal($kcal))) }}</b> سعرة، وعلى هالرقم منقيّم كل وجبة إلك.</span>
                        @endif
                    </p>
                </section>

                {{-- 3. Your limits: each says which way it points and how we got it --}}
                <section class="ns-needs ns-cp__part" aria-labelledby="limits-title">
                    <h2 class="ns-cp__title" id="limits-title">حدودك اليومية</h2>
                    <p class="ns-cp__lead">أرقام بتساعدنا نقيّم وجباتك: بعضها حاول ما تنزل عنه، وبعضها حاول ما تتجاوزه.</p>

                    <ul class="ns-lims">
                        @foreach ($limits as $key => $c)
                            @php
                                $info = config("nutrition_criteria.criteria.{$key}.info_only");
                                $tag = $info ? ['info', 'للمعلومة'] : ($c->bound === 'min' ? ['min', 'حد أدنى'] : ['max', 'حد أعلى']);
                                $hint = $info ? 'ما منقيّم الوجبات عليه' : ($c->bound === 'min' ? 'حاول ما تنزل عنه' : 'حاول ما تتجاوزه');
                            @endphp
                            <li class="ns-lim">
                                <span class="ns-lim__icon" aria-hidden="true">@include('site.partials.activity-icon', ['name' => $icons[$key] ?? 'leaf'])</span>
                                <div class="ns-lim__main">
                                    <h3 class="ns-lim__name">{{ $c->label }}
                                        <span class="ns-lim__tag ns-lim__tag--{{ $tag[0] }}">{{ $tag[1] }}{{ $c->scope === 'meal' ? ' للوجبة' : '' }}</span>
                                        @if ($c->source === \App\Enums\CriterionSource::Nutritionist)<span class="ns-source ns-source--nutritionist">{{ $c->source->label() }}</span>@endif
                                    </h3>
                                    <p class="ns-lim__hint">{{ $hint }}</p>
                                    <details class="ns-how">
                                        <summary>كيف حسبناه؟</summary>
                                        <p>{{ $c->source === \App\Enums\CriterionSource::Default ? $c->basis : ($c->defaultValue ? 'المحسوب تلقائياً: '.number_format($c->defaultValue).' '.$c->unit : $c->source->label()) }}</p>
                                        @if ($c->scope === 'day')
                                            <p>{{ $sheet->meal ? $sheet->meal['name'] : 'بالوجبة الرئيسية' }}: حوالي <span class="ns-num">{{ number_format(round($sheet->perMeal($c))) }}</span> {{ $c->unit }}.</p>
                                        @endif
                                        @if ($c->note)<p>{{ $c->note }}</p>@endif
                                    </details>
                                </div>
                                <p class="ns-lim__value"><span class="ns-num">{{ number_format($c->value) }}</span> {{ $c->unit }}</p>
                            </li>
                        @endforeach
                    </ul>

                    <p class="ns-cp__note" role="note">
                        <span class="ns-result__meal-icon" aria-hidden="true">@include('site.partials.activity-icon', ['name' => 'alert-circle'])</span>
                        <span>هالأرقام لكل اليوم. مو شرط كل وجبة يكون فيها نفس النسب، المهم مجموع يومك.</span>
                    </p>
                </section>

                {{-- 4. How we got them, for whoever wants the working (not over a nutritionist's plan: results only, 3a) --}}
                @unless ($plan)
                <section class="ns-needs ns-cp__part">
                    <details class="ns-more">
                        <summary>كيف حسبنا هالأرقام؟ <span>المعادلة، نشاطك، هدفك، وتوزيع المغذيات</span></summary>
                        <div class="ns-more__body">
                            <section class="ns-more__part">
                                <h3 class="ns-more__title">السعرات</h3>
                                @include('site.components.energy-steps', ['energy' => $sheet->energy])
                            </section>
                            <section class="ns-more__part">
                                @include('site.components.template-card', ['sheet' => $sheet])
                            </section>
                            <section class="ns-more__part">
                                <p class="ns-muted">المصادر وطريقتنا بالتفصيل: <a class="ns-link" href="{{ route('site.sources') }}">المصادر</a> و<a class="ns-link" href="{{ route('site.method') }}">كيف نتحقق</a>.</p>
                            </section>
                        </div>
                    </details>
                </section>
                @endunless
            @endunless
        </div>
    </section>
@endsection
