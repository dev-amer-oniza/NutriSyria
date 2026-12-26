{{-- What one serving is sold for, in new Syrian pounds: the number alone, never of what (the owner's request); nothing when the restaurant wrote none. Params: $price (int or null), $labelled (true where "السعر" is already written next to it). --}}
@if ($price ?? null)
    <span class="ns-price">@unless ($labelled ?? false)<span class="ns-sr">السعر </span>@endunless<b class="ns-num">{{ \App\Support\SyrianPounds::number($price) }}</b> {{ \App\Support\SyrianPounds::UNIT }}</span>
@endif
