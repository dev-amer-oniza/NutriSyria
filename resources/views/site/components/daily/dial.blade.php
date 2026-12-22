{{--
    The dial: what is left of the chosen value, one arc for each meal, and four tiles that choose the
    value. Pressing an arc shows that meal in the middle. The page's Alpine `day` draws the arcs
    and keeps the numbers as amounts change. Param $day (DayLog).
--}}
@php
    $tiles = [['energy_kcal', 'سعرات', 'سعرة', 'kcal'], ['protein_g', 'بروتين', 'غ', 'protein'], ['carbohydrate_g', 'كربوهيدرات', 'غ', 'carbs'], ['fat_g', 'دهون', 'غ', 'fat']];
    $over = $day->over() > 0;
@endphp
@if ($day->needs !== null)
    <section class="ns-day__card ns-dial" aria-label="باقيلك من احتياجك">
        <div class="ns-dial__ring">
            <svg viewBox="0 0 240 240" aria-hidden="true">
                <circle cx="120" cy="120" r="104"/>
                @foreach (\App\Enums\MealType::cases() as $t)
                    <circle class="ns-dial__arc" cx="120" cy="120" r="104" pathLength="100" stroke-dasharray="0 200"
                            :class="part === '{{ $t->value }}' && 'is-on'" :style="arc('{{ $t->value }}')"
                            @click="part = part === '{{ $t->value }}' ? null : '{{ $t->value }}'"/>
                @endforeach
            </svg>
            <p class="ns-dial__mid" aria-live="polite">
                <span x-text="middle.title">{{ $over ? 'زدت' : 'باقيلك' }}</span>
                <b class="ns-num" x-text="format(shown)">{{ number_format($over ? $day->over() : $day->left()) }}</b>
                <span x-text="middle.unit">سعرة</span>
            </p>
        </div>
        <div class="ns-dial__tiles" role="group" aria-label="شو بدك تشوف بالدائرة">
            @foreach ($tiles as [$code, $name, $unit, $key])
                <button class="ns-dial__tile ns-dial__tile--{{ $key }}" type="button" @click="show = '{{ $code }}'; part = null" :aria-pressed="show === '{{ $code }}'">
                    <span>{{ $name }}</span>
                    <b class="ns-num" x-text="format(total('{{ $code }}'))">{{ number_format($day->eaten[$code]) }}</b>
                    <small>من <span class="ns-num">{{ number_format(round($day->needs[$code])) }}</span>{{ $unit === 'غ' ? ' غ' : '' }}</small>
                    <i><i style="width: {{ $day->percent($code) }}%" :style="{ width: Math.min(100, total('{{ $code }}') / state.needs.{{ $code }} * 100) + '%' }"></i></i>
                </button>
            @endforeach
        </div>
    </section>
@else
    <section class="ns-day__card ns-day__setup">
        <h2>قديش باقيلك اليوم؟</h2>
        <p>كمّل ملفك (العمر والطول والوزن والنشاط والهدف) لنحسب احتياجك ونقلك قديش باقيلك كل يوم.</p>
        <a class="ns-btn ns-btn--primary" href="{{ route('site.criteria') }}">كمّل ملفك</a>
    </section>
@endif
