{{--
    The amounts one may choose, with the calories of each ("نص الصحن · 273 سعرة"). Inside an Alpine
    `amount`. Params: $amounts, $kcal (of 1), $per100g, $unit (ServingUnit|null), $chosen (float).
--}}
@php($counted = ! $per100g && $unit?->countable())
<div class="ns-amounts">
    @foreach ($amounts as $a)
        <label class="ns-amount">
            <input type="radio" name="amount" value="{{ $a }}" x-model.number="amount" @checked((float) $chosen === (float) $a)>
            <span class="ns-amount__box">
                @if ($counted)
                    {{-- Pieces are counted: the number itself, not a share of a plate. --}}
                    <span class="ns-amount__count ns-num">{{ (int) $a }}</span>
                @elseif (! $per100g)
                    <span @class(['ns-amount__pie', 'is-more' => $a > 1]) style="--fill: {{ min(100, $a * 100) }}%"></span>
                @endif
                <span class="ns-amount__name">{{ \App\Services\Daily\DailyLog::amountLabel($a, $per100g, $unit) }}</span>
                <span class="ns-amount__kcal"><span class="ns-num">{{ round($kcal * $a) }}</span> سعرة</span>
            </span>
        </label>
    @endforeach
</div>
