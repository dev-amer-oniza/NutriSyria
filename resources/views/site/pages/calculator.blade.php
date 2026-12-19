@extends('site.layouts.app')

@section('title', 'حاسبة الوجبات')

@section('content')
    @php
        $signedIn = auth()->check();
        $limits = \App\Http\Requests\Calculator\CalculatorRequest::class;
    @endphp
    <section class="ns-section">
        <div class="ns-wrap ns-mine-page ns-calc"
             x-data="customRecipe(@js([
                 'start' => $saved ? 'saved' : ($from ? 'dish' : null),
                 'recipe' => $recipe,
                 'original' => $original,
                 'applied' => $applied,
                 'from' => $from?->id,
                 'ingredientsUrl' => route('site.calculator.ingredients'),
                 'analyzeUrl' => route('site.calculator.analyze'),
                 'requestUrl' => route('site.calculator.request'),
                 'storageKey' => 'ns.calculator.'.($saved ? 'saved.'.$saved->id : ($from?->id ?? 'blank')),
                 // A kept meal shows its own photo (from our server), or none; a kitchen dish shows ours.
                 'ourPhoto' => $saved ? ($saved->photo_path ? route('site.my-meals.photo', $saved->id) : null) : $from?->image,
                 'savedId' => $saved?->id,
                 'fromName' => $from?->name,
                 'savedName' => $saved?->name,
                 'dishUrl' => route('site.calculator.dish', ['dish' => '__id__']),
                 'calculatorUrl' => route('site.calculator'),
                 'saveUrl' => $signedIn ? route('site.my-meals.store') : null,
                 'maxLines' => $limits::MAX_LINES,
                 'signedIn' => $signedIn,
                 'loginUrl' => route('site.login'),
                 'trials' => $trials?->toArray(),
                 'freeTrials' => (int) config('site.calculator.free_trials'),
                 'editsPerTrial' => (int) config('site.calculator.edits_per_trial'),
                 'scanUrl' => $scanReady ? route('site.calculator.scan') : null,
                 'scanSizes' => config('site.calculator.scan.sizes'),
                 'scanOil' => config('site.calculator.scan.oil'),
             ]))">
            {{-- The way back to where the page was opened from, while it still holds that meal. --}}
            @if ($saved || $from)
                <div x-show="!switched">
                    @if ($saved)
                        @include('site.partials.back', ['href' => route('site.my-meals'), 'label' => 'وجباتي'])
                    @else
                        @include('site.partials.back', ['href' => route('site.meals.show', $from->id), 'label' => $from->name])
                    @endif
                </div>
            @endif

            <header class="ns-mine-page__head ns-calc-head">
                <div>
                    <p class="ns-eyebrow">حاسبة الوجبات</p>
                    <h1 class="t-title">احسب قيم وجبتك</h1>
                    <p class="t-lead ns-muted">ركّب وجبتك من مكوّناتها، ونقلّك قيمها وكم بتناسبك.</p>
                </div>
                @if ($signedIn)
                    <div class="ns-calc-head__side">
                        <a class="ns-btn ns-btn--secondary" href="{{ route('site.my-meals') }}">@include('site.partials.icon', ['name' => 'bookmark', 'size' => 'sm']) وجباتي</a>
                        {{-- A subscriber's standing, small: the service is on (its end date on the subscription page). --}}
                        @if ($trials?->subscribedUntil)
                            <a class="ns-calc-member" href="{{ route('site.calculator.subscribe') }}" title="لحد {{ \App\Support\Site\SyrianDate::date($trials->subscribedUntil->setTimezone((string) config('site.daily.timezone'))) }}">
                                @include('site.partials.icon', ['name' => 'check', 'size' => 'sm']) الاشتراك مفعّل
                            </a>
                        @endif
                    </div>
                @endif
            </header>


            {{-- What is being built, and the two ways to something else on this same page:
                 a new recipe (offered to be kept first) or one of the kitchen's dishes. --}}
            <div class="ns-calc-started" x-show="start" x-cloak>
                <span class="ns-calc-started__icon" aria-hidden="true">
                    <span x-show="savedId">@include('site.partials.icon', ['name' => 'bookmark'])</span>
                    <span x-show="!savedId && from">@include('site.partials.icon', ['name' => 'pot'])</span>
                    <span x-show="!savedId && !from">@include('site.partials.icon', ['name' => 'plus'])</span>
                </span>
                <p><span class="ns-muted" x-text="savedId ? 'من وجباتي:' : 'بدأت من:'"></span> <strong x-text="startedText()"></strong></p>
                <div class="ns-calc-started__actions">
                    <button type="button" class="ns-btn ns-btn--secondary ns-btn--sm" @click="newRecipe()">@include('site.partials.icon', ['name' => 'plus', 'size' => 'sm']) وصفة جديدة</button>
                    <button type="button" class="ns-btn ns-btn--secondary ns-btn--sm" @click="picking = picking === 'dish' ? false : 'dish'" :aria-expanded="picking === 'dish'">@include('site.partials.icon', ['name' => 'pot', 'size' => 'sm']) من المطبخ السوري</button>
                </div>
            </div>

            <div class="ns-calc-dishes" x-show="picking === 'dish'" x-cloak x-data="{ q: '' }">
                <label class="ns-field__label" for="calc-dish-search">أي أكلة؟</label>
                <input class="ns-input" id="calc-dish-search" type="search" x-model="q" @keydown.enter.prevent placeholder="ابحث: مجدرة، فتة، شوربة عدس…" autocomplete="off">
                <ul class="ns-calc-dishes__list">
                    @foreach ($dishes as $dish)
                        {{-- Four to start with; the rest come up as the person searches. --}}
                        <li x-show="q.trim() === '' ? {{ $loop->index }} < 4 : matchesDish(@js($dish['name']), q)">
                            <a class="ns-calc-dish" href="{{ $dish['url'] }}" @click.prevent="chooseDish({{ $dish['id'] }})">
                                @if ($dish['image'])
                                    <img src="{{ $dish['image'] }}" alt="" loading="lazy">
                                @else
                                    <span class="ns-calc-dish__mark">@include('site.partials.icon', ['name' => 'pot'])</span>
                                @endif
                                <span>{{ $dish['name'] }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
                <p class="ns-mine-form__error" role="alert" x-show="dishError" x-text="dishError" x-cloak></p>
                @if ($dishes === [])
                    <p class="ns-field__hint">ما في أكلات معتمدة بالمطبخ السوري بعد.</p>
                @endif
            </div>

            <form class="ns-mine-form" @submit.prevent="analyze" novalidate x-show="start" x-cloak>
                @csrf
                {{-- A kept meal opens with its last values, free (the owner's decision 2a); analysing it again is an analysis. --}}
                @if ($saved)
                    <div class="ns-calc-kept" x-show="!resultHtml && !switched">
                        <p class="ns-calc-kept__title">قيم {{ $saved->serving_grams !== null ? 'الحصة الواحدة ('.\App\Support\Amount::short((float) $saved->serving_grams).' غ)' : 'كل 100 غ' }} آخر مرة حسبتها</p>
                        <dl class="ns-calc-kept__values">
                            @foreach ([['energy_kcal', 'سعرة', 'var(--charcoal)', 'سعرات'], ['protein_g', 'غ', 'var(--pine)', 'بروتين'], ['carbohydrate_g', 'غ', 'var(--wheat)', 'كربوهيدرات'], ['fat_g', 'غ', 'var(--terracotta)', 'دهون']] as [$code, $unit, $key, $label])
                                <div style="--key: {{ $key }}">
                                    <dt>{{ $label }}</dt>
                                    <dd><span class="ns-num">{{ $saved->amount($code) !== null ? \App\Support\Amount::short(round($saved->amount($code), $code === 'energy_kcal' ? 0 : 1)) : '—' }}</span> {{ $unit }}</dd>
                                </div>
                            @endforeach
                        </dl>
                        <p class="ns-calc-kept__note">لتشوف كل قيمها ومدى مناسبتها إلك، احسبها من جديد{{ $trials && ! $trials->unlimited ? '، وهالشي بينحسب من تجاربك' : '' }}.</p>
                    </div>
                @endif

                <div class="ns-applied" role="status" x-show="applied" x-cloak>
                    <span>✓ طبّقنا الاقتراح: <strong x-text="applied"></strong>. عدّل ما بدك واحسب.</span>
                    <button type="button" class="ns-link" @click="reset()">ارجع لوصفتنا</button>
                </div>

                {{-- "صوّر واكتب شو أكلت": the photo and the words fill the ingredients below (MealScanner);
                     the more the words say, the closer the plate. Shown once the service has its key. --}}
                @if ($scanReady)
                    <section class="ns-scan" aria-labelledby="calc-scan">
                        <div class="ns-scan__head">
                            <span class="ns-scan__icon" aria-hidden="true">@include('site.partials.icon', ['name' => 'camera'])</span>
                            <div>
                                <h2 class="ns-scan__title" id="calc-scan">صوّر صحنك واكتب شو فيه</h2>
                                <p class="ns-scan__lead">منعبّيلك المكوّنات والكميات من مكوّناتنا المعتمدة، وإنت بتعدّل.</p>
                            </div>
                        </div>
                        <div class="ns-scan__body">
                            <div class="ns-scan__photo">
                                <template x-if="photo">
                                    <img :src="photo" alt="صورة صحنك">
                                </template>
                                <label class="ns-scan__shot" for="calc-scan-photo" x-show="!photo">
                                    @include('site.partials.icon', ['name' => 'camera'])
                                    <span>صوّر الصحن</span>
                                </label>
                                <input class="ns-sr" id="calc-scan-photo" type="file" accept="image/*" capture="environment" @change="pickPhoto($event)">
                                <button type="button" class="ns-scan__retake" x-show="photo" @click="removePhoto()">شيل الصورة</button>
                            </div>
                            <div class="ns-field ns-scan__words">
                                <label class="ns-field__label" for="calc-scan-text">شو أكلت؟</label>
                                <textarea class="ns-input" id="calc-scan-text" rows="3" x-model="scanText" maxlength="{{ config('site.calculator.scan.description_max') }}"
                                          placeholder="مثلاً: 3 أصابع كفتة بالفرن مع بطاطا وصلصة بندورة، صحن وسط"></textarea>
                                <div class="ns-scan__meter" :data-level="clarity().level" aria-live="polite">
                                    <span class="ns-scan__bars" aria-hidden="true"><i></i><i></i><i></i></span>
                                    <span>وضوح الوصف: <strong x-text="clarity().label"></strong></span>
                                </div>
                                <p class="ns-scan__tip">كل ما وضّحت أكتر، كل ما طلع التحليل أدق<span x-show="clarity().tips.length">: اكتب <span x-text="clarity().tips.join('، و')"></span></span>.</p>
                            </div>
                        </div>
                        <p class="ns-mine-form__error" role="alert" x-show="scanError" x-text="scanError" x-cloak></p>
                        <div class="ns-scan__go">
                            @if ($signedIn)
                                <button type="button" class="ns-btn ns-btn--primary" @click="scan()" :disabled="scanBusy || (!photo && scanText.trim() === '')">
                                    <span x-show="!scanBusy">عبّيلي الوصفة</span>
                                    <span x-show="scanBusy" x-cloak>عم نشوف صحنك…</span>
                                </button>
                            @else
                                <a class="ns-btn ns-btn--primary" href="{{ route('site.login') }}">سجّل دخولك لنعبّيلك الوصفة</a>
                            @endif
                            <p class="ns-scan__privacy">الصورة بتنبعت مصغّرة وبلا معلومات الموبايل والموقع لخدمة Google لتتحلّل، وما منحفظها.</p>
                        </div>

                        {{-- After filling: what it is, what we do not have yet, and the plate's size and oil. --}}
                        <div class="ns-scan__done" x-show="scanned" x-cloak>
                            <p class="ns-scan__badge">✎ وصفة مقترحة<span x-show="scanned?.dish"> لـ«<span x-text="scanned?.dish"></span>»</span>. راجع المكوّنات تحت وعدّل إذا بدك.</p>
                            <template x-if="scanned?.missing.length">
                                <div class="ns-scan__missing">
                                    <p>مو موجود عنا بعد، وما انحسب:</p>
                                    <ul>
                                        <template x-for="item in scanned.missing" :key="item">
                                            <li><span x-text="item"></span> <button type="button" class="ns-link" @click="askFor(item)">اطلب إضافته</button></li>
                                        </template>
                                    </ul>
                                </div>
                            </template>
                            <template x-for="note in scanned?.notes ?? []" :key="note">
                                <p class="ns-scan__note" x-text="note"></p>
                            </template>
                            <div class="ns-scan__ask">
                                <p class="ns-scan__q">قديش كان صحنك؟</p>
                                <div class="ns-scan__chips" role="group" aria-label="قديش كان صحنك؟">
                                    <template x-for="[key, label] in [['small', 'صغير'], ['normal', 'وسط'], ['large', 'كبير']]" :key="key">
                                        <button type="button" class="ns-scan__chip" :class="{ 'is-on': size === key }" :aria-pressed="size === key" @click="resize(key)" x-text="label"></button>
                                    </template>
                                </div>
                            </div>
                            <div class="ns-scan__ask" x-show="lines.some((line) => line.fat)">
                                <p class="ns-scan__q">الزيت أو السمنة؟</p>
                                <div class="ns-scan__chips" role="group" aria-label="الزيت أو السمنة؟">
                                    <template x-for="[key, label] in [['less', 'قليل'], ['normal', 'عادي'], ['more', 'كتير']]" :key="key">
                                        <button type="button" class="ns-scan__chip" :class="{ 'is-on': oil === key }" :aria-pressed="oil === key" @click="reoil(key)" x-text="label"></button>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </section>
                @endif

                <section class="ns-mine-block" aria-labelledby="calc-name">
                    <h2 class="ns-mine-block__title" id="calc-name"><span class="ns-num">1</span> وجبتك</h2>
                    <div class="ns-calc-meal">
                        {{-- Its photo: kept on this device, and sent to us only with "احفظ بوجباتي". --}}
                        <div class="ns-calc-photo">
                            <input class="ns-sr" id="calc-photo" type="file" accept="image/*" x-ref="photoInput" @change="pickPhoto($event)">
                            <template x-if="photo || ourPhoto">
                                <img class="ns-calc-photo__img" :src="photo || ourPhoto" :alt="name || 'صورة الوجبة'">
                            </template>
                            <label class="ns-calc-photo__add" for="calc-photo" x-show="!photo && !ourPhoto">
                                @include('site.partials.icon', ['name' => 'camera'])
                                <span>أضف صورة</span>
                            </label>
                            <div class="ns-calc-photo__actions" x-show="photo || ourPhoto">
                                <label class="ns-btn ns-btn--secondary ns-btn--sm" for="calc-photo">غيّر الصورة</label>
                                <button type="button" class="ns-calc-photo__remove" x-show="photo || (savedPhoto && ourPhoto)" @click="removePhoto()">احذفها</button>
                            </div>
                        </div>
                        <div class="ns-field ns-calc-meal__name">
                            <label class="ns-field__label" for="calc-name-input">اسمها</label>
                            <input class="ns-input" id="calc-name-input" type="text" x-model="name" maxlength="{{ $limits::MAX_NAME }}"
                                   placeholder="مثلاً: صحن دجاج مع رز">
                            <p class="ns-field__hint">الصورة اختيارية، والقيم منحسبها من المكوّنات. بتنحفظ معها إذا حفظتها بوجباتي.</p>
                            <p class="ns-field__error" role="alert" x-show="photoError" x-text="photoError"></p>
                        </div>
                    </div>
                </section>

                <section class="ns-mine-block" aria-labelledby="calc-ingredients">
                    <div class="ns-mine-block__head">
                        <h2 class="ns-mine-block__title" id="calc-ingredients"><span class="ns-num">2</span> المكوّنات</h2>
                        <p class="ns-mine-block__meta" x-text="lines.length + ' مكوّن · ' + totalText()"></p>
                    </div>
                    <p class="ns-field__hint" x-show="loading">نحضّر قائمة المكوّنات…</p>

                    <ol class="ns-mine-lines">
                        <template x-for="(line, i) in lines" :key="line.key">
                            <li class="ns-mine-line">
                                <div class="ns-mine-line__food">
                                    <label class="ns-field__label" :for="'food-' + line.key">المكوّن</label>
                                    <input class="ns-input" type="text" autocomplete="off" :id="'food-' + line.key"
                                           :value="line.open ? line.query : label(line.record_id)"
                                           @focus="openSearch(line)" @input="line.query = $event.target.value; line.open = true"
                                           @keydown.escape="line.open = false" @blur="closeLater(line)"
                                           placeholder="ابحث: عدس، زيت زيتون…">
                                    {{-- Only the open line renders its results. --}}
                                    <template x-if="line.open">
                                        <ul class="ns-mine-results" role="listbox">
                                            <template x-for="option in matches(line.query)" :key="option.id">
                                                <li role="option" @mousedown.prevent="choose(line, option)">
                                                    <strong x-text="option.name"></strong>
                                                    <span x-text="(option.form ? option.form + ' · ' : '') + option.source"></span>
                                                </li>
                                            </template>
                                            <li class="ns-mine-results__none" x-show="matches(line.query).length === 0">ما لقينا «<span x-text="line.query"></span>».</li>
                                            <li class="ns-mine-results__ask" @mousedown.prevent="askFor(line.query)">ما لقيت المكوّن؟ اطلب إضافته</li>
                                        </ul>
                                    </template>
                                </div>

                                <div class="ns-mine-line__amount">
                                    <label class="ns-field__label" :for="'amount-' + line.key">الكمية</label>
                                    <input class="ns-input" type="number" inputmode="decimal" min="0" step="any" dir="ltr" :id="'amount-' + line.key" x-model.number="line.amount">
                                </div>

                                <div class="ns-mine-line__unit">
                                    <label class="ns-field__label" :for="'unit-' + line.key">الوحدة</label>
                                    <select class="ns-input" :id="'unit-' + line.key" x-model.number="line.unit_id" @change="presetSize(line)">
                                        <template x-for="unit in unitsOf(line)" :key="unit.id">
                                            <option :value="unit.id" x-text="unit.name" :selected="unit.id === line.unit_id"></option>
                                        </template>
                                    </select>
                                </div>

                                <div class="ns-mine-line__size" x-show="choicesOf(line).length">
                                    <label class="ns-field__label" :for="'size-' + line.key">حجم الحصة</label>
                                    <select class="ns-input" :id="'size-' + line.key" x-model.number="line.portion_id">
                                        <option :value="null">اختر الحجم</option>
                                        <template x-for="choice in choicesOf(line)" :key="choice.id">
                                            <option :value="choice.id" x-text="choice.label" :selected="choice.id === line.portion_id"></option>
                                        </template>
                                    </select>
                                </div>

                                <div class="ns-mine-line__foot">
                                    <label class="ns-mine-line__after">
                                        <input type="checkbox" x-model="line.after">
                                        <span>بينضاف بعد الطبخ <small>(متل زيت على الوجه أو بقدونس للتزيين)</small></span>
                                    </label>
                                    <p class="ns-mine-line__grams" x-text="gramsText(line)"></p>
                                    <p class="ns-mine-line__check" x-show="line.check" x-cloak>⚠ تأكد من الكمية</p>
                                    <button type="button" class="ns-mine-line__remove" @click="remove(i)" :aria-label="'احذف ' + label(line.record_id)">احذف</button>
                                </div>
                            </li>
                        </template>
                    </ol>

                    <div class="ns-calc-add">
                        <button type="button" class="ns-btn ns-btn--secondary ns-mine-add" @click="add()" :disabled="lines.length >= maxLines">+ أضف مكوّناً</button>
                        <button type="button" class="ns-link" @click="askFor('')">ما لقيت المكوّن؟ اطلب إضافته</button>
                    </div>
                </section>

                <section class="ns-mine-block" aria-labelledby="calc-servings">
                    <h2 class="ns-mine-block__title" id="calc-servings"><span class="ns-num">3</span> الحصص والوزن</h2>
                    <div class="ns-form__cols ns-mine-form__totals">
                        <div class="ns-field">
                            <label class="ns-field__label" for="servings">كم حصة بتطلع؟</label>
                            <input class="ns-input" id="servings" type="number" min="0.5" max="50" step="any" inputmode="decimal" dir="ltr" x-model.number="servings">
                        </div>
                        <div class="ns-field">
                            <label class="ns-field__label" for="weight-after">وزنها بعد الطبخ (غ)، اختياري</label>
                            <input class="ns-input" id="weight-after" type="number" min="1" inputmode="decimal" dir="ltr" x-model.number="weightAfter" placeholder="إذا وزنت الطبخة">
                        </div>
                    </div>
                    {{-- Said before the analysis, not after: what the servings will weigh without a cooked weight. --}}
                    <p class="ns-calc-weight" x-show="!weightAfter" x-html="weightNote()"></p>
                </section>

                <p class="ns-mine-form__error" role="alert" x-show="error" x-text="error"></p>

                {{-- The free trials, counted on the server (CalculatorTrials); none for nutritionists, admins and subscribers. --}}
                @if ($trials && ! $trials->unlimited)
                    <p class="ns-calc-trials" x-show="!usedUp()" x-cloak>
                        <span x-html="trialsText()" aria-live="polite"></span>
                        · <a class="ns-link" href="{{ route('site.calculator.subscribe') }}">اشترك وحلّل بلا حد</a>
                    </p>
                    <div class="ns-calc-paywall" x-show="usedUp()" x-cloak role="status">
                        <span class="ns-calc-paywall__icon">@include('site.partials.icon', ['name' => $receiptWaiting ? 'clock' : 'chart'])</span>
                        <div>
                            @if ($receiptWaiting)
                                <h2 class="ns-calc-paywall__title">وصلنا إيصالك، وعم نراجعه</h2>
                                <p>منفعّل اشتراكك خلال دقائق، وبيوصلك إشعار عالجرس. بعدها بتحلّل وجباتك بلا حد.</p>
                            @else
                                <h2 class="ns-calc-paywall__title">خلصت تجاربك المجانية</h2>
                                <p>استعملت تجاربك المجانية الـ<span class="ns-num">{{ config('site.calculator.free_trials') }}</span>. لتكمّل وتحسب كل وجباتك بلا حد، اشترك بـ<span class="ns-num">{{ config('site.calculator.price') }}</span> بالشهر.</p>
                                <p class="ns-muted">بتدفع بشام كاش وبترفع الإيصال، ومنفعّلك خلال دقائق.</p>
                            @endif
                        </div>
                        @if ($receiptWaiting)
                            <a class="ns-btn ns-btn--secondary" href="{{ route('site.meals') }}">تصفّح الوجبات</a>
                        @else
                            <a class="ns-btn ns-btn--primary" href="{{ route('site.calculator.subscribe') }}">اشترك بـ{{ config('site.calculator.price') }} بالشهر</a>
                        @endif
                    </div>
                @endif

                <div class="ns-mine-actions" @if ($trials) x-show="!usedUp()" @endif>
                    @if ($signedIn)
                        <button type="submit" class="ns-btn ns-btn--primary" :disabled="busy || loading">
                            <span x-show="!busy">احسب قيم وجبتي</span><span x-show="busy">عم نحسب…</span>
                        </button>
                    @else
                        <a class="ns-btn ns-btn--primary" href="{{ route('site.login') }}">سجّل دخولك لتحسب وجبتك</a>
                        <a class="ns-btn ns-btn--ghost" href="{{ route('site.register') }}">ما عندك حساب؟</a>
                    @endif
                </div>
            </form>

            {{-- Their photo above their result (the result itself comes from the server, which never sees it). --}}
            <figure class="ns-calc-photo-result" x-show="resultHtml && (photo || ourPhoto)" x-cloak>
                <img :src="photo || ourPhoto" :alt="name || 'صورة الوجبة'">
            </figure>
            {{-- "احفظ بوجباتي": after an analysis, the meal kept with its photo (SavedMeals). --}}
            @if ($signedIn)
                <div class="ns-calc-save" x-show="start && hasContent()" x-cloak>
                    <button type="button" class="ns-btn ns-btn--secondary" @click="saveMeal()" :disabled="saving">
                        @include('site.partials.icon', ['name' => 'bookmark', 'size' => 'sm'])
                        <span x-text="saving ? 'عم نحفظ…' : (savedId ? 'احفظ التعديل بوجباتي' : 'احفظ بوجباتي')">احفظ بوجباتي</span>
                    </button>
                    <p class="ns-calc-save__done" x-show="saveMsg" role="status">
                        @include('site.partials.icon', ['name' => 'check', 'size' => 'sm'])
                        <span x-text="saveMsg"></span>
                        <a class="ns-link" href="{{ route('site.my-meals') }}">شوف وجباتي</a>
                    </p>
                    <p class="ns-calc-save__error" x-show="saveError" role="alert">
                        <span x-text="saveError"></span>
                        <a class="ns-link" x-show="saveFull" href="{{ route('site.my-meals') }}">وجباتي</a>
                    </p>
                </div>
            @endif
            <div class="ns-mine-page__result" x-ref="result" x-html="resultHtml" aria-live="polite"></div>

            @if ($signedIn)
                @include('site.components.calculator.request-sheet')
            @endif

            {{-- "وصفة جديدة" or another dish while this one is not kept: keep it first, or let it go. --}}
            <div class="ns-sheet-wrap" x-show="leaving !== null" x-cloak @keydown.escape.window="leaving = null">
                <div class="ns-sheet-dim" @click="leaving = null"></div>
                <div class="ns-sheet" role="dialog" aria-modal="true" aria-labelledby="leave-title">
                    <span class="ns-sheet__grab" aria-hidden="true"></span>
                    <div class="ns-sheet__head">
                        <span class="ns-sheet__mark">@include('site.partials.icon', ['name' => 'bookmark'])</span>
                        <div>
                            <h2 class="ns-sheet__title" id="leave-title">بدك تحفظ «<span x-text="name.trim() || 'وجبتي'"></span>» قبل؟</h2>
                            <p class="ns-sheet__lead">إذا ما حفظتها، بتروح المكوّنات اللي كتبتها.</p>
                        </div>
                        <button class="ns-sheet__close" type="button" @click="leaving = null" aria-label="رجوع للوصفة">@include('site.partials.icon', ['name' => 'close'])</button>
                    </div>
                    <p class="ns-field__error" role="alert" x-show="saveError" x-text="saveError"></p>
                    <div class="ns-calc-leave">
                        @if ($signedIn)
                            <button type="button" class="ns-btn ns-btn--primary" @click="saveThenLeave()" :disabled="saving || busy">
                                <span x-show="!saving && !busy">احفظها بوجباتي وكمّل</span><span x-show="saving || busy" x-cloak>عم نحفظ…</span>
                            </button>
                        @endif
                        <button type="button" class="ns-btn ns-btn--secondary" @click="leave()" :disabled="saving || busy">كمّل بلا حفظ</button>
                        <button type="button" class="ns-btn ns-btn--ghost" @click="leaving = null">رجوع للوصفة</button>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
