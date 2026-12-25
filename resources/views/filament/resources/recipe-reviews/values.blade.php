{{--
    What is sold, by its numbers, moving with every amount typed: calories (and what they were when
    approved), the three macros, the six details, then everything. $preview: RecipePreview::of;
    $was: the approved calories, or null.
--}}
@php
    use App\Services\Nutrition\RecipeDiff;

    $units = ['g' => 'غ', 'mg' => 'ملغ', 'ug' => 'مكغ', 'kJ' => 'كيلوجول', 'kcal' => 'سعرة'];
    $short = ['fiber_g' => 'ألياف', 'fat_sat_g' => 'مشبعة', 'sugars_g' => 'سكريات', 'sodium_mg' => 'صوديوم', 'iron_mg' => 'حديد', 'calcium_mg' => 'كالسيوم'];
    $macros = ['protein_g' => ['بروتين', 'ns-key-protein'], 'carbohydrate_g' => ['كارب', 'ns-key-carbs'], 'fat_g' => ['دهون', 'ns-key-fat']];
    $kcal = $preview['perServing']['energy_kcal'];
    $rows = array_column($preview['all'], null, 'code');
    $write = fn (?array $row) => ($row['amount'] ?? null) === null ? '—'
        : RecipeDiff::number(round($row['amount'], $row['amount'] >= 10 ? 0 : ($row['amount'] >= 1 ? 1 : 2))).' '.($units[$row['unit']] ?? $row['unit']);
    $details = array_intersect_key($rows, $short);
    $rest = array_diff_key($rows, $short, $macros, ['energy_kcal' => 1]);
    $todo = array_values(array_filter([
        $preview['complete'] === 0 ? 'ما في مكوّنات بكمياتها' : null,
        $preview['complete'] > 0 && $preview['complete'] < $preview['rows'] ? 'في سطر ناقص' : null,
        $preview['unconverted'] !== [] ? 'وزن: '.implode('، ', $preview['unconverted']) : null,
        ! $preview['hasWeight'] ? 'وزن الطبخة بعد الطبخ' : null,
    ]));
@endphp
<div class="flex flex-col gap-4">
    <div>
        <p class="ns-num text-4xl font-bold leading-tight text-gray-950 dark:text-white">{{ $kcal !== null ? number_format($kcal) : '—' }}
            <span class="text-base font-medium text-gray-600 dark:text-gray-400">سعرة</span></p>
        @if ($was !== null && $kcal !== null && round($was) !== round($kcal))
            <p class="text-sm text-gray-600 dark:text-gray-400">كانت <span class="ns-num">{{ number_format($was) }}</span></p>
        @endif
    </div>

    @if ($todo || $preview['impossible'])
        <div class="rounded-lg bg-danger-50 px-3 py-2 text-sm font-semibold leading-6 text-danger-800 dark:bg-danger-400/10 dark:text-danger-200">
            @if ($todo)<p>ناقص: {{ implode('، ', $todo) }}</p>@endif
            @if ($preview['impossible'])<p>{{ $preview['impossible'] }}. {{ $preview['preparation'] ? 'الغلط بوزن التحضير، مو بهالوجبة: افتحه من «التحضيرات اللي فيها».' : 'راجع الوزن أو العدد.' }}</p>@endif
        </div>
    @endif

    <dl class="grid grid-cols-3 gap-2">
        @foreach ($macros as $code => [$name, $key])
            <div class="rounded-xl border border-gray-200 px-2 py-2 text-center dark:border-white/10">
                <dt class="{{ $key }} text-sm">{{ $name }}</dt>
                <dd class="{{ $key }} ns-num text-lg font-bold">{{ $preview['perServing'][$code] !== null ? number_format($preview['perServing'][$code], 1) : '—' }}</dd>
            </div>
        @endforeach
    </dl>

    @foreach ([$details, $rest] as $n => $list)
        @continue($list === [])
        @if ($n === 1)
            <details class="ns-review-all" wire:ignore.self>
                <summary class="cursor-pointer py-1 text-sm font-bold text-gray-950 dark:text-white">كل القيم</summary>
        @endif
        <dl class="divide-y divide-gray-200 text-sm dark:divide-white/10">
            @foreach ($list as $code => $row)
                <div class="flex flex-wrap items-baseline justify-between gap-x-4 py-2">
                    <dt class="text-gray-700 dark:text-gray-300">{{ $short[$code] ?? $row['name'] }}</dt>
                    <dd class="ns-num font-semibold text-gray-950 dark:text-white">{{ $row['partial'] ? 'على الأقل ' : '' }}{{ $write($row) }}</dd>
                    @if ($row['partial'])
                        <dd class="basis-full text-[0.8125rem] leading-5 text-gray-600 dark:text-gray-400">مو معروفة بمصدرنا لـ: {{ implode('، ', $row['partial']) }}</dd>
                    @endif
                </div>
            @endforeach
        </dl>
        @if ($n === 1)
            </details>
        @endif
    @endforeach
</div>
