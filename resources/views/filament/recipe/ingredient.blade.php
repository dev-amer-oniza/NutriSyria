{{-- A row's name with how much of it is in one unit sold. $food: IngredientShare; $about: its form and source. --}}
<span class="ns-breakdown__name">{{ $food->name }}@if ($food->after) <em>على الوجه</em>@endif
    <small>@if ($food->grams !== null)<b class="ns-num">{{ \App\Services\Nutrition\RecipeDiff::number($food->grams) }}</b> غ@endif @if ($about !== '')<span class="ns-breakdown__source">{{ $food->grams !== null ? '· ' : '' }}{{ $about }}</span>@endif</small></span>
