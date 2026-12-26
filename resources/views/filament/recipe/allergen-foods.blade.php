{{--
    Under the allergens to choose: what the dish is made of, to go through one by one, and what the
    restaurant already said of its own products inside it. $foods: PreviewedRecipe::foods, as typed
    now; $inside: ShowsRecipe::allergensInside.
--}}
<div class="flex flex-col gap-2 text-sm leading-7 text-gray-700 dark:text-gray-300">
    @foreach ($inside as $name => $product)
        <p @class(['rounded-xl px-4 py-2',
            'bg-warning-50 text-warning-800 dark:bg-warning-400/10 dark:text-warning-200' => $product['left'],
            'bg-gray-100 dark:bg-white/5' => ! $product['left']])>
            @if ($product['holds'] === null)
                «{{ $name }}» جوّا هالطبق، ولسا ما انحدّدت مسبّباتها بصفحتها. راجع مكوّناتها.
            @else
                «{{ $name }}» فيها: <b>{{ implode('، ', $product['holds']) }}</b>.{{ $product['left'] ? ' تأكد إنك اخترتها فوق.' : '' }}
            @endif
        </p>
    @endforeach
    <p>
        @if ($foods === [])
            اكتب «الوصفة» أول، وبتطلع مكوّنات الطبق هون لتراجعها.
        @else
            <b class="text-gray-950 dark:text-white">مكوّنات الطبق:</b> {{ implode('، ', $foods) }}.
            راجعها واحد واحد، وانتبه للجاهز منها (صلصة، مرقة، خبز).
        @endif
    </p>
</div>
