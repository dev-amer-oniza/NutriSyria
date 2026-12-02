{{--
    A restaurant or brand in a list, in the meal card's style (the owner's request): a soft card with
    the round logo on a sage band and its kind, then the name with the "التفاصيل" arrow, a short
    description, the governorate and address, and delivery. The whole card opens its page (a
    stretched link on the name). Param $restaurant (App\Data\Site\RestaurantFacts).
--}}
<article class="ns-rest">
    <div class="ns-rest__band">
        <span class="ns-rest__logo">
            <img src="{{ $restaurant->logo ?: asset('images/site/restaurant-cover.svg') }}" alt="{{ $restaurant->logo ? 'شعار '.$restaurant->name : '' }}" loading="lazy">
        </span>
        <span class="ns-rest__kind">@include('site.components.kind-tag', ['kind' => $restaurant->kind])</span>
    </div>
    <div class="ns-rest__body">
        <div class="ns-dish__head">
            <h3 class="ns-rest__name"><a class="ns-rest__link" href="{{ route('site.brands.show', $restaurant->id) }}">{{ $restaurant->name }}</a></h3>
            <span class="ns-dish__go" aria-hidden="true"><span>التفاصيل</span>@include('site.partials.icon', ['name' => 'arrow', 'size' => 'sm'])</span>
        </div>
        @if ($restaurant->description)<p class="ns-rest__about">{{ $restaurant->description }}</p>@endif
        <ul class="ns-rest__facts">
            @if ($restaurant->city || $restaurant->address)
                <li>@include('site.partials.activity-icon', ['name' => 'map-pin'])<span>{{ collect([$restaurant->city, $restaurant->address])->filter()->join('، ') }}</span></li>
            @endif
            @if ($restaurant->hasDelivery)
                <li class="ns-rest__delivery">@include('site.partials.activity-icon', ['name' => 'truck-delivery'])<span>عندهم توصيل</span></li>
            @endif
        </ul>
    </div>
</article>
