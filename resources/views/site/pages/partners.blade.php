@extends('site.layouts.app')

@section('title', 'للمطاعم')

{{-- "For restaurants", laid out like the homepage (the owner asked for BeeOrder's way of showing what a
     partner gets): a photo with pieces of the product over it, what you get as cards with a small preview,
     four stops to join, then needs, questions and one last call. Only what the platform does today. --}}
@section('content')
    @php
        $photo = fn (string $name) => asset('images/site/photos/dish-'.$name.'.webp');
        $needs = [
            ['bowl', 'الوصفة', 'بمكوّناتها وكمياتها، كما تُحضَّر في مطبخك.'],
            ['scale', 'وزن الطبخة', 'بعد الطبخ، وعدد الحصص التي تخرج منها.'],
            ['camera', 'الصور', 'صور الوجبات وشعار المطعم، اختيارية.'],
            ['clock', 'معلومات المطعم', 'العنوان وساعات الدوام والتوصيل وأرقام التواصل.'],
        ];
        $faq = [
            ['q' => 'هل تظهر وصفتي للناس؟', 'a' => 'الكميات لا تظهر على الموقع أبداً: يراها فقط من يعتمد وصفاتك (مراجع الوصفات، أو أخصائي التغذية المربوط بمطعمك) وإدارة المنصة. نعرض أسماء المكوّنات ومسبّبات الحساسية فقط، لأن من عنده حساسية يحتاجها.'],
            ['q' => 'متى تظهر وجباتي؟', 'a' => 'كل وجبة تظهر بمجرد أن يعتمد قيمها مراجع الوصفات أو أخصائي التغذية المربوط بمطعمك، دون انتظار بقية المنيو. وما لم يُعتمد بعد يظهر في صفحتك باسمه تحت "قيمها قيد المراجعة".'],
            ['q' => 'هل أستطيع تعديل وصفة بعد اعتمادها؟', 'a' => 'نعم، من لوحتك. لكن الوجبة تختفي من الموقع حتى يُعاد اعتماد قيمها، كي لا تظهر أرقام لا تطابق الطبق.'],
            ['q' => 'ماذا لو استعملت مكوّناً لا تتوفر بياناته؟', 'a' => 'نأخذ أقرب غذاء موثّق له ونعلّم الوجبة "تقديري" بوضوح. وإن قدّمت تحليلاً مخبرياً للطبق نفسه صارت "موثّق".'],
            ['q' => 'عندي أكثر من مطعم أو فرع؟', 'a' => 'يمكن لحساب واحد إدارة أكثر من مطعم، لكل واحد صفحته ومنيوه.'],
        ];
        $joinNote = 'أنشئ حسابك، وبعدها <a class="%s" href="'.e(route('site.contact')).'">تواصل معنا</a> لنفعّله كمطعم أو براند.';
    @endphp

    <section class="ns-partners-hero" aria-labelledby="partners-title">
        <div class="ns-wrap ns-partners-hero__in">
            <div class="ns-partners-hero__copy">
                <p class="ns-eyebrow">للمطاعم والبراندات</p>
                <h1 class="t-display" id="partners-title">قيم غذائية موثّقة لوجباتك، معتمدة بعد المراجعة</h1>
                <p class="t-lead ns-muted">أرسل وصفاتك، ونحسب قيمة كل حصة من مصادر موثّقة، فتظهر وجباتك لمن يبحث عن طعام يناسبه.</p>
                <ul class="ns-partners-hero__checks">
                    <li>@include('site.partials.icon', ['name' => 'check', 'size' => 'sm'])صفحة لمطعمك</li>
                    <li>@include('site.partials.icon', ['name' => 'check', 'size' => 'sm'])وصفتك سرّية</li>
                    <li>@include('site.partials.icon', ['name' => 'check', 'size' => 'sm'])رمز QR لطاولاتك</li>
                </ul>
                <div class="ns-partners-hero__actions">
                    <a class="ns-btn ns-btn--primary" href="{{ $joinUrl }}">أنشئ حسابك@include('site.partials.icon', ['name' => 'arrow', 'size' => 'sm'])</a>
                    @if ($example)
                        <a class="ns-see-link" href="{{ $example->url() }}">شوف صفحة مطعم حقيقية@include('site.partials.icon', ['name' => 'arrow', 'size' => 'sm'])</a>
                    @endif
                </div>
                <p class="ns-join-note">{!! sprintf($joinNote, 'ns-link') !!}</p>
            </div>

            <div class="ns-scene ns-scene--partners">
                {{-- The first thing on the page: loaded at once, a phone takes the small file. --}}
                <figure class="ns-scene__photo ns-partners-hero__photo">
                    <img src="{{ asset('images/site/photos/partners-chef-640.webp') }}"
                         srcset="{{ asset('images/site/photos/partners-chef-640.webp') }} 640w, {{ asset('images/site/photos/partners-chef-1200.webp') }} 1200w"
                         sizes="(max-width: 1080px) min(640px, 92vw), 520px"
                         alt="طاهٍ يرشّ الملح على صحن قبل تقديمه" width="1200" height="1500" fetchpriority="high" decoding="async">
                </figure>
                <div class="ns-float ns-float--a" aria-hidden="true">
                    <span class="ns-float__badge ns-float__badge--good">@include('site.partials.icon', ['name' => 'check', 'size' => 'sm'])</span>
                    <span><b>قيم معتمدة</b><small>بعد المراجعة</small></span>
                </div>
                <div class="ns-float ns-float--b" aria-hidden="true">
                    <span class="ns-float__qr">@include('site.partials.icon', ['name' => 'qr'])</span>
                    <span><b>امسح وشوف المنيو</b><small>بقيم كل صحن</small></span>
                </div>
                <div class="ns-float ns-float--c ns-float--chip" aria-hidden="true"><span class="ns-mini__dot"></span>مفتوح الآن</div>
            </div>
        </div>
    </section>

    @if ($stats)
        <section class="ns-partners__stats" aria-label="المنصة بالأرقام">
            <div class="ns-wrap">
                <p><span class="ns-num">{{ $stats['restaurants'] }}</span> مطعماً</p>
                <p><span class="ns-num">{{ $stats['meals'] }}</span> وجبة بقيم معتمدة</p>
            </div>
        </section>
    @endif

    {{-- What you get: each card shows a small piece of what the customer sees (decorative, example figures). --}}
    <section class="ns-section" aria-labelledby="benefits-title">
        <div class="ns-wrap">
            <div class="ns-section__head ns-section__head--center">
                <div>
                    <p class="ns-eyebrow">ماذا تكسب</p>
                    <h2 class="t-title" id="benefits-title">شو بتاخد معنا؟</h2>
                    <p class="t-lead ns-muted">مطعمك، بأرقام يثق بها زبائنك.</p>
                </div>
            </div>
            <ul class="ns-partners__benefits" aria-labelledby="benefits-title" data-swipe-row>
                <li class="ns-svc ns-svc--static">
                    <div class="ns-svc__peek" aria-hidden="true">
                        <span class="ns-mini ns-mini--place">
                            <img src="{{ asset('images/site/restaurant-cover.svg') }}" alt="" width="52" height="52" loading="lazy">
                            <span class="ns-mini__body">
                                <b>مطعمك</b>
                                <span class="ns-mini__row"><span class="ns-mini__dot"></span>مفتوح الآن · دمشق</span>
                            </span>
                        </span>
                        <span class="ns-mini ns-mini--chip">المنيو · الدوام · التوصيل</span>
                    </div>
                    <div class="ns-svc__body">
                        <h3 class="ns-svc__title">صفحة لمطعمك</h3>
                        <p class="ns-svc__text">شعارك وعنوانك ودوامك والتوصيل وطرق التواصل، ووجباتك كلها بمكان واحد.</p>
                    </div>
                </li>
                <li class="ns-svc ns-svc--terracotta ns-svc--static">
                    <div class="ns-svc__peek" aria-hidden="true">
                        <span class="ns-mini ns-mini--dish">
                            <img src="{{ $photo('chicken') }}" alt="" width="60" height="60" loading="lazy" decoding="async">
                            <span class="ns-mini__body">
                                <b>دجاج مشوي</b>
                                <span class="ns-mini__bar"><i class="p" style="--w: 38%"></i><i class="c" style="--w: 34%"></i><i class="f" style="--w: 28%"></i></span>
                                <span class="ns-mini__row"><span class="ns-mini__kcal ns-num">480</span> سعرة</span>
                            </span>
                        </span>
                        <span class="ns-mini ns-mini--chip ns-mini--fit">@include('site.partials.icon', ['name' => 'check', 'size' => 'sm'])قيم معتمدة</span>
                    </div>
                    <div class="ns-svc__body">
                        <h3 class="ns-svc__title">أرقام لكل صحن</h3>
                        <p class="ns-svc__text">نحسب قيم كل حصة من مكوّنات موثّقة المصدر، وتظهر معتمدة بعد المراجعة.</p>
                    </div>
                </li>
                <li class="ns-svc ns-svc--wheat ns-svc--static">
                    <div class="ns-svc__peek" aria-hidden="true">
                        <span class="ns-mini ns-mini--chip ns-mini--fit">@include('site.partials.icon', ['name' => 'check', 'size' => 'sm'])مناسبة جداً</span>
                        <span class="ns-mini ns-mini--chip">@include('site.partials.icon', ['name' => 'target', 'size' => 'sm'])وجبات تناسبك</span>
                    </div>
                    <div class="ns-svc__body">
                        <h3 class="ns-svc__title">زبائن بيدوّروا عليك</h3>
                        <p class="ns-svc__text">من يتابع وزنه أو تمرينه يرى وجباتك التي تناسبه، فيطلب وهو مطمئن.</p>
                    </div>
                </li>
                <li class="ns-svc ns-svc--static">
                    <div class="ns-svc__peek" aria-hidden="true">
                        <span class="ns-mini ns-mini--place">
                            <span class="ns-float__qr">@include('site.partials.icon', ['name' => 'qr'])</span>
                            <span class="ns-mini__body">
                                <b>امسح الرمز</b>
                                <span class="ns-mini__row">واكتشف وجباتنا</span>
                            </span>
                        </span>
                        <span class="ns-mini ns-mini--chip">بطاقة جاهزة للطباعة</span>
                    </div>
                    <div class="ns-svc__body">
                        <h3 class="ns-svc__title">رمز QR لطاولاتك</h3>
                        <p class="ns-svc__text">يمسحه الزبون فتفتح صفحتك بقيم كل وجبة، مع بطاقة جاهزة للطباعة.</p>
                    </div>
                </li>
            </ul>
        </div>
    </section>

    @include('site.sections.home.road', [
        'id' => 'partner-steps-title',
        'eyebrow' => 'أربع خطوات',
        'title' => 'كيف بتنضم؟',
        'lead' => 'أنت تعرف وصفتك، ونحن نحسب.',
        'stops' => [
            ['icon' => 'user', 'title' => 'أنشئ حسابك', 'text' => 'ثم تواصل معنا، فنفعّله كمطعم أو براند.'],
            ['icon' => 'bowl', 'title' => 'أضف وصفاتك', 'text' => 'المكوّنات وكمياتها، ووزن الطبخة وعدد الحصص.'],
            ['icon' => 'check', 'title' => 'نراجعها ونعتمدها', 'text' => 'قد تصلك ملاحظة لتعدّل، ثم تُعتمد القيم.'],
            ['icon' => 'chart', 'title' => 'تظهر وجباتك', 'text' => 'بصفحتك وبالموقع، مع مناسبتها لكل زبون.'],
        ],
    ])

    @include('site.sections.home.trust', [
        'eyebrow' => 'مستويات التحقق',
        'title' => 'كل وجبة تظهر بمستوى التحقق منها',
        'lead' => 'نقول للزبون بوضوح من أين جاء كل رقم.',
        'note' => 'إن قدّمت تحليلاً مخبرياً لطبقك، تظهر قيمه "موثّق"، أعلى مستوى ثقة.',
    ])

    <section class="ns-section" aria-labelledby="needs-title">
        <div class="ns-wrap ns-partners__split">
            <div>
                <p class="ns-eyebrow">ما نحتاجه منك</p>
                <h2 class="t-title" id="needs-title">شو بدنا منك؟</h2>
                <p class="t-lead ns-muted">قليل، وتعرفه أصلاً.</p>
                <ul class="ns-points">
                    @foreach ($needs as [$needIcon, $needTitle, $needText])
                        <li>
                            <span class="ns-points__icon">@include('site.partials.icon', ['name' => $needIcon])</span>
                            <span><b>{{ $needTitle }}</b>{{ $needText }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
            <aside class="ns-partners__privacy ns-partners__privacy--pine" aria-labelledby="privacy-title">
                <span class="ns-partners__privacy-icon">@include('site.partials.icon', ['name' => 'heart'])</span>
                <h3 class="ns-partners__privacy-title" id="privacy-title">وصفتك تبقى لك</h3>
                <p>الكميات لا تظهر على الموقع أبداً. يراها فقط من يعتمد وصفاتك (مراجع الوصفات، أو أخصائي التغذية المربوط بمطعمك) وإدارة المنصة.</p>
                <p>نعرض أسماء المكوّنات ومسبّبات الحساسية فقط، لأن من عنده حساسية يحتاجها.</p>
            </aside>
        </div>
    </section>

    <section class="ns-section ns-section--sand" aria-labelledby="faq-title">
        <div class="ns-wrap ns-partners__faq">
            <p class="ns-eyebrow">أسئلة شائعة</p>
            <h2 class="t-title" id="faq-title">عندك سؤال؟</h2>
            @foreach ($faq as $item)
                <details class="ns-faq">
                    <summary>{{ $item['q'] }}</summary>
                    <p>{{ $item['a'] }}</p>
                </details>
            @endforeach
        </div>
    </section>

    <section class="ns-final" aria-labelledby="partners-final-title">
        <div class="ns-wrap">
            <div class="ns-final__card">
                <svg class="ns-final__road" viewBox="0 0 1000 120" preserveAspectRatio="none" aria-hidden="true" focusable="false"><path d="M0 90 C 200 20, 350 120, 550 60 S 850 10, 1000 50"/></svg>
                <div>
                    <h2 class="ns-final__title" id="partners-final-title">جاهز تعرض وجباتك بأرقامها؟</h2>
                    <p class="ns-final__text">{!! sprintf($joinNote, 'ns-final__link') !!}</p>
                </div>
                <div class="ns-final__actions">
                    <a class="ns-btn ns-btn--on-pine" href="{{ $joinUrl }}">أنشئ حسابك@include('site.partials.icon', ['name' => 'arrow', 'size' => 'sm'])</a>
                    @if ($example)
                        <a class="ns-final__link" href="{{ $example->url() }}">شوف صفحة مطعم حقيقية</a>
                    @endif
                </div>
            </div>
        </div>
    </section>
@endsection
