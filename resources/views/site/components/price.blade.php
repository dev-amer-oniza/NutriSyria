{{-- What one serving is sold for, in new Syrian pounds; nothing when the restaurant wrote none. Params: $price (int or null), $unit (App\Enums\ServingUnit, to say of what; optional), $labelled (true where "السعر" is already written next to it). --}}
@if ($price ?? null)
    <span class="ns-price">@unless ($labelled ?? false)<span class="ns-sr">السعر </span>@endunless<b class="ns-num">{{ \App\Support\SyrianPounds::number($price) }}</b> {{ \App\Support\SyrianPounds::UNIT }}@isset($unit) <small>لل{{ $unit->getLabel() }}</small>@endisset</span>
@endif
