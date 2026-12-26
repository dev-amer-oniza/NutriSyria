{{--
    What a preparation holds, live as its foods are typed (RecipePreview::per100g). Param $preview.
    All of it comes first, the same numbers a product made of all of it shows; 100 g of it is one
    line under them. Each product's own analysis is what gets approved.
--}}
@php
    $kcal = $preview['whole']['energy_kcal'];
    $macros = ['protein_g' => 'بروتين', 'carbohydrate_g' => 'كربوهيدرات', 'fat_g' => 'دهون'];
    $number = \App\Support\Amount::value(...);
    $hundred = [$number($preview['per100g']['energy_kcal']).' سعرة'];
    foreach ($macros as $code => $label) {
        $hundred[] = $label.' '.$number($preview['per100g'][$code]).' غ';
    }
@endphp

<div class="flex flex-col gap-3">
    <div class="flex items-end justify-between gap-4">
        <div>
            <div class="text-sm text-gray-500 dark:text-gray-400">الكمية كلها{{ $preview['grams'] ? ' ('.\App\Support\Amount::short($preview['grams']).' غ)' : '' }}</div>
            <div class="text-3xl font-bold tabular-nums text-gray-950 dark:text-white">
                {{ $number($kcal) }} <span class="text-base font-medium text-gray-500">سعرة</span>
            </div>
        </div>
        <span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs text-gray-600 dark:bg-white/5 dark:text-gray-300">تقريبي</span>
    </div>
    <dl class="grid grid-cols-3 gap-2">
        @foreach ($macros as $code => $label)
            <div class="rounded-lg bg-gray-50 p-2 text-center dark:bg-white/5">
                <dt class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                <dd class="font-bold tabular-nums text-gray-950 dark:text-white">
                    {{ $number($preview['whole'][$code]) }} <span class="text-xs font-normal">غ</span>
                </dd>
            </div>
        @endforeach
    </dl>
    @if ($preview['grams'])
        <p class="text-sm tabular-nums text-gray-600 dark:text-gray-300"><b class="font-semibold">لكل 100 غ منه:</b> {{ implode(' · ', $hundred) }}</p>
    @endif
    @if ($preview['holds'] !== null)
        <p class="rounded-lg bg-danger-50 px-3 py-2 text-sm font-semibold leading-6 text-danger-800 dark:bg-danger-400/10 dark:text-danger-200">
            رقم مستحيل: مكوّناته فيها {{ number_format($preview['holds']) }} غ مغذيات، فما بيصير يوزن {{ number_format($preview['grams']) }} غ. راجع «كم بتوزن بعد التحضير؟» أو كميات المكوّنات. ما بتنعتمد وجبة فيها هالتحضير قبل ما ينصلّح.</p>
    @endif
    @if ($preview['impossible'] !== null)
        <p class="rounded-lg bg-danger-50 px-3 py-2 text-sm font-semibold leading-6 text-danger-800 dark:bg-danger-400/10 dark:text-danger-200">
            {{ $preview['impossible'] }}. صلّح وزنه أو كمياته من صفحته، وبعدين استعمله هون.</p>
    @endif
    @foreach ($preview['unusable'] as $why)
        <p class="text-sm text-warning-700 dark:text-warning-300">○ {{ $why }} ما عم ينحسب هون لحد ما يتصلّح.</p>
    @endforeach
    @if ($preview['unconverted'] !== [])
        <p class="text-sm text-warning-700 dark:text-warning-300">○ كمّل سطر: {{ implode('، ', $preview['unconverted']) }} (اختار الحجم، أو اكتبه بالغرام)</p>
    @endif
    <p class="text-sm text-gray-600 dark:text-gray-300">بوصفة المنتج اكتب كم غرام بتحط منه، والنظام بيحسب قيم هالكمية بس.</p>
</div>
