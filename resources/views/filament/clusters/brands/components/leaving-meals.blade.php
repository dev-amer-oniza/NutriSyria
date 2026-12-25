{{-- The meals a preparation's change takes off the menu, by name, in the confirmation (SavesPreparation). $meals. --}}
<ul class="mx-auto max-h-60 w-fit list-disc overflow-y-auto ps-5 text-start text-sm leading-7 text-gray-950 dark:text-white">
    @foreach ($meals as $meal)
        <li>{{ $meal }}</li>
    @endforeach
</ul>
