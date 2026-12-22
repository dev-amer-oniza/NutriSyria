@extends('site.layouts.track')

@section('title', 'متابعتي: اليوم')

{{--
    The day (DailyView), as designed in docs/design/yawmi.html: the week on top, the dial of what is
    left, the four plates of "شو أكلت؟", and the weight. The page's script (Alpine `day`) changes an
    amount at once, and sends the forms marked data-swap without a reload: #day-body is replaced
    by the page that comes back. "أضف أكلة" opens the add sheet; "أكلت شي مو موجود" in it opens the request sheet (Alpine `sheet`); it opens
    by itself after a form error, or with ?sheet=request&name=…
--}}
@php
    use App\Support\Site\SyrianDate;

    $asking = $errors->hasAny(['food_name', 'ingredients', 'day']) || request('sheet') === 'request';
    $requested = session('requested');
    $need = $day->needs['energy_kcal'] ?? 0;
    $ring = fn (array $d) => $d['need'] > 0 ? max(4, min(100, round($d['kcal'] / $d['need'] * 100))) : 100;
@endphp

@section('track-data')
    x-data="day(@js($asking && $day->open ? 'request' : null), @js(old('meal_type', $type->value)), @js(request('sheet') === 'weight' || $errors->hasAny(['weight_kg', 'goal_weight_kg'])))"
    @submit.window="send($event)" @pagehide.window="flush()" @click.window="fromNav($event)"
@endsection

@section('track')
        <div class="ns-day__in" id="day-body" :class="busy && 'is-busy'">
            <script type="application/json" data-day-state>@json($state)</script>

            <div class="ns-day__top">
                <div>
                    <h1 class="ns-day__date">{{ $day->isToday ? 'اليوم، ' : '' }}{{ SyrianDate::long($day->date) }}</h1>
                    @unless ($day->isToday)
                        <a class="ns-link" href="{{ route('site.daily') }}">رجوع لليوم</a>
                    @endunless
                </div>

                <div class="ns-day__week">
                    @if ($day->previousWeek)
                        <a class="ns-day__go" href="{{ route('site.daily', ['date' => $day->previousWeek->toDateString()]) }}" rel="prev" aria-label="الأسبوع الماضي" title="الأسبوع الماضي">@include('site.partials.icon', ['name' => 'back'])</a>
                    @endif
                    <nav class="ns-day__days" aria-label="أيام الأسبوع، {{ SyrianDate::range($day->week[0]['date'], $day->week[6]['date']) }}">
                        @foreach ($day->week as $d)
                            @php($current = $d['date']->equalTo($day->date))
                            <a @class(['ns-day__d', 'is-current' => $current])
                               @unless ($d['future']) href="{{ $d['today'] ? route('site.daily') : route('site.daily', ['date' => $d['date']->toDateString()]) }}" @else role="link" aria-disabled="true" @endunless
                               @if ($current) aria-current="date" @endif
                               aria-label="{{ SyrianDate::long($d['date']) }}{{ $d['logged'] ? '، سجّلت فيه' : '' }}">
                                <svg viewBox="0 0 40 40" aria-hidden="true">
                                    <circle cx="20" cy="20" r="17"/>
                                    @if ($d['logged'])
                                        <circle class="is-eaten" cx="20" cy="20" r="17" pathLength="100" transform="rotate(-90 20 20)"
                                                stroke-dasharray="{{ $ring($d) }} 200" @if ($current && $need > 0) :stroke-dasharray="weekRing" @endif/>
                                    @endif
                                    <text class="ns-num" x="20" y="25" text-anchor="middle">{{ $d['date']->day }}</text>
                                </svg>
                                <span aria-hidden="true">{{ SyrianDate::shortDay($d['date']) }}</span>
                            </a>
                        @endforeach
                    </nav>
                    @if ($day->nextWeek)
                        <a class="ns-day__go" href="{{ $day->nextWeek->isSameDay(\App\Services\Daily\DailyLog::now()) ? route('site.daily') : route('site.daily', ['date' => $day->nextWeek->toDateString()]) }}" rel="next" aria-label="الأسبوع الجاي" title="الأسبوع الجاي">@include('site.partials.icon', ['name' => 'arrow'])</a>
                    @endif
                </div>
            </div>

            @if ($requested)
                <div class="ns-requested" role="status">
                    <span class="ns-requested__mark">@include('site.partials.icon', ['name' => 'leaf'])</span>
                    <div>
                        <p class="ns-requested__title">وصلنا طلبك: «{{ $requested }}»</p>
                        <p class="ns-requested__text">رح نشتغل على توافرها، ونخبّرك بالجرس لما تصير موجودة. بيومك بتبين بلا ما تنحسب.</p>
                    </div>
                </div>
            @endif

            <div class="ns-day__grid">
                @include('site.components.daily.dial')
                @include('site.components.daily.plates')
                @include('site.components.daily.weight')
            </div>

            @if ($day->open)
                @include('site.components.daily.add-sheet')
            @endif
        </div>

        @if ($day->open)
            @include('site.components.daily.request-sheet', ['type' => $type, 'day' => $day])
        @endif
@endsection
