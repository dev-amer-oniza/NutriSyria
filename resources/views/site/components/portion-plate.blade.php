{{--
    How much of the serving, on the meal's own plate (the owner's request: realistic, not an icon):
    the meal's photo seen from above, the share to eat in full colour and the rest faded behind a
    soft veil, cut like a slice. Params: $fraction (0..1, or null for "not now"), $image (url or
    null: the identity tiles then), $size (px, default 76).
--}}
@php
    $size ??= 76;
    $pct = $fraction === null ? 0 : (int) round(max(0, min(1, (float) $fraction)) * 100);
@endphp
<span @class(['ns-portion-plate', 'ns-portion-plate--none' => $fraction === null])
      style="--size: {{ $size }}px; --eat: {{ $pct }}%; @if ($image) --photo: url('{{ $image }}'); @endif" aria-hidden="true">
    <span class="ns-portion-plate__food"></span>
</span>
