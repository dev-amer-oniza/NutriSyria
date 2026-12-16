{{-- The numbers under the hero. Param $stats (HomeController::stats: live, from the catalog cache; empty hides the strip). --}}
@if ($stats)
    <section class="ns-tally" aria-label="NutriSyria بالأرقام">
        <div class="ns-wrap">
            <div class="ns-tally__card">
                @foreach ($stats as $stat)
                    <div class="ns-tally__item ns-tally__item--{{ $stat['tone'] }}">
                        <span class="ns-tally__icon">@include('site.partials.icon', ['name' => $stat['icon']])</span>
                        <p>
                            <b class="ns-num"><span data-count>{{ $stat['n'] }}</span>{{ $stat['suffix'] ?? '' }}</b>
                            <span>{{ $stat['label'] }}</span>
                        </p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>
@endif
