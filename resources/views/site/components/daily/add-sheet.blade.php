{{--
    "شو أكلت؟": logging without leaving the day (docs/design/yawmi.html). The meal, a search among
    the restaurants and brands (rows from site.daily.search as it is typed), and before one is
    typed what they ate last; one press logs a row, and the plate opens on it to change the amount.
    Opened by the page's Alpine `add(type)`; the meal is its `askType`.
    Params $day (DayLog), $recent (UsualMeals).
--}}
@php
    $date = $day->date->toDateString();
    $newest = $recent ? [] : app(\App\Services\Daily\DailyView::class)->search(limit: 4)['found'];
@endphp
<dialog class="ns-add" id="add-sheet" aria-labelledby="add-title" @click.self="$el.close()" @close="text = found = ''"
        x-data="finder(@js(route('site.daily.search', absolute: false)))">
    <div class="ns-add__in">
        <div class="ns-add__head">
            <h2 id="add-title">شو أكلت؟</h2>
            @unless ($day->isToday)
                <span>{{ \App\Support\Site\SyrianDate::near($day->date, \App\Services\Daily\DailyLog::now()) }}</span>
            @endunless
            <button class="ns-day__round" type="button" @click="$root.close()" aria-label="إغلاق">@include('site.partials.icon', ['name' => 'close'])</button>
        </div>

        <div class="ns-add__types" role="radiogroup" aria-label="أي وجبة">
            @foreach (\App\Enums\MealType::cases() as $t)
                <label><input class="ns-sr" type="radio" form="add-form" name="meal_type" value="{{ $t->value }}" x-model="askType"><span>{{ $t->label() }}</span></label>
            @endforeach
        </div>

        <label class="ns-add__find">
            @include('site.partials.icon', ['name' => 'search'])
            <input type="search" x-model="text" @input="find()" @keydown.enter.prevent maxlength="60" autocomplete="off" enterkeyhint="search"
                   placeholder="دوّر عند المطاعم والبراندات" aria-label="دوّر على أكلة أو مطعم أو براند">
        </label>

        <form id="add-form" method="post" action="{{ route('site.daily') }}" data-swap>
            @csrf
            <input type="hidden" name="day" value="{{ $date }}">

            <div x-show="! text.trim()">
                @if ($recent || $newest)
                    <h3>{{ $recent ? 'أكلاتك الأخيرة' : 'من المطاعم والبراندات' }}</h3>
                    @include('site.components.daily.rows', ['rows' => $recent ?: $newest])
                @else
                    <p class="ns-add__none">لسا ما في أكلات عند المطاعم والبراندات.</p>
                @endif
            </div>
            <div class="ns-add__found" x-show="text.trim()" x-html="found" :class="waiting && 'is-waiting'" aria-live="polite" x-cloak></div>
        </form>

        <div class="ns-add__more">
            <a href="{{ route('site.daily.add', $date) }}" :href="'{{ route('site.daily.add', $date) }}?meal=' + askType">كل المطاعم والبراندات</a>
            <button type="button" @click="$root.close(); $refs.askName.value = text.trim(); sheet = 'request'">أكلت شي مو موجود؟</button>
        </div>
    </div>
</dialog>
