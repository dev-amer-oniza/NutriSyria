{{-- The dish's name with its picture beside it, on the page of its recipe. $dish: App\Models\Product. --}}
<img class="ns-dish-picture" src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($dish->img) }}" alt="" width="72" height="72">{{ $dish->name }}
