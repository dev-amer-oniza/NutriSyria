{{-- "حدودك باليوم", and one tap away how every number was reached. Params $limits, $steps (ProfileView), $sheet. --}}
@php
    $basis = fn (string $key) => $sheet->get($key)?->basis;
    $sport = $sheet->template['sport'];
@endphp
<section class="ns-day__card" aria-labelledby="limits-title">
    <h2 id="limits-title">حدودك باليوم</h2>
    <ul class="ns-prof__limits">
        @foreach ($limits as $limit)
            <li><span>{{ $limit['name'] }}</span><b>{{ $limit['text'] }}</b>@if ($limit['hint'])<small>{{ $limit['hint'] }}</small>@endif</li>
        @endforeach
    </ul>

    <details class="ns-prof__how">
        <summary>كيف حسبناها؟</summary>
        <ul class="ns-prof__sum">
            @foreach ($steps as $i => $step)
                <li><span>{{ $step['name'] }}<small>{{ $step['hint'] }}</small></span>
                    <b class="ns-num" dir="ltr">{{ $i && $step['kcal'] > 0 ? '+' : '' }}{{ $step['kcal'] < 0 ? '−' : '' }}{{ number_format(abs($step['kcal'])) }}</b></li>
            @endforeach
            <li class="is-total"><span>احتياجك</span><b class="ns-num">{{ number_format($sheet->get('energy_kcal')->value) }}</b></li>
        </ul>
        <p>توزيعك: <b>{{ $sheet->template['label'] }}</b>. البروتين: {{ $basis('protein_g') }}. الدهون: {{ $basis('fat_g') }}. الكربوهيدرات: {{ $basis('carbohydrate_g') }}.</p>
        @if ($sport)
            <p>تمرينك {{ $sport['label'] }}، وبيناسبه <span class="ns-num">{{ $sport['range'][0] }}</span> لـ <span class="ns-num">{{ $sport['range'][1] }}</span> غ كربوهيدرات لكل كيلو من وزنك، وحصتك <span class="ns-num">{{ $sport['per_kg'] }}</span>.@if ($sport['short']) سعرات هدفك ما بتسمح بأكتر، فخفّفنا الدهون لأقل حد. لتمرين قوي، استشير أخصائي.@endif</p>
        @endif
        <p>الألياف: {{ $basis('fiber_g') }}. الملح: حد منظمة الصحة العالمية. الدهون المشبعة: {{ $basis('fat_sat_g') }}. السكريات: {{ $basis('sugars_g') }}.</p>
        <a class="ns-eat__link" href="{{ route('site.sources') }}">المصادر كاملة</a>
    </details>
</section>
