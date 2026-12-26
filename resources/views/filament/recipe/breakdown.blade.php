{{--
    «كل مكوّن شو فيه؟»: a row an ingredient with what it gives to one unit sold, moving with every
    amount typed, and their total. A preparation is one row that opens on its foods.
    $preview: App\Data\Nutrition\PreviewedRecipe; $was: the calories it was approved with, or null.
--}}
@php
    use App\Filament\Support\NutrientColumns;
    use App\Services\Nutrition\RecipeDiff;
    use App\Support\Amount;
    use App\Support\SourceNote;

    $columns = NutrientColumns::ALL;
    $codes = array_keys($columns);
    $breakdown = $preview->breakdown;
    // "تين مجفف" says its form already.
    $about = fn ($food) => implode(' · ', array_filter([
        $food->form && ! str_contains($food->name, $food->form) ? $food->form : null,
        match (true) {
            $food->preparation => 'تحضير خاص',
            $food->product => 'منتج',
            default => $food->source ? SourceNote::source($food->source) : null,
        },
        $food->rawGrams !== null ? 'من '.RecipeDiff::number($food->rawGrams).' غ مكوّنات' : null,
    ]));
    $names = fn (array $some) => implode('، ', array_map(fn (string $code) => $columns[$code][0], $some));
    $rest = array_diff_key($preview->values, $columns);
@endphp
@if ($breakdown === null)
    <p class="ns-breakdown__empty">اكتب المكوّنات بكمياتها، وبيطلع هون شو بيعطي كل واحد.</p>
@else
    <p class="ns-breakdown__swipe">اسحب الجدول لتشوف باقي القيم.</p>
    <div class="ns-breakdown__scroll" tabindex="0" role="region" aria-label="قيم كل مكوّن" x-data="{ open: [] }">
        <table>
            <thead>
                <tr>
                    <th scope="col">المكوّن</th>
                    @foreach ($columns as $code => [$name, $unit, $key])
                        <th scope="col" @class([$key, 'ns-breakdown__more' => $code === NutrientColumns::FIRST_DETAIL])>{{ $name }}<small>{{ $unit }}</small></th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($breakdown->rows as $i => $row)
                    <tr wire:key="given-{{ $i }}">
                        <th scope="row">
                            @if ($row->foods !== [])
                                <button type="button" x-on:click="open = open.includes({{ $i }}) ? open.filter((row) => row !== {{ $i }}) : [...open, {{ $i }}]"
                                        aria-expanded="false" x-bind:aria-expanded="open.includes({{ $i }}).toString()">
                                    @include('filament.recipe.ingredient', ['food' => $row, 'about' => $about($row)])
                                </button>
                            @else
                                @include('filament.recipe.ingredient', ['food' => $row, 'about' => $about($row)])
                            @endif
                        </th>
                        @if ($row->problem !== null)
                            <td colspan="{{ count($columns) }}" class="ns-breakdown__problem">{{ $row->problem ?: 'ما منعرف وزنه.' }}</td>
                        @else
                            @foreach ($codes as $code)
                                @include('filament.recipe.given', ['food' => $row, 'top' => ($breakdown->top[$code] ?? null) === $i])
                            @endforeach
                        @endif
                    </tr>
                    @foreach ($row->foods as $n => $food)
                        <tr wire:key="given-{{ $i }}-{{ $n }}" class="ns-breakdown__inside" x-cloak x-show="open.includes({{ $i }})">
                            <th scope="row">@include('filament.recipe.ingredient', ['food' => $food, 'about' => $about($food)])</th>
                            @foreach ($codes as $code)
                                @include('filament.recipe.given', ['food' => $food, 'top' => false])
                            @endforeach
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <th scope="row">المجموع<small>{{ $preview->unit->one() }}</small></th>
                    @foreach ($codes as $code)
                        <td @class(['ns-num', 'ns-breakdown__more' => $code === NutrientColumns::FIRST_DETAIL])><span dir="ltr">{{ Amount::value($preview->amount($code), $preview->atLeast($code)) }}</span>
                            @if ($code === 'energy_kcal' && $was !== null && Amount::value($was) !== Amount::value($preview->amount($code)))
                                <small>كانت {{ Amount::value($was) }}</small>
                            @endif
                        </td>
                    @endforeach
                </tr>
            </tfoot>
        </table>
    </div>
    <ul class="ns-breakdown__notes">
        @if ($breakdown->top !== [])
            <li><i class="ns-breakdown__shade" aria-hidden="true"></i>المظلّل: أكتر مكوّن عم يعطي هالقيمة.</li>
        @endif
        @if ($unknown = $breakdown->unknown($codes))
            <li><i aria-hidden="true">؟</i>المصدر ما ذكر هالرقم لـ: {{ implode('، ', $unknown) }}. فالمجموع «على الأقل»، وجنبه +.</li>
        @endif
        @foreach ($breakdown->borrowed($codes) as $name => $sources)
            @foreach ($sources as $source => $some)
                <li><i aria-hidden="true">↺</i>{{ $name }}: {{ $names($some) }} من {{ SourceNote::source($source) }}، لأن مصدره ما ذكرها.</li>
            @endforeach
        @endforeach
        @if ($computed = $breakdown->computed())
            <li><i aria-hidden="true">↺</i>السعرات محسوبة من البروتين والكارب والدهون لـ: {{ implode('، ', $computed) }}.</li>
        @endif
    </ul>
    @if ($rest !== [])
        <details class="ns-breakdown__rest" wire:ignore.self>
            <summary>كل القيم (الفيتامينات وباقي المعادن)</summary>
            <dl>
                @foreach ($rest as $row)
                    <div>
                        <dt>{{ $row['name'] }}</dt>
                        <dd><span class="ns-num" dir="ltr">{{ Amount::value($row['amount'], $row['partial'] !== []) }}</span> {{ $row['amount'] !== null ? NutrientColumns::unit($row['unit']) : '' }}</dd>
                        @if ($row['partial'])
                            <dd class="ns-breakdown__partial">مو معروفة بمصدرنا لـ: {{ implode('، ', $row['partial']) }}</dd>
                        @endif
                    </div>
                @endforeach
            </dl>
        </details>
    @endif
@endif
