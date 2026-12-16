{{-- "شو فيك تعمل عنا؟": each service shows a small piece of the product itself (decorative, with
     example figures), then its name, one line and where it goes. A row to swipe on a phone. --}}
@php
    $trials = config('site.calculator.free_trials');
    $services = [
        ['key' => 'meals', 'tone' => 'pine', 'title' => 'الوجبات', 'text' => 'سعرات أي وجبة وبروتينها قبل ما تطلبها.', 'tag' => 'مجاناً', 'go' => 'تصفّح الوجبات', 'url' => route('site.meals')],
        ['key' => 'kitchen', 'tone' => 'terracotta', 'title' => 'المطبخ السوري', 'text' => 'أكلاتنا البيتية، بقيم كل صحن.', 'tag' => 'مجاناً', 'go' => 'شوف الأكلات', 'url' => route('site.kitchen')],
        ['key' => 'places', 'tone' => 'wheat', 'title' => 'المطاعم والبراندات', 'text' => 'منيو كل مطعم، وقيم وجباته المعتمدة.', 'tag' => 'مجاناً', 'go' => 'تصفّح المطاعم', 'url' => route('site.brands')],
        ['key' => 'calculator', 'tone' => 'terracotta', 'title' => 'حاسبة الوجبات', 'text' => 'اكتب وصفتك، واعرف قيمها فوراً.', 'tag' => $trials.' تجارب مجانية', 'go' => 'جرّب الحاسبة', 'url' => route('site.calculator')],
        auth()->check()
            ? ['key' => 'daily', 'tone' => 'wheat', 'title' => 'احتياجك و«يومي»', 'text' => 'سجّل شو أكلت، وشوف شو باقيلك اليوم.', 'tag' => 'بحسابك', 'go' => 'افتح يومي', 'url' => route('site.daily')]
            : ['key' => 'daily', 'tone' => 'wheat', 'title' => 'احتياجك و«يومي»', 'text' => 'سجّل شو أكلت، وشوف شو باقيلك اليوم.', 'tag' => 'بحساب مجاني', 'go' => 'احسب احتياجك', 'url' => route('site.register')],
        ['key' => 'experts', 'tone' => 'pine', 'title' => 'أخصائيو التغذية', 'text' => 'أخصائي يتابعك ويعملك خطة.', 'tag' => 'أول استشارة مجانية', 'go' => 'اختار أخصائي', 'url' => route('site.nutritionists')],
    ];
    $photo = fn (string $name) => asset('images/site/photos/dish-'.$name.'.webp');
@endphp
<section class="ns-section ns-services" aria-labelledby="services-title">
    <div class="ns-wrap">
        <div class="ns-section__head ns-section__head--center">
            <div>
                <p class="ns-eyebrow">خدماتنا</p>
                <h2 class="t-title" id="services-title">شو فيك تعمل عنا؟</h2>
                <p class="t-lead ns-muted">دوّر، احسب، تابع يومك، واسأل أخصائي. من مكان واحد.</p>
            </div>
        </div>
        <div class="ns-services__grid">
            @foreach ($services as $service)
                <a class="ns-svc ns-svc--{{ $service['tone'] }}" href="{{ $service['url'] }}">
                    <div class="ns-svc__peek" aria-hidden="true">
                        <span class="ns-svc__tag">{{ $service['tag'] }}</span>
                        @switch($service['key'])
                            @case('meals')
                                <span class="ns-mini ns-mini--dish">
                                    <img src="{{ $photo('mujaddara') }}" alt="" width="60" height="60" loading="lazy" decoding="async">
                                    <span class="ns-mini__body">
                                        <b>مجدّرة</b>
                                        <span class="ns-mini__bar"><i class="p" style="--w: 14%"></i><i class="c" style="--w: 55%"></i><i class="f" style="--w: 31%"></i></span>
                                        <span class="ns-mini__row"><span class="ns-mini__kcal ns-num">520</span> سعرة</span>
                                    </span>
                                </span>
                                <span class="ns-mini ns-mini--chip ns-mini--fit">@include('site.partials.icon', ['name' => 'check', 'size' => 'sm'])مناسبة جداً</span>
                                @break
                            @case('kitchen')
                                <span class="ns-mini ns-mini--plates">
                                    @foreach (['mujaddara', 'salad', 'chicken'] as $dish)
                                        <img src="{{ $photo($dish) }}" alt="" width="64" height="64" loading="lazy" decoding="async">
                                    @endforeach
                                </span>
                                <span class="ns-mini ns-mini--chip">مجدّرة · سلطة فلاحية · دجاج بالفرن</span>
                                @break
                            @case('places')
                                <span class="ns-mini ns-mini--place">
                                    <img src="{{ asset('images/site/restaurant-cover.svg') }}" alt="" width="52" height="52" loading="lazy">
                                    <span class="ns-mini__body">
                                        <b>مطعم أكل صحي</b>
                                        <span class="ns-mini__row"><span class="ns-mini__dot"></span>مفتوح الآن · دمشق</span>
                                    </span>
                                </span>
                                @break
                            @case('calculator')
                                <span class="ns-mini ns-mini--recipe">
                                    <span><b>عدس</b><span class="ns-num">250</span> غ</span>
                                    <span><b>برغل</b><span class="ns-num">200</span> غ</span>
                                    <span><b>زيت زيتون</b><span class="ns-num">2</span> ملعقة</span>
                                </span>
                                <span class="ns-mini ns-mini--chip ns-mini--result">= <span class="ns-num">520</span> سعرة للصحن</span>
                                @break
                            @case('daily')
                                <span class="ns-mini ns-mini--ring">
                                    <span class="ns-mini__donut" style="--fill: 64%"><span><b class="ns-num">840</b>باقيلك</span></span>
                                    <span class="ns-mini__macros">
                                        <span><i class="p" style="--w: 70%"></i>بروتين</span>
                                        <span><i class="c" style="--w: 55%"></i>كارب</span>
                                        <span><i class="f" style="--w: 40%"></i>دهون</span>
                                    </span>
                                </span>
                                @break
                            @case('experts')
                                <span class="ns-mini ns-mini--place">
                                    <img src="{{ asset('images/site/nutritionist-cover.svg') }}" alt="" width="52" height="52" loading="lazy">
                                    <span class="ns-mini__body">
                                        <b>أخصائية تغذية</b>
                                        <span class="ns-mini__row"><span class="ns-mini__dot"></span>بتستقبل مراجعين</span>
                                    </span>
                                </span>
                                @break
                        @endswitch
                    </div>
                    <div class="ns-svc__body">
                        <h3 class="ns-svc__title">{{ $service['title'] }}</h3>
                        <span class="ns-svc__text">{{ $service['text'] }}</span>
                        <span class="ns-sr">{{ $service['tag'] }}</span>
                        <span class="ns-svc__go">{{ $service['go'] }}<span class="ns-svc__arrow">@include('site.partials.icon', ['name' => 'arrow', 'size' => 'sm'])</span></span>
                    </div>
                </a>
            @endforeach
        </div>
    </div>
</section>
