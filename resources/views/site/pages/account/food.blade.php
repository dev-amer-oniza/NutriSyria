@extends('site.layouts.track')

@section('title', 'متابعتي: المطاعم')

{{--
    "المطاعم" (FoodView), as designed in docs/design/yawmi.html: what restaurants and brands sell,
    each meal with its grade for the person. Everything chosen is in the address, so it works as
    plain links; the page's script (Alpine `food`) only swaps #food-body, and opens a meal's sheet
    in place of its page.
--}}
@php
    use App\Http\Requests\Daily\FoodSearchRequest;
    use App\Support\Site\SyrianDate;

    $query = array_filter(['q' => $q, 'maker' => $maker?->id, 'fits' => $only ? 1 : null, 'order' => $order === array_key_first(FoodSearchRequest::ORDERS) ? null : $order]);
    $to = fn (array $change) => route('site.food', array_filter([...$query, ...$change]));
@endphp

@section('track-data')
    x-data="food" @click="choose($event)" @submit.window="send($event)"
@endsection

@section('track')
    <h1 class="ns-day__date">شو بدك تاكل؟</h1>

    <form class="ns-eat__search" method="get" action="{{ route('site.food') }}" role="search">
        <label class="ns-add__find">
            @include('site.partials.icon', ['name' => 'search'])
            <input type="search" name="q" value="{{ $q }}" x-ref="q" @input="typed()" maxlength="60" autocomplete="off" enterkeyhint="search"
                   placeholder="اكتب اسم الوجبة أو المطعم" aria-label="دوّر على وجبة أو مطعم أو براند">
        </label>
    </form>

    <div id="food-body" :class="busy && 'is-busy'" class="ns-day__in">
        @if ($day)
            <p class="ns-eat__day">رح تتسجّل على <b>{{ SyrianDate::near($day, \App\Services\Daily\DailyLog::now()) }}</b>. <a href="{{ route('site.daily') }}">رجوع لليوم</a></p>
        @endif

        @if (count($makers) > 1)
            <nav class="ns-eat__makers" aria-label="مطعم أو براند">
                <a href="{{ $to(['maker' => null]) }}" data-swap-link="maker-0" @if (! $maker) aria-current="true" @endif>
                    <i aria-hidden="true">@include('site.partials.icon', ['name' => 'bowl'])</i>الكل
                </a>
                @foreach ($makers as $place)
                    <a href="{{ $to(['maker' => $place->id]) }}" data-swap-link="maker-{{ $place->id }}" @if ($maker?->id === $place->id) aria-current="true" @endif>
                        <i aria-hidden="true">
                            @if ($place->logo)
                                <img src="{{ $place->logo }}" alt="" width="56" height="56" loading="lazy">
                            @else
                                {{ mb_substr($place->name, 0, 1) }}
                            @endif
                        </i>{{ $place->name }}
                    </a>
                @endforeach
            </nav>
        @endif

        <div class="ns-eat__tools">
            @if ($judged)
                <a class="ns-eat__pill" href="{{ $to(['fits' => $only ? null : 1]) }}" data-swap-link="fits" role="button" aria-pressed="{{ $only ? 'true' : 'false' }}">@if ($only)@include('site.partials.icon', ['name' => 'check'])@endif بتناسبني</a>
            @endif
            <form method="get" action="{{ route('site.food') }}">
                @foreach (\Illuminate\Support\Arr::except($query, 'order') as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <label class="ns-eat__order">رتّب
                    <select name="order" id="food-order" @change="set({ order: $el.value })">
                        @foreach (FoodSearchRequest::ORDERS as $value => $label)
                            <option value="{{ $value }}" @selected($value === $order)>{{ $value === 'fit' && ! $judged ? 'الأحدث' : $label }}</option>
                        @endforeach
                    </select>
                </label>
                <noscript><button class="ns-eat__pill" type="submit">رتّب</button></noscript>
            </form>
            @if ($maker)
                <a class="ns-eat__link" href="{{ $maker->url() }}">صفحة {{ $maker->name }}</a>
            @endif
        </div>

        <ul class="ns-eat__meals" aria-label="الوجبات">
            @foreach ($choices as $choice)
                @php($meal = $choice->meal)
                <li>
                    <a class="ns-eat__meal" href="{{ route('site.meals.show', $meal->id) }}" data-sheet="{{ route('site.food.meal', $meal->id, false) }}">
                        <span class="ns-food__photo">
                            @if ($meal->image)
                                <img src="{{ $meal->image }}" alt="" width="64" height="64" loading="lazy">
                            @else
                                @include('site.partials.icon', ['name' => 'bowl'])
                            @endif
                        </span>
                        <strong>{{ $meal->name }}</strong>
                        <small>{{ $meal->brand }}@if ($meal->price) · @include('site.components.price', ['price' => $meal->price])@endif</small>
                        <span class="ns-eat__foot">
                            @include('site.components.daily.grade')
                            <span class="ns-eat__kcal"><b class="ns-num">{{ number_format(round($meal->amount('energy_kcal') ?? 0)) }}</b> سعرة{{ $meal->servingGrams === null ? ' بـ100 غ' : '' }}</span>
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>

        <p class="ns-sr" role="status">{{ count($choices) + $left }} وجبة</p>
        @if (! $choices)
            @if ($q !== '' || $maker || $only)
                <p class="ns-eat__none">ما لقينا وجبة هيك. <a class="ns-eat__link" href="{{ route('site.food') }}" data-swap-link="all">رجّع كل الوجبات</a></p>
            @else
                <p class="ns-eat__none">لسا ما في وجبات عند المطاعم والبراندات.</p>
            @endif
        @elseif ($left)
            <a class="ns-eat__more" href="{{ $to(['show' => $count + FoodSearchRequest::STEP]) }}" data-swap-link="more">اعرض كمان (باقي <span class="ns-num">{{ $left }}</span>)</a>
        @endif
    </div>

    <dialog class="ns-add" id="meal-sheet" aria-labelledby="meal-title" @click.self="$el.close()" @close="closed()">
        <div x-html="sheet"></div>
    </dialog>
@endsection
