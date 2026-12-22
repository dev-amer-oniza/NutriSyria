{{-- How the weight moved, and the way to the goal weight if one is set. Param $weight (WeightCard). --}}
@php
    $kg = fn (float $n) => rtrim(rtrim(number_format($n, 1), '0'), '.');
    $at = $weight->goal !== null ? $weight->percent() : null;
    $weeks = $weight->changeWeeks.' '.($weight->changeWeeks <= 10 ? 'أسابيع' : 'أسبوع');
@endphp
<p class="ns-way__text">
    @if ($weight->goal !== null)
        @if ($weight->left() <= 0)
            وصلت لهدفك
        @else
            @if ($weight->done() > 0)
                {{ $weight->goal < $weight->start ? 'نزلت' : 'زدت' }} <b class="ns-num">{{ $kg($weight->done()) }}</b> كغ،
            @endif
            باقيلك <b class="ns-num">{{ $kg($weight->left()) }}</b> كغ
        @endif
    @elseif ($weight->change !== null)
        @if ($weight->change == 0)
            ثابت
        @else
            {{ $weight->change < 0 ? 'نزلت' : 'زدت' }} <b class="ns-num">{{ $kg(abs($weight->change)) }}</b> كغ
        @endif
        {{ $weight->changeWeeks === 1 ? 'بأسبوع' : ($weight->changeWeeks === 2 ? 'بأسبوعين' : 'بـ'.$weeks) }}
    @elseif ($weight->daysSince === null)
        سجّله مرة بالأسبوع، ومنحدّث احتياجك عليه لحاله.
    @endif
</p>

@if ($at !== null)
    <div class="ns-way__road" role="img" aria-label="من {{ $kg($weight->start) }} لـ{{ $kg($weight->goal) }} كغ، وصلت {{ $at }}%">
        <i style="width: {{ $at }}%"></i>
        <b style="inset-inline-start: {{ max(14, min(86, $at)) }}%">هلّق <span class="ns-num">{{ $kg($weight->current) }}</span></b>
    </div>
    <p class="ns-way__ends">
        <span>بلّشت <b class="ns-num">{{ $kg($weight->start) }}</b></span>
        <span>هدفك <b class="ns-num">{{ $kg($weight->goal) }}</b> كغ</span>
    </p>
@endif
