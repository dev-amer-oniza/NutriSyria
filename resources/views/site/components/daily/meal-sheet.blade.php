{{--
    One meal of "المطاعم", to pick an amount and log it (FoodView::sheet): its numbers and grade as
    one meal follow the amount, apart from what it leaves of the whole day. Put in the page's dialog
    by the script (Alpine `amounts`); every number comes from the server.
--}}
@php
    $meal = $choice->meal;
    $levels = config('site.fit_levels');
@endphp
<form class="ns-add__in ns-eat__sheet" method="post" action="{{ route('site.daily.store', $meal->id) }}" data-log
      x-data="amounts(@js(['amounts' => $amounts, 'at' => $first, 'need' => $need, 'eaten' => $eaten]))">
    @csrf
    <input type="hidden" name="day" value="{{ $day->toDateString() }}">
    <input type="hidden" name="amount" value="1" :value="now.amount">

    <div class="ns-eat__head">
        <span class="ns-food__photo">
            @if ($meal->image)
                <img src="{{ $meal->image }}" alt="" width="88" height="88">
            @else
                @include('site.partials.icon', ['name' => 'bowl'])
            @endif
        </span>
        <div>
            <h2 id="meal-title">{{ $meal->name }}</h2>
            @if ($meal->brandUrl())
                <a class="ns-eat__link" href="{{ $meal->brandUrl() }}">{{ $meal->brand }}</a>
            @endif
            @if ($meal->price)<p class="ns-eat__price">@include('site.components.price', ['price' => $meal->price, 'unit' => $meal->servingUnit])</p>@endif
        </div>
        <button class="ns-day__round" type="button" @click="$root.closest('dialog').close()" aria-label="إغلاق">@include('site.partials.icon', ['name' => 'close'])</button>
    </div>

    @if ($choice->allergens)
        <p class="ns-eat__warn is-allergen">@include('site.partials.icon', ['name' => 'alert'])<span><b>فيها {{ implode(' و', $choice->allergens) }}، وهاد من حساسيتك.</b> ما مننصحك فيها.</span></p>
    @elseif ($choice->unchecked())
        <p class="ns-eat__warn">@include('site.partials.icon', ['name' => 'alert'])<span>لسا ما تأكدنا من كل مكوّناتها للحساسية. اسأل المطعم قبل ما تاكل.</span></p>
    @endif

    <div class="ns-eat__amount" role="group" aria-label="الكمية">
        <button class="ns-day__round" type="button" @click="at++" :disabled="at === last" aria-label="أكتر">@include('site.partials.icon', ['name' => 'plus'])</button>
        <b aria-live="polite" x-text="now.label"></b>
        <button class="ns-day__round" type="button" @click="at--" :disabled="at === 0" aria-label="أقل">@include('site.partials.icon', ['name' => 'minus'])</button>
    </div>

    <div class="ns-eat__values">
        <span><b class="ns-num" x-text="format(now.values.energy_kcal)"></b> سعرة</span>
        <p class="ns-food__pcf" dir="ltr">
            @foreach ([['P', 'بروتين', 'protein_g', 'protein'], ['C', 'كربوهيدرات', 'carbohydrate_g', 'carbs'], ['F', 'دهون', 'fat_g', 'fat']] as [$letter, $name, $code, $key])
                <span title="{{ $name }}"><i class="is-{{ $key }}" aria-hidden="true">{{ $letter }}</i><span class="ns-sr">{{ $name }}</span> <b class="ns-num" x-text="format(now.values.{{ $code }})"></b></span>
            @endforeach
        </p>
    </div>
    @if ($meal->withBread)
        <p class="ns-eat__bread">الأرقام بلا الخبز اللي بتاكله معها.</p>
    @endif

    @if ($choice->fit && ! $choice->allergens)
        <div class="ns-eat__part">
            <p>كوجبة وحدة
                @foreach ($levels as $level => $label)
                    <span class="ns-grade is-{{ $level }}" x-show="now.level === {{ $level }}">@if ($level === 4)@include('site.partials.icon', ['name' => 'check'])@endif{{ $label }}</span>
                @endforeach
            </p>
            <small x-text="now.why"></small>
            @if ($choice->unchecked())
                <small>هاد عن الكمية بس، مو عن الحساسية.</small>
            @endif
            <button class="ns-eat__link" type="button" x-show="better !== null" @click="at = better">بتصير مناسبة جداً مع <span x-text="amounts[better]?.label"></span></button>
        </div>
    @endif

    @if ($need)
        <div class="ns-eat__part">
            <p>من يومك كله <span><span x-text="left < 0 ? 'بتزيد' : 'بيضلّك'"></span> <b class="ns-num" x-text="format(Math.abs(left))"></b> سعرة</span></p>
            <div class="ns-eat__bar" :class="left < 0 && 'is-over'" aria-hidden="true"><i :style="`width: ${share(eaten)}%`"></i><i :style="`width: ${share(now.values.energy_kcal)}%`"></i></div>
        </div>
    @elseif (! $choice->fit)
        <p class="ns-eat__part"><a class="ns-eat__link" href="{{ route('site.criteria') }}">كمّل ملفك</a> لنقلك إذا بتناسبك وشو بيضلّك من يومك.</p>
    @endif

    <fieldset class="ns-add__types ns-eat__types">
        <legend>{{ $past ? 'أي وجبة '.\App\Support\Site\SyrianDate::near($past, \App\Services\Daily\DailyLog::now()).'؟' : 'أي وجبة؟' }}</legend>
        @foreach (\App\Enums\MealType::cases() as $t)
            <label><input class="ns-sr" type="radio" name="meal_type" value="{{ $t->value }}" required @checked($t === $type)><span>{{ $t->label() }}</span></label>
        @endforeach
    </fieldset>

    <button class="ns-prog__go ns-eat__go" type="submit">أكلتها</button>
    <a class="ns-eat__link ns-eat__all" href="{{ route('site.meals.show', $meal->id) }}">كل التفاصيل والمكوّنات</a>
</form>
