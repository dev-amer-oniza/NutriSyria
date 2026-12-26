{{--
    In the bar of the save buttons, always in sight: the four numbers of what is sold as typed now, or
    what still stops them. $action: the bar's place for it (ShowsRecipeNumbers::totals).
--}}
@php
    use App\Filament\Support\NutrientColumns;
    use App\Support\Amount;

    $page = $action->getLivewire();
    $preview = $page->preview();
    $blocker = $page->recipeBegun() ? $preview->blocker(kept: $page->review()?->status === \App\Enums\NutritionApprovalStatus::Approved) : null;
@endphp
<div class="ns-totals" role="status">
    @if ($blocker)
        <p class="ns-totals__stop">{{ $blocker }}</p>
    @endif
    @if ($preview->breakdown)
        <p class="ns-totals__values">
            @foreach (NutrientColumns::MACROS as $code => [$name, , $key])
                <span class="{{ $key }}">{{ $code === 'energy_kcal' ? '' : $name.' ' }}<b class="ns-num" dir="ltr">{{ Amount::value($preview->amount($code), $preview->atLeast($code)) }}</b>{{ $code === 'energy_kcal' ? ' سعرة' : '' }}</span>
            @endforeach
        </p>
    @endif
</div>
