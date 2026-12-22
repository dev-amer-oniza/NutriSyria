{{--
    "شو هدفك؟": the three goals, and what the pressed one makes of the day against what it is now,
    before it is saved. The weight to head for is optional and changes no number. Params $goals
    (ProfileView::goals), $profile, $weight. Alpine `goal`.
--}}
@php
    use App\Enums\Goal;

    $names = [Goal::Lose->value => 'نزّل وزني', Goal::Maintain->value => 'حافظ عليه', Goal::Gain->value => 'زيد وزني'];
    $macros = ['protein' => ['بروتين', 'is-protein'], 'carbs' => ['كربوهيدرات', 'is-carbs'], 'fat' => ['دهون', 'is-fat']];
    $saved = $profile->goal->value;
    $day = $goals[$saved];
@endphp
<section class="ns-day__card" aria-labelledby="goal-title" x-data="goal(@js(['goals' => $goals, 'saved' => $saved, 'aim' => $weight->goal]))">
    <h2 id="goal-title">شو هدفك؟</h2>
    <form method="post" action="{{ route('site.profile.goal') }}" data-swap>
        @csrf
        <div class="ns-goal__picks" role="radiogroup" aria-labelledby="goal-title">
            @foreach ($names as $key => $name)
                <label>
                    <input class="ns-type__radio" type="radio" name="goal" value="{{ $key }}" x-model="pick" @checked($key === $saved)>
                    <span>@include('site.partials.activity-icon', ['name' => Goal::from($key)->icon()]){{ $name }}</span>
                </label>
            @endforeach
        </div>

        <p class="ns-prof__mute" x-text="same ? 'احتياجك باليوم' : 'بيصير احتياجك باليوم'">احتياجك باليوم</p>
        <p class="ns-goal__kcal"><b class="ns-num" x-text="format(shown)">{{ number_format($day['kcal']) }}</b> سعرة</p>
        <div class="ns-goal__split" aria-hidden="true">
            @foreach ($macros as $key => [$name, $class])
                <i class="{{ $class }}" style="flex-grow: {{ $day['shares'][$key] }}" :style="`flex-grow: ${day.shares.{{ $key }}}`"></i>
            @endforeach
        </div>
        <dl class="ns-goal__key">
            @foreach ($macros as $key => [$name, $class])
                <div class="{{ $class }}"><dt>{{ $name }}</dt><dd><span class="ns-num" x-text="format(day.grams.{{ $key }})">{{ number_format($day['grams'][$key]) }}</span> غ</dd></div>
            @endforeach
        </dl>

        <p class="ns-goal__change" role="status" x-show="! same" x-cloak>
            <span>من <b class="ns-num" x-text="format(goals[saved].kcal)"></b> لـ <b class="ns-num" x-text="format(day.kcal)"></b></span>
            <span x-show="change === 0">نفس السعرات</span>
            <span x-show="change !== 0"><span x-text="change > 0 ? 'زيادة' : 'نقصان'"></span> <b class="ns-num" x-text="format(Math.abs(change))"></b> سعرة باليوم</span>
        </p>

        @foreach ($goals as $key => $goal)
            @foreach ($goal['notes'] as $note)
                <p class="ns-eat__warn ns-goal__note" x-show="pick === '{{ $key }}'" @if ($key !== $saved) x-cloak @endif>@include('site.partials.icon', ['name' => 'alert'])<span>{{ $note }}</span></p>
            @endforeach
        @endforeach

        <div class="ns-goal__aim" x-show="day.weights" x-cloak>
            <span><b>لأي وزن بدك توصل؟</b><small>اختياري، وما بيغيّر احتياجك</small></span>
            <button class="ns-day__soft" type="button" x-show="aim === null" @click="start()" x-ref="start">حدّد وزن</button>
            <span class="ns-goal__set" x-show="aim !== null">
                <button class="ns-day__round" type="button" @click="move(0.5)" :disabled="! day.weights || aim >= day.weights.high" x-ref="more" aria-label="زيد نص كيلو">@include('site.partials.icon', ['name' => 'plus'])</button>
                <span aria-live="polite"><b class="ns-num" x-text="aim"></b> كغ</span>
                <button class="ns-day__round" type="button" @click="move(-0.5)" :disabled="! day.weights || aim <= day.weights.low" aria-label="نقّص نص كيلو">@include('site.partials.icon', ['name' => 'minus'])</button>
                <button class="ns-eat__link" type="button" @click="clear()">شيله</button>
            </span>
            <input type="hidden" name="goal_weight_kg" value="{{ $weight->goal }}" :value="aim ?? ''">
        </div>

        <p class="ns-field__error" role="alert" x-show="problem" x-text="problem" x-cloak></p>
        <button class="ns-prog__go ns-prof__go" type="submit" x-show="dirty" x-cloak x-text="same ? 'احفظ وزن الهدف' : 'اعتمد هالهدف'">احفظ</button>
        <noscript><button class="ns-prog__go ns-prof__go" type="submit">اعتمد هالهدف</button></noscript>
    </form>
</section>
