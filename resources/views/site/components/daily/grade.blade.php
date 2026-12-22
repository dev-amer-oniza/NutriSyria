{{-- A meal's grade for the person, their allergen before it (1a). Param $choice (FoodChoice); nothing without a complete profile. --}}
@if ($choice->allergens)
    <span class="ns-grade is-allergen">@include('site.partials.icon', ['name' => 'alert'])فيها {{ implode(' و', $choice->allergens) }}</span>
@elseif ($choice->unchecked())
    <span class="ns-grade is-3">@include('site.partials.icon', ['name' => 'alert'])الحساسية مو مفحوصة</span>
@elseif ($choice->fit)
    <span class="ns-grade is-{{ $choice->fit->level }}">@if ($choice->fit->level === 4)@include('site.partials.icon', ['name' => 'check'])@endif{{ config('site.fit_levels')[$choice->fit->level] }}</span>
@endif
