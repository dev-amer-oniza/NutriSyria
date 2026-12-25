{{-- The dish on the recipe's page: read only, it is its restaurant's (the owner's decision 6a). $product. --}}
<div class="flex items-center gap-4">
    @if ($product->img)
        <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($product->img) }}" alt="" width="72" height="72"
             class="h-18 w-18 shrink-0 rounded-xl object-cover" loading="lazy">
    @endif
    <div class="min-w-0 text-sm leading-6">
        <p class="font-bold text-gray-950 dark:text-white">{{ $product->name }}</p>
        @if ($product->description)
            <p class="text-gray-700 dark:text-gray-300">{{ $product->description }}</p>
        @endif
        <p class="text-gray-600 dark:text-gray-400">الاسم والصورة والسعر بيعدّلهن صاحب المطعم.</p>
    </div>
</div>
