{{-- "عندك سؤال؟": short answers, in Syrian, every one true to how the platform works today. --}}
@php
    $calculator = config('site.calculator');
    $faq = [
        ['q' => 'من وين بتجيبوا الأرقام؟', 'a' => 'من قاعدة USDA الأمريكية (Foundation وSR Legacy)، ومن مصادر تانية منذكرها بالاسم. كل رقم محفوظ مع مصدره، وكل وجبة بيراجعها مراجع الوصفات قبل ما تظهر.'],
        ['q' => 'قديش القيم دقيقة؟', 'a' => 'منحسبها من مكوّنات الوصفة وأوزانها، يعني حساب علمي مو تحليل مخبري، إلا الوجبات المعلّمة «موثّق». ومع كل وجبة منكتب درجة التحقق منها.'],
        ['q' => 'المنصة مجانية؟', 'a' => 'تصفّح الوجبات والمطاعم وحساب احتياجك اليومي مجاني. الحاسبة فيها '.$calculator['free_trials'].' تجارب مجانية، وبعدها اشتراك بـ'.$calculator['price'].' بالشهر.'],
        ['q' => 'كيف بتعرفوا إذا الوجبة بتناسبني؟', 'a' => 'منقارن الوجبة بحصة وجبة من احتياجك اليومي، أو بغدا خطتك إذا عندك أخصائي، ومنعطيها درجة من أربعة، مع السبب وقديش تاكل منها.'],
        ['q' => 'المنصة للحوامل أو أصحاب الأمراض؟', 'a' => 'مو هلق. NutriSyria للكبار الأصحاء والرياضيين، ومنراعي الحساسية. إذا عندك حالة صحية، استشير طبيبك أو أخصائي.'],
        ['q' => 'كيف بضيف مطعمي؟', 'a' => 'أنشئ حسابك، وبعدها تواصل معنا لنفعّله كمطعم أو براند، وبتنفتحلك لوحة تضيف منها وصفاتك.'],
    ];
@endphp
<section class="ns-section ns-faqs" aria-labelledby="faq-title">
    <div class="ns-wrap ns-faqs__in">
        <div class="ns-faqs__head">
            <p class="ns-eyebrow">الأسئلة الشائعة</p>
            <h2 class="t-title" id="faq-title">عندك سؤال؟</h2>
            <p class="t-lead ns-muted">أجوبة قصيرة عن الأرقام والأسعار والمطاعم.</p>
            <a class="ns-btn ns-btn--secondary" href="{{ route('site.contact') }}">تواصل معنا</a>
        </div>
        <div class="ns-faqs__list">
            @foreach ($faq as $item)
                <details class="ns-faq">
                    <summary>{{ $item['q'] }}</summary>
                    <p>{{ $item['a'] }}</p>
                </details>
            @endforeach
        </div>
    </div>
</section>
