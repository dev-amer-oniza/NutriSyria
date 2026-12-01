{{--
    How the day's calories were reached, one step a line (CriteriaCalculator::energy).
    Param $energy: bmr, factor, base, exercise, tdee, pal, unusual, adjustment, floored, held.
--}}
@php($n = fn ($v) => '<span class="ns-num">'.number_format(abs($v)).'</span>')
<ol class="ns-energy-steps">
    <li><span>جسمك وإنت مرتاح <small>(معادلة Mifflin-St Jeor)</small></span> <b>{!! $n($energy['bmr']) !!}</b></li>
    <li><span>مع حركة يومك بلا رياضة (× <span class="ns-num">{{ rtrim(rtrim(number_format($energy['factor'], 3), '0'), '.') }}</span>)</span> <b>{!! $n($energy['base']) !!}</b></li>
    @if ($energy['exercise'] > 0)
        <li><span>رياضتك، موزّعة على أيام الأسبوع</span> <b dir="ltr">+ {!! $n($energy['exercise']) !!}</b></li>
    @endif
    <li class="ns-energy-steps__total"><span>احتياجك لتحافظ على وزنك</span> <b>{!! $n($energy['tdee']) !!}</b></li>
    @if ($energy['adjustment'] !== 0)
        <li><span>{{ $energy['adjustment'] < 0 ? 'ناقص منشان تنزّل وزنك' : 'زيادة منشان تزيد وزنك (رقم اخترناه نحنا)' }}</span>
            <b dir="ltr">{{ $energy['adjustment'] < 0 ? '−' : '+' }} {!! $n($energy['adjustment']) !!}</b></li>
    @endif
</ol>
@if ($energy['floored'])
    <p class="ns-energy-steps__note">ما نزّلنا تحت الحد الآمن (<span class="ns-num">{{ number_format($energy['tdee'] + $energy['adjustment']) }}</span> سعرة)، فالتنزيل رح يكون أبطأ.</p>
@elseif ($energy['held'])
    <p class="ns-energy-steps__note">احتياجك قريب من الحد الآمن، فما نقّصنا منه. لتنزّل وزنك: زيد حركتك، أو استشير أخصائي تغذية.</p>
@endif
@if ($energy['unusual'])
    <p class="ns-energy-steps__note">الرقم مو معتاد لنشاطك (<span class="ns-num">{{ $energy['pal'] }}</span> ضعف احتياجك وإنت مرتاح). راجع أجوبتك عن يومك ورياضتك.</p>
@endif
