{{--
    A restaurant or brand in a list (the owner's design): the round logo in the middle on a soft
    ring, the name and its kind, a short description, chips for the governorate and address and
    delivery, and a "التفاصيل" bar at the foot. Everything centred so the card has no empty corners;
    the whole card opens its page (a stretched link on the name).
    Param $restaurant (App\Data\Site\RestaurantFacts).
--}}
<article class="ns-rest">
    <span class="ns-rest__logo">
        <img src="{{ $restaurant->logo ?: asset('images/site/restaurant-cover.svg') }}" alt="{{ $restaurant->logo ? 'شعار '.$restaurant->name : '' }}" loading="lazy">
    </span>
    <h3 class="ns-rest__name"><a class="ns-rest__link" href="{{ route('site.brands.show', $restaurant->id) }}">{{ $restaurant->name }}</a></h3>
    <span class="ns-rest__kind">@include('site.components.kind-tag', ['kind' => $restaurant->kind])</span>
    @if ($restaurant->description)<p class="ns-rest__about">{{ $restaurant->description }}</p>@endif
    @if ($restaurant->city || $restaurant->address || $restaurant->hasDelivery)
        <ul class="ns-rest__facts">
            @if ($restaurant->city || $restaurant->address)
                <li>@include('site.partials.activity-icon', ['name' => 'map-pin'])<span>{{ collect([$restaurant->city, $restaurant->address])->filter()->join('، ') }}</span></li>
            @endif
            @if ($restaurant->hasDelivery)
                <li class="ns-rest__delivery">@include('site.partials.activity-icon', ['name' => 'truck-delivery'])<span>توصيل</span></li>
            @endif
        </ul>
    @endif
    <span class="ns-rest__go" aria-hidden="true">التفاصيل @include('site.partials.icon', ['name' => 'arrow', 'size' => 'sm'])</span>
</article>
