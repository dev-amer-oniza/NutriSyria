{{--
    What the restaurant made itself in this recipe, its preparations and its products: what is in
    each, and the way to correct it. $made: ShowsRecipe::made (key => name, weight, lines); $url:
    ShowsRecipe::madeUrl.
--}}
@php
    use App\Data\Nutrition\Made;
    use App\Services\Nutrition\RecipeDiff;
    $isProduct = fn (string $key): bool => Made::id(Made::PRODUCT, $key) !== null;
@endphp
<ul class="flex flex-col divide-y divide-gray-200 text-sm leading-7 dark:divide-white/10">
    @foreach ($made as $key => $one)
        <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 py-2">
            <span class="min-w-0 flex-1 basis-56">
                <b class="text-gray-950 dark:text-white">{{ $one['name'] }}</b>
                <span class="block text-gray-600 dark:text-gray-400">{{ RecipeDiff::contents($one, $isProduct($key)) }}</span>
            </span>
            @if ($open = $url($key))
                <x-filament::button tag="a" size="sm" color="gray" icon="heroicon-o-pencil-square" :href="$open">{{ $isProduct($key) ? 'افتح المنتج' : 'افتح التحضير' }}</x-filament::button>
            @endif
        </li>
    @endforeach
</ul>
