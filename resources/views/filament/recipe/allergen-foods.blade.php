{{--
    Under the allergens to choose: what the dish is made of, to go through one by one. $foods:
    PreviewedRecipe::foods, as typed now.
--}}
<p class="text-sm leading-7 text-gray-700 dark:text-gray-300">
    @if ($foods === [])
        اكتب «الوصفة» أول، وبتطلع مكوّنات الطبق هون لتراجعها.
    @else
        <b class="text-gray-950 dark:text-white">مكوّنات الطبق:</b> {{ implode('، ', $foods) }}.
        راجعها واحد واحد، وانتبه للجاهز منها (صلصة، مرقة، خبز).
    @endif
</p>
