@extends('site.layouts.app')

@section('title', 'اشترك بحاسبة الوجبات')

@section('content')
    @php
        $zone = (string) config('site.daily.timezone');
        $until = $state->activeUntil ? \App\Support\Site\SyrianDate::date($state->activeUntil->setTimezone($zone)) : null;
        $price = config('site.calculator.price');
        $types = implode(',', \App\Http\Requests\Calculator\ReceiptRequest::TYPES);
    @endphp
    <section class="ns-section">
        <div class="ns-wrap ns-sub">
            @include('site.partials.back', ['href' => route('site.calculator'), 'label' => 'رجوع للحاسبة'])

            <header class="ns-mine-page__head">
                <p class="ns-eyebrow">حاسبة الوجبات</p>
                <h1 class="t-title">{{ $state->active() ? 'اشتراكك بالحاسبة' : 'اشترك بالحاسبة' }}</h1>
                @unless ($state->active())
                    <p class="t-lead ns-muted">حلّل كل وجباتك بلا حد بـ<span class="ns-num">{{ $price }}</span> بالشهر.</p>
                @endunless
            </header>

            {{-- Where the person stands: subscribed, receipt waiting, or the last one rejected. --}}
            @if ($state->active())
                <div class="ns-sub-state ns-sub-state--ok" role="status">
                    <span class="ns-sub-state__icon">@include('site.partials.icon', ['name' => 'check'])</span>
                    <div>
                        <p class="ns-sub-state__title">مشترك لحد {{ $until }}</p>
                        <p>بتقدر تجدّد بأي وقت، والشهر الجديد بيبلّش بعد ما يخلص الحالي.</p>
                    </div>
                    <a class="ns-btn ns-btn--primary" href="{{ route('site.calculator') }}">افتح الحاسبة</a>
                </div>
            @endif
            @if ($state->pending())
                <div class="ns-sub-state ns-sub-state--wait" role="status">
                    <span class="ns-sub-state__icon">@include('site.partials.icon', ['name' => 'clock'])</span>
                    <div>
                        <p class="ns-sub-state__title">وصلنا إيصالك، وعم نراجعه</p>
                        <p>بعتّه {{ $state->pendingSince->locale('ar')->diffForHumans() }}. منفعّلك خلال دقائق، وبيوصلك إشعار عالجرس.</p>
                    </div>
                </div>
            @elseif ($state->rejectedReason)
                <div class="ns-sub-state ns-sub-state--no" role="alert">
                    <span class="ns-sub-state__icon">!</span>
                    <div>
                        <p class="ns-sub-state__title">ما قدرنا نفعّل إيصالك الأخير</p>
                        <p>{{ $state->rejectedReason }}</p>
                        <p class="ns-muted">صلّح هالشي وارفع الإيصال من جديد تحت.</p>
                    </div>
                </div>
            @endif

            @if (! $payment->ready())
                <div class="ns-sub-state ns-sub-state--wait" role="status">
                    <span class="ns-sub-state__icon">@include('site.partials.icon', ['name' => 'clock'])</span>
                    <div>
                        <p class="ns-sub-state__title">الدفع جاية قريباً</p>
                        <p>لسا عم نجهّز طريقة الدفع. لحد هداك، كل وجبات المطاعم والمطبخ السوري المعتمدة مفتوحة إلك ببلاش.</p>
                    </div>
                </div>
            @elseif (! $state->pending())
                {{-- A subscriber renews when they choose: the steps fold away until asked for (progressive disclosure). --}}
                @if ($state->active())
                    <details class="ns-sub-renew">
                        <summary class="ns-btn ns-btn--secondary">جدّد اشتراكك</summary>
                @endif
                <div class="ns-sub-pay">
                    {{-- 1. Pay: the QR to scan from another phone, the ID to copy on this one. --}}
                    <section class="ns-mine-block ns-sub-card" aria-labelledby="sub-pay">
                        <h2 class="ns-mine-block__title" id="sub-pay"><span class="ns-num">1</span> ادفع بشام كاش</h2>
                        <p class="ns-sub-card__lead">ابعت ما يعادل <strong class="ns-num">{{ $price }}</strong> (بالسوري أو بالدولار) لهالحساب من تطبيق شام كاش.</p>
                        <figure class="ns-sub-qr">
                            <img src="{{ $payment->qrUrl() }}" alt="رمز QR لحساب شام كاش" width="320" height="320">
                            <figcaption>امسح الرمز من تطبيق شام كاش</figcaption>
                        </figure>
                        <div class="ns-sub-id" x-data="copyText(@js($payment->account))">
                            <span class="ns-sub-id__label" id="sub-id-label">أو انسخ رقم الحساب</span>
                            <div class="ns-sub-id__row">
                                <code class="ns-sub-id__value" dir="ltr" aria-labelledby="sub-id-label">{{ $payment->account }}</code>
                                <button type="button" class="ns-btn ns-btn--secondary ns-btn--sm" @click="copy()" :aria-label="copied ? 'انتسخ الرقم' : 'انسخ رقم الحساب'">
                                    <span x-show="!copied">@include('site.partials.icon', ['name' => 'copy', 'size' => 'sm']) انسخ</span>
                                    <span x-show="copied" x-cloak>@include('site.partials.icon', ['name' => 'check', 'size' => 'sm']) انتسخ</span>
                                </button>
                            </div>
                        </div>
                        <a class="ns-link ns-sub-card__save" href="{{ $payment->qrUrl() }}" download>@include('site.partials.icon', ['name' => 'download', 'size' => 'sm']) احفظ صورة الرمز</a>
                    </section>

                    {{-- 2. The receipt: pictures are shrunk in the browser first (receiptForm in site.js). --}}
                    <section class="ns-mine-block ns-sub-card" aria-labelledby="sub-receipt">
                        <h2 class="ns-mine-block__title" id="sub-receipt"><span class="ns-num">2</span> ارفع الإيصال</h2>
                        <p class="ns-sub-card__lead">صوّر الإيصال أو خود لقطة شاشة من التطبيق، وارفعها هون. صورة أو PDF.</p>
                        <form method="POST" action="{{ route('site.calculator.subscribe.store') }}" enctype="multipart/form-data" class="ns-sub-form"
                              x-data="receiptForm" @submit="submit($event)">
                            @csrf
                            <label class="ns-sub-drop" :class="{ 'is-filled': name }">
                                <input type="file" name="receipt" accept="{{ $types }}" required class="ns-sub-drop__input" x-ref="file" @change="pick($event)"
                                       aria-describedby="sub-receipt-hint @error('receipt') sub-receipt-error @enderror">
                                <img x-show="preview" x-cloak :src="preview" alt="" class="ns-sub-drop__preview">
                                <span class="ns-sub-drop__icon" x-show="!preview">@include('site.partials.icon', ['name' => 'upload'])</span>
                                <span class="ns-sub-drop__text">
                                    <strong x-text="name || 'اختار الإيصال'">اختار الإيصال</strong>
                                    <span id="sub-receipt-hint" x-text="name ? 'اكبس لتغيّره' : 'صورة أو PDF، حتى {{ (int) round(config('site.calculator.receipt_max_kb') / 1024) }} ميغا'"></span>
                                </span>
                            </label>
                            @error('receipt')
                                <p class="ns-mine-form__error" id="sub-receipt-error" role="alert">{{ $message }}</p>
                            @enderror
                            <p class="ns-mine-form__error" role="alert" x-show="error" x-text="error" x-cloak></p>
                            <button type="submit" class="ns-btn ns-btn--primary ns-sub-form__send" :disabled="busy">
                                <span x-show="!busy">ابعت الإيصال</span><span x-show="busy" x-cloak>عم نبعت…</span>
                            </button>
                        </form>
                        <p class="ns-sub-card__after">@include('site.partials.icon', ['name' => 'bell', 'size' => 'sm'])<span>منفعّل اشتراكك خلال دقائق، وبيوصلك إشعار عالجرس. الاشتراك <span class="ns-num">{{ config('site.calculator.days') }}</span> يوم من لحظة التفعيل.</span></p>
                    </section>
                </div>
                @if ($state->active())
                    </details>
                @endif
            @endif
        </div>
    </section>
@endsection
