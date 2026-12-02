{{--
    "استكشف الوجبات": a banner, then the newest approved meals as meal cards (owner's decision
    1a: real meals, not general categories). Param $dishes: meal cards (MealFacts::card).
--}}
<section class="ns-explore" aria-labelledby="dishes-title">
    <div class="ns-wrap ns-explore__in">
        <div class="ns-banner" style="--banner-photo: url('{{ asset('images/site/banner-plate.webp') }}')">
            <h2 class="ns-banner__title">تغذية أفضل<br>لحياة أكثر توازناً</h2>
            <p class="ns-banner__text">اختر هدفك الصحي، ونحسب لك مدى مناسبة كل وجبة له.</p>
            <a class="ns-btn ns-btn--primary" href="{{ route('site.goals') }}">اكتشف المزيد@include('site.partials.icon', ['name' => 'arrow', 'size' => 'sm'])</a>
        </div>

        <div class="ns-explore__meals">
            <div class="ns-explore__head">
                <h2 class="ns-explore__title" id="dishes-title">استكشف الوجبات</h2>
                <a class="ns-btn ns-btn--secondary ns-btn--sm ns-more-btn" href="{{ route('site.meals') }}">عرض كل الوجبات@include('site.partials.icon', ['name' => 'arrow', 'size' => 'sm'])</a>
            </div>

            @if ($dishes)
                <div class="ns-dishes ns-explore__cards">
                    @foreach (array_slice($dishes, 0, 4) as $dish)
                        @include('site.components.dish-card', ['dish' => $dish])
                    @endforeach
                </div>
            @else
                <div class="ns-empty">
                    <p class="t-body ns-muted">قريباً تظهر هنا وجبات المطاعم بعد أن يراجع مراجع الوصفات قيمها ويعتمدها.</p>
                </div>
            @endif
        </div>
    </div>
</section>
