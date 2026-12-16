{{-- "مين إنت؟": one section, a tab for each audience (Alpine `tabs`). Each panel: the copy, and the
     owner's photo with pieces of the product floating over it (decorative, example figures).
     Without JS the three panels show one under another. --}}
@php
    $guest = ! auth()->check();
    $audiences = [
        'people' => [
            'tab' => 'للأفراد', 'short' => 'أفراد', 'icon' => 'user',
            'title' => 'اعرف شو بيناسبك',
            'lead' => 'بتدخّل معلوماتك مرة وحدة، ومنقيس كل وجبة على جسمك وهدفك.',
            'points' => [
                ['target', 'احتياجك اليومي', 'محسوب من جسمك ونشاطك وهدفك.'],
                ['check', 'درجة لكل وجبة', 'مع السبب، وقديش تاكل منها.'],
                ['drop', 'تنبيه الحساسية', 'إذا بالوجبة شي بيحسّسك.'],
            ],
            'primary' => $guest ? ['أنشئ حسابك', route('site.register')] : ['احتياجي اليومي', route('site.criteria')],
            'secondary' => ['ابدأ من هدفك', route('site.goals')],
            'photo' => 'for-people', 'alt' => 'إيدين عم تتصفّح NutriSyria على تابلت، جنب صحن فواكه وصحن مشمش ولوز',
        ],
        'restaurants' => [
            'tab' => 'للمطاعم والبراندات', 'short' => 'مطاعم', 'icon' => 'bowl',
            'title' => 'خلّي زبائنك يعرفوا شو عم ياكلوا',
            'lead' => 'بتبعتلنا وصفاتك، منحسب قيم كل صحن، ومراجع الوصفات بيعتمدها.',
            'points' => [
                ['bowl', 'صفحة لمطعمك', 'المنيو والعنوان والدوام والتوصيل.'],
                ['heart', 'وصفتك سرّية', 'الكميات ما بتظهر عالموقع أبداً.'],
                ['qr', 'رمز QR لطاولاتك', 'مع بطاقة جاهزة للطباعة.'],
            ],
            'primary' => ['سجّل مطعمك', route('site.partners')],
            'secondary' => ['تصفّح المطاعم', route('site.brands')],
            'photo' => 'for-restaurants', 'alt' => 'طاهي عم يرش ملح على صحن سمك مع سلطة وصوص',
        ],
        'experts' => [
            'tab' => 'لأخصائيي التغذية', 'short' => 'أخصائيين', 'icon' => 'heart',
            'title' => 'تابع مراجعينك من مكان واحد',
            'lead' => 'صفحة إلك، وطلبات استشارة بتوصلك، وأدوات تتابع فيها كل مراجع.',
            'points' => [
                ['bell', 'طلبات الاستشارة', 'بتوصلك عاللوحة، بتقبل أو بتعتذر.'],
                ['document', 'خطة تغذية', 'لكل مراجع، بوجباتها وساعاتها.'],
                ['scale', 'سجل المراجع', 'شو أكل، وكيف عم يتغيّر وزنه.'],
            ],
            'primary' => $guest ? ['انضم كأخصائي', route('site.register')] : ['تواصل معنا', route('site.contact')],
            'secondary' => ['تصفّح الأخصائيين', route('site.nutritionists')],
            'photo' => 'for-nutritionists', 'alt' => 'أخصائية تغذية عم تشرح لمراجع خطته على الطاولة بعيادتها',
        ],
    ];
@endphp
<section class="ns-section ns-who" aria-labelledby="who-title" x-data="tabs('people')">
    <div class="ns-wrap">
        <div class="ns-section__head ns-section__head--center">
            <div>
                <p class="ns-eyebrow">لمين NutriSyria؟</p>
                <h2 class="t-title" id="who-title">مين إنت؟</h2>
                <p class="t-lead ns-muted">اختار، ونعرض لك الخدمات.</p>
            </div>
        </div>

        <div class="ns-who__tabs" role="tablist" aria-label="لمين NutriSyria" @keydown.arrow-left.prevent="move($event, -1)" @keydown.arrow-right.prevent="move($event, 1)">
            @foreach ($audiences as $key => $a)
                <button class="ns-who__tab" type="button" role="tab" id="who-tab-{{ $key }}" aria-controls="who-panel-{{ $key }}"
                        aria-selected="{{ $loop->first ? 'true' : 'false' }}" :aria-selected="tab === '{{ $key }}'"
                        :tabindex="tab === '{{ $key }}' ? 0 : -1" @click="tab = '{{ $key }}'">
                    @include('site.partials.icon', ['name' => $a['icon']])
                    <span class="ns-who__tab-long">{{ $a['tab'] }}</span><span class="ns-who__tab-short">{{ $a['short'] }}</span>
                </button>
            @endforeach
        </div>

        @foreach ($audiences as $key => $a)
            <div class="ns-who__panel" role="tabpanel" id="who-panel-{{ $key }}" aria-labelledby="who-tab-{{ $key }}" tabindex="0"
                 x-show="tab === '{{ $key }}'" x-transition:enter="ns-who__enter" x-transition:enter-start="ns-who__enter-start">
                <div class="ns-who__copy">
                    <h3 class="ns-who__title">{{ $a['title'] }}</h3>
                    <p class="ns-who__lead">{{ $a['lead'] }}</p>
                    <ul class="ns-points">
                        @foreach ($a['points'] as [$pointIcon, $pointTitle, $pointText])
                            <li>
                                <span class="ns-points__icon">@include('site.partials.icon', ['name' => $pointIcon])</span>
                                <span><b>{{ $pointTitle }}</b>{{ $pointText }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <div class="ns-who__actions">
                        <a class="ns-btn ns-btn--primary" href="{{ $a['primary'][1] }}">{{ $a['primary'][0] }}@include('site.partials.icon', ['name' => 'arrow', 'size' => 'sm'])</a>
                        <a class="ns-btn ns-btn--secondary" href="{{ $a['secondary'][1] }}">{{ $a['secondary'][0] }}</a>
                    </div>
                </div>

                <div class="ns-scene ns-scene--{{ $key }}">
                    @include('site.components.scene-photo', ['photo' => $a['photo'], 'alt' => $a['alt']])
                    @switch($key)
                        @case('people')
                            <div class="ns-float ns-float--a" aria-hidden="true">
                                <span class="ns-float__badge ns-float__badge--good">@include('site.partials.icon', ['name' => 'check', 'size' => 'sm'])</span>
                                <span><b>مناسبة جداً</b><small>مجدّرة · <span class="ns-num">520</span> سعرة</small></span>
                            </div>
                            <div class="ns-float ns-float--b" aria-hidden="true">
                                <span class="ns-mini__donut ns-mini__donut--sm" style="--fill: 64%"><span><b class="ns-num">840</b></span></span>
                                <span><b>باقيلك اليوم</b><small>سعرة، من أصل <span class="ns-num">2,339</span></small></span>
                            </div>
                            <div class="ns-float ns-float--c ns-float--chip" aria-hidden="true">@include('site.partials.icon', ['name' => 'bowl', 'size' => 'sm'])كُل الصحن كامل</div>
                            @break
                        @case('restaurants')
                            <div class="ns-float ns-float--a" aria-hidden="true">
                                <span class="ns-float__badge ns-float__badge--good">@include('site.partials.icon', ['name' => 'check', 'size' => 'sm'])</span>
                                <span><b>قيم معتمدة</b><small>اعتمدها مراجع الوصفات</small></span>
                            </div>
                            <div class="ns-float ns-float--b" aria-hidden="true">
                                <span class="ns-float__qr">@include('site.partials.icon', ['name' => 'qr'])</span>
                                <span><b>امسح وشوف المنيو</b><small>بقيم كل صحن</small></span>
                            </div>
                            <div class="ns-float ns-float--c ns-float--chip" aria-hidden="true"><span class="ns-mini__dot"></span>مفتوح الآن</div>
                            @break
                        @case('experts')
                            <div class="ns-float ns-float--a" aria-hidden="true">
                                <span class="ns-float__badge">@include('site.partials.icon', ['name' => 'bell', 'size' => 'sm'])</span>
                                <span><b>طلب استشارة جديد</b><small>هدفه: إنقاص الوزن</small></span>
                            </div>
                            <div class="ns-float ns-float--b ns-float--plan" aria-hidden="true">
                                <b>خطة اليوم</b>
                                <span><span>فطور</span><span class="ns-num">08:00</span><span class="ns-num">450</span></span>
                                <span><span>غدا</span><span class="ns-num">14:00</span><span class="ns-num">650</span></span>
                                <span><span>عشا</span><span class="ns-num">20:00</span><span class="ns-num">400</span></span>
                            </div>
                            <div class="ns-float ns-float--c ns-float--chip" aria-hidden="true">@include('site.partials.icon', ['name' => 'scale', 'size' => 'sm'])نزل <span class="ns-num">1.2</span> كغ بشهر</div>
                            @break
                    @endswitch
                </div>
            </div>
        @endforeach
    </div>
</section>
