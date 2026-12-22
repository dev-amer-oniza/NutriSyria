@extends('site.layouts.app')

{{--
    "متابعتي": the person's own sections under the site's header (the owner's decision 1a). On a
    laptop the sections stand at the side; on a phone they are a bar at the bottom with "سجّل" in
    its middle. A page gives `track`, and `track-data`
    for Alpine attributes on the whole area.
--}}
@php
    $sections = [
        ['site.daily', 'home', 'اليوم'],
        ['site.progress', 'chart', 'تقدّمي'],
        ['site.food', 'bowl', 'المطاعم'],
        ['site.profile', 'user', 'ملفي'],
    ];
    // Both sides of "سجّل" take the same width, so it stays in the middle with an odd number too.
    $half = (int) ceil(count($sections) / 2);
    $wide = $half / max(1, count($sections) - $half);
@endphp

@section('bare', '1')

@section('content')
    <section class="ns-day ns-track" @yield('track-data')>
        <div class="ns-wrap ns-track__in">
            <nav class="ns-track__nav" aria-label="متابعتي">
                <b class="ns-track__title" aria-hidden="true">متابعتي</b>
                @foreach ($sections as [$route, $icon, $label])
                    <a @class(['ns-track__link', 'is-after' => $loop->index >= $half]) @if ($loop->index >= $half) style="--wide: {{ $wide }}" @endif href="{{ route($route) }}" @if (request()->routeIs($route)) aria-current="page" @endif>
                        @include('site.partials.icon', ['name' => $icon])<span>{{ $label }}</span>
                    </a>
                @endforeach
                <a class="ns-track__add" href="{{ route('site.daily', ['sheet' => 'add']) }}" data-add>
                    @include('site.partials.icon', ['name' => 'plus'])<span>سجّل<span class="ns-track__wide"> الأكلة</span></span>
                </a>
            </nav>
            <div class="ns-track__main">
                @yield('track')
            </div>
        </div>
    </section>
@endsection
