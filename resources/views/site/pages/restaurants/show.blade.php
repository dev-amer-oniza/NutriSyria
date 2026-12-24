@extends('site.layouts.app')

@section('title', $restaurant->name)

@section('content')
    @php
        // What it offers: its menu sections, in its order (the approved ones, then those under review).
        $offers = collect($sections)->pluck('name')->merge(collect($pending)->pluck('category'))->filter()->unique()->values();
        $phone = $restaurant->phones[0] ?? null;
        $mapUrl = $restaurant->mapUrl();
        $place = collect([$restaurant->city, $restaurant->address])->filter()->join('، ');
        $hasActions = $phone || $restaurant->whatsappUrl;
        // "Open now" only from days and times filled in the panel, never guessed from the free text.
        $hours = $restaurant->hours;
        $now = now(config('site.daily.timezone'));
        $isOpen = $hours?->isOpen($now);
    @endphp

    <section class="ns-section">
        <div @class(['ns-wrap', 'ns-restaurant', 'ns-restaurant--bar' => $hasActions])>
            @include('site.partials.back', ['href' => route('site.brands'), 'label' => 'كل المطاعم والبراندات'])

            {{-- One card, by importance: who (logo, name), what it offers, where, how to reach it; then the rest. --}}
            <article class="ns-place">
                <header class="ns-place__head">
                    <span class="ns-place__logo">
                        <img src="{{ $restaurant->logo ?: asset('images/site/restaurant-cover.svg') }}" alt="{{ $restaurant->logo ? 'شعار '.$restaurant->name : '' }}">
                    </span>
                    <div class="ns-place__who">
                        <span class="ns-place__kind">@include('site.components.kind-tag', ['kind' => $restaurant->kind])</span>
                        <h1 class="ns-place__name">{{ $restaurant->name }}</h1>
                        @if ($offers->isNotEmpty())
                            <p class="ns-place__offers">@include('site.partials.activity-icon', ['name' => 'tools-kitchen-2'])<span>يقدّم: {{ $offers->join('، ') }}</span></p>
                        @endif
                        @if ($restaurant->description)<p class="ns-place__about">{{ $restaurant->description }}</p>@endif
                    </div>
                    <div class="ns-place__count">
                        <b class="ns-num">{{ $restaurant->mealCount }}</b>
                        <span>{{ $restaurant->mealCount === 1 ? 'وجبة' : 'وجبات' }} بقيم معتمدة</span>
                    </div>
                </header>

                @if ($place || $hours || $restaurant->openingHours || $restaurant->hasDelivery)
                    <dl class="ns-place__facts">
                        @if ($place)
                            <div class="ns-place__fact">
                                <dt>@include('site.partials.activity-icon', ['name' => 'map-pin'])المكان</dt>
                                <dd>
                                    {{ $place }}
                                    @if ($mapUrl)<a class="ns-place__map" href="{{ $mapUrl }}" target="_blank" rel="noopener">@include('site.partials.activity-icon', ['name' => 'map-2'])افتحه على الخريطة</a>@endif
                                </dd>
                            </div>
                        @endif
                        @if ($hours || $restaurant->openingHours)
                            <div class="ns-place__fact">
                                <dt>@include('site.partials.activity-icon', ['name' => 'clock'])ساعات الدوام</dt>
                                <dd>
                                    @if ($hours)
                                        <span @class(['ns-open', 'ns-open--yes' => $isOpen, 'ns-open--no' => ! $isOpen])>{{ $isOpen ? 'مفتوح الآن' : 'مغلق الآن' }}</span>
                                        <span class="ns-place__hours"><span>{{ $hours->dayText() }}</span> <span>{{ $hours->timeText() }}</span></span>
                                        @if (! $isOpen && ($next = $hours->nextOpening($now)))<span class="ns-place__note">{{ $next }}</span>@endif
                                    @endif
                                    @if ($restaurant->openingHours)<span @class(['ns-place__note' => $hours])>{{ $restaurant->openingHours }}</span>@endif
                                </dd>
                            </div>
                        @endif
                        @if ($restaurant->hasDelivery)
                            <div class="ns-place__fact">
                                <dt>@include('site.partials.activity-icon', ['name' => 'truck-delivery'])التوصيل</dt>
                                <dd>{{ $restaurant->deliveryNote ?? 'متوفر' }}</dd>
                            </div>
                        @endif
                    </dl>
                @endif

                @if ($restaurant->hasContact())
                    <div class="ns-place__contact" aria-label="التواصل">
                        @if ($phone)
                            <a class="ns-btn ns-btn--secondary ns-place__call" href="{{ $phone['href'] }}">@include('site.partials.activity-icon', ['name' => 'phone'])<span>اتصل</span> <span class="ns-place__number" dir="ltr">{{ $phone['label'] }}</span></a>
                        @endif
                        @foreach (array_slice($restaurant->phones, 1) as $other)
                            <a class="ns-btn ns-btn--secondary ns-place__call" href="{{ $other['href'] }}">@include('site.partials.activity-icon', ['name' => 'phone'])<span class="ns-place__number" dir="ltr">{{ $other['label'] }}</span></a>
                        @endforeach
                        @if ($restaurant->whatsappUrl)
                            <a class="ns-btn ns-btn--primary ns-place__wa" href="{{ $restaurant->whatsappUrl }}" target="_blank" rel="noopener">@include('site.partials.brand-mark', ['name' => 'whatsapp'])واتساب</a>
                        @endif
                        @if ($restaurant->instagramUrl || $restaurant->facebookUrl)
                            <span class="ns-place__social">
                                @if ($restaurant->instagramUrl)
                                    <a class="ns-place__brand" href="{{ $restaurant->instagramUrl }}" target="_blank" rel="noopener nofollow" aria-label="إنستغرام" title="إنستغرام">@include('site.partials.brand-mark', ['name' => 'instagram'])</a>
                                @endif
                                @if ($restaurant->facebookUrl)
                                    <a class="ns-place__brand" href="{{ $restaurant->facebookUrl }}" target="_blank" rel="noopener nofollow" aria-label="فيسبوك" title="فيسبوك">@include('site.partials.brand-mark', ['name' => 'facebook'])</a>
                                @endif
                            </span>
                        @endif
                    </div>
                @endif

                @if ($restaurant->updatedOn)
                    <p class="ns-place__updated">@include('site.partials.activity-icon', ['name' => 'refresh'])آخر تحديث للمعلومات: {{ \App\Support\Site\SyrianDate::date(\Illuminate\Support\Carbon::parse($restaurant->updatedOn)) }}</p>
                @endif
            </article>

            <section class="ns-menu" aria-labelledby="menu-title">
                <h2 class="ns-menu__heading" id="menu-title">الوجبات <span class="ns-menu__count"><span class="ns-num">{{ $restaurant->mealCount }}</span> {{ $restaurant->mealCount === 1 ? 'وجبة' : 'وجبات' }}</span></h2>
                @include('site.components.menu-sections', ['sections' => $sections, 'empty' => 'لم تُعتمد قيم أي وجبة من هذا المطعم بعد.'])
            </section>

            @if ($pending)
                <section aria-labelledby="pending-title">
                    <h2 class="t-heading" id="pending-title">قيمها قيد المراجعة</h2>
                    <p class="t-body ns-muted">من منيو المطعم، يراجع أخصائي التغذية قيمها قبل أن تظهر.</p>
                    <ul class="ns-pending">
                        @foreach ($pending as $product)
                            <li class="ns-pending__item">
                                @if ($product['image'])<img src="{{ $product['image'] }}" alt="" loading="lazy">@endif
                                <span>
                                    <span class="ns-pending__name">{{ $product['name'] }}@if ($product['category']) <span class="ns-pending__cat">{{ $product['category'] }}</span>@endif</span>
                                    @if ($product['description'])<span class="ns-pending__desc">{{ $product['description'] }}</span>@endif
                                </span>
                                @include('site.components.price', ['price' => $product['price']])
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>

        {{-- On phones: call and WhatsApp stay at hand at the bottom; the page leaves room so nothing is covered. --}}
        @if ($hasActions)
            <nav class="ns-place-bar" aria-label="تواصل مع {{ $restaurant->name }}">
                @if ($phone)<a class="ns-btn ns-btn--secondary" href="{{ $phone['href'] }}">@include('site.partials.activity-icon', ['name' => 'phone'])اتصل</a>@endif
                @if ($restaurant->whatsappUrl)<a class="ns-btn ns-btn--primary" href="{{ $restaurant->whatsappUrl }}" target="_blank" rel="noopener">@include('site.partials.brand-mark', ['name' => 'whatsapp'])واتساب</a>@endif
            </nav>
        @endif
    </section>
@endsection
