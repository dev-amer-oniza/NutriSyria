{{--
    How much of the serving, drawn as a bowl filled to that level (the owner's request: clearer and
    nicer than a pie). Params: $fraction (0..1, or null for "not now"), $size (px, default 48).
--}}
@php
    $size ??= 48;
    $f = $fraction === null ? 0 : max(0, min(1, (float) $fraction));
    // The bowl's inside runs from y 14 (the rim) to y 30 (the bottom); the food rises from the bottom.
    $top = 30 - 16 * $f;
    $id = 'bowl'.\Illuminate\Support\Str::random(6);
@endphp
<svg class="ns-bowl" width="{{ $size }}" height="{{ $size }}" viewBox="0 0 40 40" aria-hidden="true">
    <defs>
        <clipPath id="{{ $id }}"><path d="M5 14h30a15 16 0 0 1-30 0z"/></clipPath>
    </defs>
    {{-- steam when there is something to eat --}}
    @if ($f > 0)
        <path class="ns-bowl__steam" d="M15 9c-1.5-1.5 1.5-3 0-4.5M20 9c-1.5-1.5 1.5-3 0-4.5M25 9c-1.5-1.5 1.5-3 0-4.5"/>
    @endif
    <path class="ns-bowl__inside" d="M5 14h30a15 16 0 0 1-30 0z"/>
    <rect class="ns-bowl__food" clip-path="url(#{{ $id }})" x="0" y="{{ $top }}" width="40" height="{{ 31 - $top }}"/>
    @if ($f >= 1)
        <path class="ns-bowl__food" d="M8 14c3-4 21-4 24 0z"/>
    @endif
    <path class="ns-bowl__rim" d="M3 14h34M5 14a15 16 0 0 0 30 0M14 33h12"/>
    @if ($fraction === null)
        <path class="ns-bowl__no" d="M9 36L31 8"/>
    @endif
</svg>
