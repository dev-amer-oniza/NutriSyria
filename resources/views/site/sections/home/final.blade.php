{{-- The last call: a pine card with the dashed road through it, apart from the pine footer. --}}
<section class="ns-final" aria-labelledby="final-title">
    <div class="ns-wrap">
        <div class="ns-final__card">
            <svg class="ns-final__road" viewBox="0 0 1000 120" preserveAspectRatio="none" aria-hidden="true" focusable="false"><path d="M0 90 C 200 20, 350 120, 550 60 S 850 10, 1000 50"/></svg>
            <div>
                <h2 class="ns-final__title" id="final-title">جاهز تعرف شو بتاكل؟</h2>
                @guest
                    <p class="ns-final__text">أنشئ حسابك مجاناً، واعرف شو بيناسبك من أول وجبة.</p>
                @else
                    <p class="ns-final__text">دوّر على وجبتك، وشوف قديش بتناسبك.</p>
                @endguest
            </div>
            <div class="ns-final__actions">
                @guest
                    <a class="ns-btn ns-btn--on-pine" href="{{ route('site.register') }}">أنشئ حسابك@include('site.partials.icon', ['name' => 'arrow', 'size' => 'sm'])</a>
                    <a class="ns-final__link" href="{{ route('site.meals') }}">تصفّح الوجبات أول</a>
                @else
                    <a class="ns-btn ns-btn--on-pine" href="{{ route('site.meals') }}">تصفّح الوجبات@include('site.partials.icon', ['name' => 'arrow', 'size' => 'sm'])</a>
                @endguest
            </div>
        </div>
    </div>
</section>
