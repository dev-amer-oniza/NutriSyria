@php
    // The unit it is sold by, as the restaurant chose it on the product page.
    $sold = $product?->recipe?->serving_unit ?? \App\Enums\ServingUnit::Plate;
    // Asked for nowhere in the panel: only an old recipe still has the weight before cooking.
    $hasBefore = (bool) array_filter(array_column($result['per_100g_before_cooking'] ?? [], 'amount'), fn ($v) => $v !== null);
    $units = ['g' => 'غ', 'mg' => 'ملغ', 'ug' => 'مكغ', 'kcal' => 'سعرة', 'kJ' => 'كيلوجول'];
@endphp
<x-filament-panels::page>
    @if ($errorMessage)
        <x-filament::section>
            <p class="text-danger-600 dark:text-danger-400 font-bold">{{ $errorMessage }}</p>
        </x-filament::section>
    @elseif ($result)
        <x-filament::section>
            <div class="flex items-center justify-between mb-2">
                <div>
                    <h2 class="text-lg font-bold text-gray-900 dark:text-white">{{ $product->name }}</h2>
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ $product->brand?->name }}</p>
                </div>
                <div class="text-sm text-gray-500 dark:text-gray-400 text-end">
                    <div>وزن المكونات: {{ number_format($result['grams_total'], 1) }} غ</div>
                    <div>بتطلع: {{ \App\Support\Amount::short($result['servings']) }} {{ $sold->getLabel() }}</div>
                </div>
            </div>

            @if ($result['weight_warning'])
                <div class="mt-3 rounded-xl bg-warning-50 dark:bg-warning-500/10 text-warning-800 dark:text-warning-300 px-4 py-3 text-sm">
                    ⚠ {{ $result['weight_warning'] }}
                </div>
            @endif

            @if ($result['unconverted_ingredients'])
                <div class="mt-3 rounded-xl bg-danger-50 dark:bg-danger-500/10 text-danger-800 dark:text-danger-300 px-4 py-3 text-sm">
                    <p class="font-bold">⛔ مكوّنات لم يمكن تحويلها إلى غرام: لم تُحتسب في القيم أدناه، ولا يمكن اعتماد التحليل قبل إصلاحها.</p>
                    <ul class="mt-2 list-disc ps-5 space-y-1">
                        @foreach ($result['unconverted_ingredients'] as $line)
                            <li><span class="font-medium">{{ $line['label'] }}</span>@if ($line['problem']): {{ $line['problem'] }}@endif</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($result['filled_value_count'])
                <div class="mt-3 rounded-xl bg-info-50 dark:bg-info-500/10 text-info-800 dark:text-info-300 px-4 py-3 text-sm">
                    ℹ {{ $result['filled_value_count'] }} قيمة لم يذكرها المصدر المختار لمكوّنها، فأُكملت من مصدر آخر معتمد لنفس الغذاء والشكل، أو حُسبت السعرات من البروتين والدهون والكربوهيدرات. التفاصيل تحت كل مغذٍّ.
                </div>
            @endif

            @unless ($result['has_weight_after_cooking'])
                <div class="mt-3 rounded-xl bg-gray-100 dark:bg-white/5 text-gray-600 dark:text-gray-300 px-4 py-3 text-sm">
                    أدخل «{{ \App\Services\Nutrition\RecipeAnalysisService::FINAL_WEIGHT }}» في الوصفة لتتمكن من اعتماد هذا التحليل كقيمة رسمية.
                </div>
            @endunless
        </x-filament::section>

        <x-filament::section heading="القيم الغذائية" class="mt-6">
            <div class="overflow-x-auto" tabindex="0" role="region" aria-label="القيم الغذائية">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-start border-b border-gray-200 dark:border-white/10">
                            <th class="py-2 pe-4">المغذي</th>
                            <th class="py-2 px-3">الإجمالي</th>
                            @if ($hasBefore)
                                <th class="py-2 px-3">لكل 100 غ قبل الطبخ</th>
                            @endif
                            <th class="py-2 px-3 font-bold text-success-700 dark:text-success-400">لكل 100 غ <span class="block text-xs font-normal">الرسمي</span></th>
                            <th class="py-2 px-3">لكل {{ $sold->getLabel() }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($result['totals'] as $nutrientId => $row)
                            @php
                                $before = $result['per_100g_before_cooking'][$nutrientId]['amount'] ?? null;
                                $after = $result['per_100g_after_cooking'][$nutrientId]['amount'] ?? null;
                                $perServing = $result['per_serving'][$nutrientId]['amount'] ?? null;
                                $unit = $units[$row['nutrient']['unit']] ?? $row['nutrient']['unit'];
                            @endphp
                            <tr class="border-b border-gray-100 dark:border-white/5">
                                <td class="py-2 pe-4">
                                    <span class="font-medium text-gray-900 dark:text-white">{{ $row['nutrient']['name_ar'] }}</span>
                                    @if ($row['missing_from'])
                                        <div class="text-xs text-warning-700 dark:text-warning-400">
                                            ⚠ ناقص من: {{ implode('، ', array_unique($row['missing_from'])) }}
                                        </div>
                                    @endif
                                    @if ($row['borrowed'] ?? [])
                                        <div class="text-xs text-info-700 dark:text-info-400">
                                            ↺ مستعار: @foreach ($row['borrowed'] as $label => $source){{ $label }} ({{ $source }})@unless ($loop->last)، @endunless@endforeach
                                        </div>
                                    @endif
                                    @if ($row['computed'] ?? [])
                                        <div class="text-xs text-info-700 dark:text-info-400">
                                            ≈ محسوب من البروتين والدهون والكربوهيدرات: {{ implode('، ', $row['computed']) }}
                                        </div>
                                    @endif
                                </td>
                                <td class="py-2 px-3 text-gray-700 dark:text-gray-200">
                                    {{ $row['amount'] !== null ? number_format($row['amount'], 2).' '.$unit : '—' }}
                                </td>
                                @if ($hasBefore)
                                    <td class="py-2 px-3 text-gray-500 dark:text-gray-400">
                                        {{ $before !== null ? number_format($before, 2) : '—' }}
                                    </td>
                                @endif
                                <td class="py-2 px-3 font-bold text-gray-900 dark:text-white">
                                    {{ $after !== null ? number_format($after, 2) : '—' }}
                                </td>
                                <td class="py-2 px-3 text-gray-500 dark:text-gray-400">
                                    {{ $perServing !== null ? number_format($perServing, 2) : '—' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($result['can_save_official_value'] && $this->hasOpenNotes())
                <p class="mt-6 text-sm text-danger-600 dark:text-danger-400">
                    على هذا المنتج ملاحظة مفتوحة (في الأسفل): يُعتمد التحليل بعد أن يعدّل صاحب البراند، أو بعد إغلاق الملاحظة.
                </p>
            @elseif ($result['can_save_official_value'] && $this->canApprove() && $this->product->allergens === null)
                <p class="mt-6 text-sm text-danger-600 dark:text-danger-400">
                    ناقصة: مسبّبات الحساسية. <x-filament::link :href="$this->backLink()['url']">افتح صفحة الوجبة</x-filament::link>، اخترها واحفظ، وبعدها بتنعتمد.
                </p>
            @elseif ($result['can_save_official_value'] && $this->canApprove())
                <div class="mt-6">
                    <x-filament::button wire:click="approveAnalysis" icon="heroicon-o-check-badge">
                        اعتماد هذا التحليل كقيمة رسمية
                    </x-filament::button>
                </div>
            @elseif ($result['can_save_official_value'])
                <p class="mt-6 text-sm text-gray-500 dark:text-gray-400">
                    التحليل جاهز. يعتمده {{ $this->approvedByText() }} كقيمة رسمية بعد مراجعته.
                </p>
            @endif
        </x-filament::section>
    @endif

    {{-- The brand's preparations used here (كريمة تمر): what is in each, per 100 g. --}}
    @php($preparations = $result ? $this->preparations() : [])
    @if ($preparations)
        <x-filament::section heading="تحضيرات خاصة بالعميل" icon="heroicon-o-beaker" class="mt-6"
            description="ما في كل 100 غ منه.">
            <div class="flex flex-col gap-4">
                @foreach ($preparations as $prep)
                    <div class="rounded-xl border border-gray-200 dark:border-white/10 p-4">
                        <div class="font-bold text-gray-950 dark:text-white">{{ $prep['name'] }} <span class="text-sm font-normal text-gray-500">(تحضير خاص)</span></div>
                        <dl class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4">
                            @foreach (['energy_kcal' => ['الطاقة', 'سعرة'], 'protein_g' => ['البروتين', 'غ'], 'fat_g' => ['الدهون', 'غ'], 'carbohydrate_g' => ['الكربوهيدرات', 'غ']] as $code => [$label, $unit])
                                <div class="rounded-lg bg-gray-50 dark:bg-white/5 px-3 py-2">
                                    <dt class="text-xs text-gray-500">{{ $label }}</dt>
                                    <dd class="font-bold tabular-nums text-gray-950 dark:text-white">{{ $prep['per100g'][$code] !== null ? number_format($prep['per100g'][$code], 1) : '—' }} <span class="text-xs font-normal text-gray-500">{{ $unit }}</span></dd>
                                </div>
                            @endforeach
                        </dl>
                        @if ($prep['unconverted'])
                            <p class="mt-2 text-sm text-danger-600">⚠ لم يُحسب: {{ implode('، ', $prep['unconverted']) }}</p>
                        @endif
                    </div>
                @endforeach
            </div>
        </x-filament::section>
    @endif

    {{-- The platform kitchen is approved by the admin with no review (the owner's decisions). --}}
    @if ($product && ! $product->isPlatform())
        <x-filament::section heading="ملاحظات المراجعة" icon="heroicon-o-chat-bubble-left-right">
            @livewire(\App\Livewire\ReviewNotesPanel::class, ['productId' => $product->id], key('review-notes-'.$product->id))
        </x-filament::section>
    @endif
</x-filament-panels::page>
