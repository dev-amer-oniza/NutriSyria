@extends('site.layouts.app')

@section('title', $meal->name)

@section('content')
    @php
        $allergens = collect($meal->allergens)->map(fn ($a) => \App\Enums\Allergen::tryFrom($a)?->label())->filter();
    @endphp

    <section class="ns-section">
        <div class="ns-wrap ns-meal">
            {{-- Back to where the meal comes from: its restaurant or brand, or the Syrian kitchen. --}}
            <div class="ns-meal__back">
                @include('site.partials.back', ['href' => $meal->brandUrl() ?? route('site.meals'), 'label' => $meal->brandUrl() ? 'رجوع إلى '.$meal->brand : 'كل الوجبات'])
            </div>

            {{-- 1. The meal: its picture, where it comes from, what it is, how its values were made. --}}
            <article class="ns-meal__intro">
                <div class="ns-meal__cover">
                    @if ($meal->image)
                        {{-- The whole picture, never cropped: a tall pack or a wide plate sits inside the
                             frame, over a blurred copy of itself filling the sides. --}}
                        <img class="ns-meal__cover-fill" src="{{ $meal->image }}" alt="" aria-hidden="true">
                        <img class="ns-meal__cover-img" src="{{ $meal->image }}" alt="{{ $meal->name }}، {{ $meal->brand }}">
                    @else
                        @include('site.components.chain-tiles', ['pattern' => \App\Support\Site\ChainPatterns::dishCover($meal->id), 'tile' => 40])
                    @endif
                </div>
                <div class="ns-meal__info">
                    <p class="ns-meal__from">
                        @if ($meal->brandUrl())<a class="ns-brand-link" href="{{ $meal->brandUrl() }}">{{ $meal->brand }}</a>@else{{ $meal->brand }}@endif
                        @if ($meal->brandKind)<span class="ns-dish__kind">· {{ $meal->brandKind }}</span>@endif
                    </p>
                    <h1 class="t-title">{{ $meal->name }}</h1>
                    @if ($meal->description)<p class="ns-meal__desc">{{ $meal->description }}</p>@endif
                    @if ($meal->price)<p class="ns-meal__price">@include('site.components.price', ['price' => $meal->price, 'unit' => $meal->servingUnit])</p>@endif
                    <div class="ns-meal__verify">
                        @include('site.components.verify-badge', ['level' => $meal->verification])
                        <p>{{ $meal->verificationText() }}</p>
                        {{-- Who approved it: a nutritionist by name (3a), «ويعمل مع» only while linked (13a);
                             the kitchen's dishes are the platform's own, with no review to tell. --}}
                        @if ($approver)
                            <p>راجعها واعتمدها: @if ($approver->url)<a class="ns-link" href="{{ $approver->url }}">{{ $approver->name }}</a>@else<b>{{ $approver->name }}</b>@endif، من أخصائيي التغذية{{ $approver->worksThere ? "، ويعمل مع {$meal->brand}" : '' }}.</p>
                        @elseif (! $meal->platform)
                            <p>قيمها معتمدة بعد المراجعة.</p>
                        @endif
                    </div>
                </div>
            </article>

            {{-- 2. Its values. A restaurant's or brand's meal shows the main ones only (the owner's
                 decision 2b); the Syrian kitchen's dishes keep every group. --}}
            <div class="ns-meal__values-area">
                @include('site.components.meal-values', ['meal' => $meal, 'brief' => ! $meal->platform])
            </div>

            {{-- 3. Its ingredients, on their own. --}}
            @if ($meal->ingredients)
                <section class="ns-meal__ingredients" aria-labelledby="ingredients-title">
                    <h2 class="ns-meal__card-title" id="ingredients-title">@include('site.partials.activity-icon', ['name' => 'tools-kitchen-2'])المكوّنات</h2>
                    <ul class="ns-meal__chips">
                        @foreach ($meal->ingredients as $ingredient)
                            <li>{{ $ingredient }}</li>
                        @endforeach
                    </ul>
                    @if ($allergens->isNotEmpty())
                        <p class="ns-meal__allergens">يحتوي على: {{ $allergens->join('، ') }}.</p>
                    @elseif (! $meal->allergensChecked)
                        <p class="ns-field__hint">لم نتحقق بعد من مسبّبات الحساسية في كل مكوّناتها.</p>
                    @else
                        <p class="ns-field__hint">لا تحتوي على مسبّبات الحساسية الشائعة التي نتابعها.</p>
                    @endif
                </section>
            @endif

            <aside class="ns-meal__fit" aria-labelledby="fit-title">
                <h2 class="ns-advice__title" id="fit-title">مدى مناسبتها لك</h2>
                @if ($fit)
                    <div class="ns-fit">
                        @include('site.components.fit-result', [
                            'level' => $fit->level, 'reasons' => $fit->reasons, 'notes' => $fit->notes,
                            'share' => $fit->share, 'portion' => $fit->portion, 'who' => $fit->who(),
                            'headline' => $fit->headline, 'why' => $fit->why, 'focus' => $fit->focus, 'basis' => $fit->basis, 'caution' => $fit->caution,
                            'meal' => $meal, 'causes' => $fit->causes, 'fitSuggestions' => $suggestions,
                        ])
                    </div>
                    @unless ($meal->platform)
                        @include('site.components.daily.eaten-sheet', ['meal' => $meal])
                    @endunless
                    <a class="ns-link" href="{{ route('site.profile') }}">ملفي وهدفي</a>
                @elseif (auth()->check())
                    <p class="t-body">أكمل بياناتك (العمر والطول والوزن والنشاط والهدف) لنقيّم كل وجبة على جسمك وهدفك.</p>
                    <a class="ns-btn ns-btn--primary" href="{{ route('site.criteria') }}">أكمل ملفك</a>
                    @unless ($meal->platform)
                        @include('site.components.daily.eaten-sheet', ['meal' => $meal])
                    @endunless
                @else
                    <p class="t-body">سجّل الدخول، وأخبرنا عن جسمك وهدفك وحساسيتك، لنقول لك إن كانت تناسبك وما الحصة المناسبة لك.</p>
                    <div class="ns-book__actions">
                        <a class="ns-btn ns-btn--primary" href="{{ route('site.register') }}">أنشئ حسابك</a>
                        <a class="ns-btn ns-btn--ghost" href="{{ route('site.login') }}">سجّل الدخول</a>
                    </div>
                @endif
            </aside>
        </div>
    </section>
@endsection
