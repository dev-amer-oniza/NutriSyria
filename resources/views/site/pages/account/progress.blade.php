@extends('site.layouts.track')

@section('title', 'متابعتي: تقدّمي')

{{--
    "تقدّمي" (ProgressView), as designed in docs/design/yawmi.html: the week's mean, a bar a day
    against what that day needed, the pressed day's numbers under them, and the weighings.
    Alpine `progress` changes the nutrient and the day; without it the calories and one day show.
--}}
@php
    use App\Data\Daily\Progress;
    use App\Support\Site\SyrianDate;

    $values = [
        'energy_kcal' => ['name' => 'سعرات', 'unit' => 'سعرة', 'colour' => 'var(--leaf)'],
        'protein_g' => ['name' => 'بروتين', 'unit' => 'غ بروتين', 'colour' => 'var(--pine)'],
        'carbohydrate_g' => ['name' => 'كربوهيدرات', 'unit' => 'غ كربوهيدرات', 'colour' => 'var(--wheat)'],
        'fat_g' => ['name' => 'دهون', 'unit' => 'غ دهون', 'colour' => 'var(--terracotta)'],
    ];
    $n = fn (float $x) => number_format(round($x));
    $kg = fn (float $x) => rtrim(rtrim(number_format($x, 1), '0'), '.');
    $mean = $progress->mean();
    $days = $progress->days;

    // The bars' heights: every value on its own scale, with room over the need's line.
    $tops = $bars = [];
    foreach ($values as $code => $_) {
        $tops[$code] = max(1, ...array_map(fn ($d) => max(($d['needs'][$code] ?? 0) * 1.12, $d['eaten'][$code] ?? 0), $days));
        foreach ($days as $i => $d) {
            $bars[$code][$i] = [
                'height' => $d['eaten'] ? round($d['eaten'][$code] / $tops[$code] * 100, 1) : ($d['future'] ? 2 : 12),
                'line' => $d['needs'] ? round($d['needs'][$code] / $tops[$code] * 100, 1) : null,
                'label' => SyrianDate::long($d['date']).match (true) {
                    $d['eaten'] !== null => '، '.$n($d['eaten'][$code]).' '.$values[$code]['unit'].($d['needs'] ? ' من '.$n($d['needs'][$code]) : ''),
                    $d['future'] => '',
                    default => '، ما سجّلت',
                },
            ];
        }
    }

    // Opens on today, else on the week's last day with something recorded.
    $open = 6;
    foreach ($days as $i => $d) {
        if ($d['today'] || (! $progress->thisWeek && $d['eaten'])) {
            $open = $i;
        }
    }
    $recorded = $progress->recorded();
    $title = match (true) {
        $progress->thisWeek => 'هالأسبوع',
        $days[0]['date']->addDays(14)->greaterThan(\App\Services\Daily\DailyLog::now()) => 'الأسبوع الماضي',
        default => SyrianDate::range($days[0]['date'], $days[6]['date']),
    };
@endphp

@section('track')
    <h1 class="ns-day__date ns-prog__title">تقدّمي</h1>
    <div class="ns-prog">
        @if ($progress->starting())
            <section class="ns-day__card" aria-labelledby="week-title">
                <h2 id="week-title">معدّلك بيطلع بعد 3 أيام</h2>
                <p class="ns-prog__mute">
                    @switch($recorded)
                        @case(0) سجّل شو بتاكل 3 أيام، لتعرف كيف عم يكون أكلك. @break
                        @case(1) سجّلت يوم، باقي يومين لتعرف كيف عم يكون أكلك. @break
                        @case(2) سجّلت يومين، باقي يوم لتعرف كيف عم يكون أكلك. @break
                        @default خلّصت 3 أيام. معدّلك بيطلع بس يكمل اليوم الثالث، وما فيه أكلة ناطرة تنحسب.
                    @endswitch
                </p>
                <ol class="ns-prog__steps">
                    @foreach (['اليوم الأول', 'اليوم الثاني', 'اليوم الثالث'] as $i => $step)
                        <li @class(['is-done' => $i < $recorded])><i class="ns-num" aria-hidden="true">{{ $i < $recorded ? '✓' : $i + 1 }}</i>{{ $step }}@if ($i < $recorded)<span class="ns-sr">، مسجّل</span>@endif</li>
                    @endforeach
                </ol>
                <a class="ns-prog__go" href="{{ route('site.daily', ['sheet' => 'add']) }}">سجّل الأكلة</a>
            </section>
        @else
            <section class="ns-day__card" aria-labelledby="week-title" x-data="progress(@js($bars), {{ $open }})">
                <div class="ns-prog__head">
                    <h2 id="week-title">{{ $title }}</h2>
                    <div>
                        @if ($progress->previousWeek)
                            <a class="ns-day__go" rel="prev" href="{{ route('site.progress', ['date' => $progress->previousWeek->toDateString()]) }}" aria-label="الأسبوع اللي قبله" title="الأسبوع اللي قبله">@include('site.partials.icon', ['name' => 'back'])</a>
                        @endif
                        @if ($progress->nextWeek)
                            <a class="ns-day__go" rel="next" href="{{ route('site.progress', ['date' => $progress->nextWeek->toDateString()]) }}" aria-label="الأسبوع اللي بعده" title="الأسبوع اللي بعده">@include('site.partials.icon', ['name' => 'arrow'])</a>
                        @endif
                    </div>
                </div>

                <div class="ns-prog__mean">
                    @if ($mean)
                        <p>معدّلك باليوم</p>
                        @foreach ($values as $code => $v)
                            <div x-show="show === '{{ $code }}'" @unless ($loop->first) x-cloak @endunless>
                                <b class="ns-num">{{ $n($mean[$code]['eaten']) }}</b> {{ $v['unit'] }}
                                <p>من <span class="ns-num">{{ count($progress->meanDays()) }}</span> أيام مسجّلة@if ($mean[$code]['need'] !== null) · احتياجك <span class="ns-num">{{ $n($mean[$code]['need']) }}</span>@endif</p>
                            </div>
                        @endforeach
                    @else
                        <p>معدّل الأسبوع بيطلع من 3 أيام كاملة مسجّلة أو أكتر.</p>
                    @endif
                </div>

                <div class="ns-prog__pills" role="group" aria-label="شو بدك تشوف">
                    @foreach ($values as $code => $v)
                        <button type="button" @click="show = '{{ $code }}'" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" :aria-pressed="show === '{{ $code }}'">{{ $v['name'] }}</button>
                    @endforeach
                </div>

                @if ($days[0]['needs'])
                    <p class="ns-prog__legend"><i aria-hidden="true"></i>احتياجك</p>
                @endif
                <div class="ns-prog__chart" style="--c: var(--leaf)" :style="{ '--c': @js(array_map(fn ($v) => $v['colour'], $values))[show] }">
                    @foreach ($days as $i => $d)
                        @php($bar = $bars['energy_kcal'][$i])
                        <button type="button" @class(['ns-prog__day', 'is-empty' => ! $d['eaten']]) @disabled($d['future']) @click="day = {{ $i }}"
                                aria-pressed="{{ $i === $open ? 'true' : 'false' }}" :aria-pressed="day === {{ $i }}"
                                aria-label="{{ $bar['label'] }}" :aria-label="bars[show][{{ $i }}].label">
                            <span class="ns-prog__bar">
                                <i style="height: {{ $bar['height'] }}%" :style="{ height: bars[show][{{ $i }}].height + '%' }"></i>
                                @if ($bar['line'] !== null)
                                    <span style="bottom: {{ $bar['line'] }}%" :style="{ bottom: bars[show][{{ $i }}].line + '%' }"></span>
                                @endif
                            </span>
                            <span aria-hidden="true">{{ SyrianDate::shortDay($d['date']) }}</span>
                        </button>
                    @endforeach
                </div>

                <div class="ns-prog__detail" aria-live="polite">
                    @foreach ($days as $i => $d)
                        @continue($d['future'])
                        <div x-show="day === {{ $i }}" @unless ($i === $open) x-cloak @endunless>
                            <h3>{{ SyrianDate::long($d['date']) }}{{ $d['today'] ? '، لسا ما خلص' : '' }}</h3>
                            @if ($d['eaten'])
                                @if ($d['waiting'])
                                    <p>في أكلة لسا مو محسوبة، فما دخل هاليوم بالمعدّل.</p>
                                @endif
                                <dl class="ns-prog__key">
                                    @foreach ($values as $code => $v)
                                        <div><dt>{{ $v['name'] }}</dt><dd><b class="ns-num">{{ $n($d['eaten'][$code]) }}</b>@if ($d['needs'])<small>من <span class="ns-num">{{ $n($d['needs'][$code]) }}</span></small>@endif</dd></div>
                                    @endforeach
                                </dl>
                            @else
                                <p>{{ $d['today'] ? 'لسا ما سجّلت شي اليوم.' : 'ما سجّلت شي هاليوم، فما دخل بالمعدّل.' }}</p>
                            @endif
                            <a class="ns-day__soft ns-prog__wide" href="{{ route('site.daily', $d['today'] ? [] : ['date' => $d['date']->toDateString()]) }}">افتح هاليوم</a>
                        </div>
                    @endforeach
                </div>
                @if ($progress->guessed)
                    <p class="ns-prog__note">في أيام هون قبل ما نبدأ نحفظ احتياجك يوم بيوم، فقارنّاها بأقرب احتياج محفوظ.</p>
                @endif
            </section>
        @endif

        <section class="ns-day__card" aria-labelledby="way-title">
            <h2 id="way-title">{{ $weight->goal !== null ? 'طريقك لوزنك' : 'وزنك' }}</h2>
            @if (count($progress->weights) > 1)
                @include('site.components.daily.way')
            @elseif ($progress->weights)
                <p class="ns-way__text">أول وزنة <b class="ns-num">{{ $kg($progress->weights[0]->weight_kg) }}</b> كغ</p>
                <p class="ns-prog__mute">أوزن حالك بعد أسبوع، وبيبيّن الفرق هون.</p>
            @else
                <p class="ns-prog__mute">لسا ما سجّلت وزنك. سجّله مرة بالأسبوع، وبيبيّن الفرق هون.</p>
            @endif

            @if (count($progress->weights) > 1)
                @php($rows = array_map(fn ($w, $before) => ['w' => $w, 'move' => $before ? round($w->weight_kg - $before->weight_kg, 1) : 0.0], $progress->weights, [...array_slice($progress->weights, 1), null]))
                @foreach (array_filter([array_slice($rows, 0, 4), array_slice($rows, 4)]) as $part)
                    @if (! $loop->first)
                        <details class="ns-prog__more"><summary>كل الوزنات</summary>
                    @endif
                    <ul class="ns-prog__weights">
                        @foreach ($part as $r)
                            <li><span>{{ SyrianDate::day($r['w']->weighed_on) }}</span><span><b class="ns-num">{{ $kg($r['w']->weight_kg) }}</b> كغ@if ($r['move'] != 0) <small>{{ $r['move'] < 0 ? 'نزلت' : 'زدت' }} <span class="ns-num">{{ $kg(abs($r['move'])) }}</span></small>@endif</span></li>
                        @endforeach
                    </ul>
                    @if (! $loop->first)
                        </details>
                    @endif
                @endforeach
                <p class="ns-prog__note">الوزن بيطلع وبينزل شوي من يوم ليوم، وهاد طبيعي. المهم وين رايح مع الأسابيع.</p>
            @endif
            <a class="ns-day__soft ns-prog__wide" href="{{ route('site.daily', ['sheet' => 'weight']) }}">سجّل وزن اليوم</a>
        </section>
    </div>
@endsection
