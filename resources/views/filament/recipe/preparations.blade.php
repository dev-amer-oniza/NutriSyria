{{--
    The restaurant's preparations in this recipe, for whoever approves it: what is in each, and the way
    to correct it. $preparations: RecipeSnapshots' (id => name, weight, lines); $meal: the product's id.
--}}
@php
    use App\Filament\Resources\PreparationReviews\PreparationReviewResource;
    use App\Services\Nutrition\RecipeDiff;
@endphp
<ul class="flex flex-col divide-y divide-gray-200 text-sm leading-7 dark:divide-white/10">
    @foreach ($preparations as $id => $preparation)
        <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 py-2">
            <span class="min-w-0 flex-1 basis-56">
                <b class="text-gray-950 dark:text-white">{{ $preparation['name'] }}</b>
                <span class="block text-gray-600 dark:text-gray-400">{{ RecipeDiff::contents($preparation) }}</span>
            </span>
            <x-filament::button tag="a" size="sm" color="gray" icon="heroicon-o-pencil-square"
                :href="PreparationReviewResource::getUrl('edit', ['record' => $id, 'meal' => $meal])">افتح التحضير</x-filament::button>
        </li>
    @endforeach
</ul>
