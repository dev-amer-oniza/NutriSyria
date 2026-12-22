{{-- Meals to log in one press: each row is a submit button of the form around it. Param $rows: list of {meal: MealFacts, amount}. --}}
@foreach ($rows as ['meal' => $meal, 'amount' => $amount])
    <button class="ns-add__row" type="submit" name="amount" value="{{ $amount }}" formaction="{{ route('site.daily.store', $meal->id) }}">
        <span class="ns-food__photo">
            @if ($meal->image)
                <img src="{{ $meal->image }}" alt="" width="52" height="52" loading="lazy">
            @else
                @include('site.partials.icon', ['name' => 'bowl'])
            @endif
        </span>
        <span class="ns-add__text">
            <strong>{{ $meal->name }}</strong>
            <small>{{ $meal->brand }} · @if ($amount !== 1.0 || $meal->servingGrams === null){{ \App\Services\Daily\DailyLog::amountLabel($amount, $meal->servingGrams === null, $meal->servingUnit) }} · @endif<b class="ns-num">{{ number_format(round(($meal->nutrients['energy_kcal'] ?? 0) * $amount)) }}</b> سعرة</small>
        </span>
        <span class="ns-day__round" aria-hidden="true">@include('site.partials.icon', ['name' => 'plus'])</span>
    </button>
@endforeach
