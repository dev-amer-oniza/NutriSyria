@extends('site.layouts.app')

@section('title', 'وجباتي')

@section('content')
    @php
        $kept = $meals->count();
        $full = $kept >= $limit;
    @endphp
    <section class="ns-section">
        <div class="ns-wrap ns-kept">
            <header class="ns-kept__head">
                <div>
                    <p class="ns-eyebrow">حاسبة الوجبات</p>
                    <h1 class="t-title">وجباتي</h1>
                    <p class="t-lead ns-muted">افتح وجبة لتعدّلها، أو سجّلها بيومك بكبسة.</p>
                </div>
                <a class="ns-btn ns-btn--primary" href="{{ route('site.calculator') }}">@include('site.partials.icon', ['name' => 'plus', 'size' => 'sm']) وجبة جديدة</a>
            </header>

            {{-- Said only once the list is full (the owner's request): free space, or the subscription for more. --}}
            @if ($full)
                <p class="ns-kept__count is-full" role="status">
                    @if ($subscribed)
                        <span>وصلت لـ<strong class="ns-num">{{ $limit }}</strong> وجبة محفوظة. احذف وجبة لتفرّغ مكان لوحدة جديدة.</span>
                    @else
                        <span>وصلت لـ<strong class="ns-num">{{ $limit }}</strong> وجبات محفوظة. احذف وجبة لتفرّغ مكان، أو <a class="ns-link" href="{{ route('site.calculator.subscribe') }}">اشترك لتحفظ لحد {{ config('site.calculator.saved_max') }} وجبة</a>.</span>
                    @endif
                </p>
            @endif

            @if ($meals->isEmpty())
                <div class="ns-empty">
                    <span class="ns-empty__mark">@include('site.partials.icon', ['name' => 'bookmark'])</span>
                    <div>
                        <p class="t-body">ما حفظت ولا وجبة بعد.</p>
                        <p class="ns-muted">احسب وجبتك بالحاسبة، وبعدها اكبس «احفظ بوجباتي».</p>
                    </div>
                </div>
            @else
                <ul class="ns-kept__list">
                    @foreach ($meals as $meal)
                        @php
                            $facts = $meal->facts();
                            $kcal = $meal->amount('energy_kcal');
                        @endphp
                        <li class="ns-kept-card">
                            <a class="ns-kept-card__photo" href="{{ route('site.calculator', ['meal' => $meal->id]) }}" tabindex="-1" aria-hidden="true">
                                @if ($meal->photo_path)
                                    <img src="{{ route('site.my-meals.photo', $meal->id) }}" alt="" loading="lazy">
                                @else
                                    <span class="ns-kept-card__mark">@include('site.partials.icon', ['name' => 'bowl'])</span>
                                @endif
                            </a>
                            <div class="ns-kept-card__body">
                                <h2 class="ns-kept-card__name"><a href="{{ route('site.calculator', ['meal' => $meal->id]) }}">{{ $meal->name }}</a></h2>
                                <p class="ns-kept-card__per">{{ $meal->serving_grams !== null ? 'الحصة '.\App\Support\Amount::short((float) $meal->serving_grams).' غ' : 'لكل 100 غ' }} · حفظتها {{ $meal->updated_at?->locale('ar')->diffForHumans() }}</p>
                                <dl class="ns-kept-card__values">
                                    <div class="ns-kept-card__kcal"><dt>سعرات</dt><dd><span class="ns-num">{{ $kcal !== null ? round($kcal) : '—' }}</span></dd></div>
                                    @foreach ([['protein_g', 'protein', 'بروتين'], ['carbohydrate_g', 'carbs', 'كارب'], ['fat_g', 'fat', 'دهون']] as [$code, $key, $label])
                                        <div class="ns-kept-card__macro ns-kept-card__macro--{{ $key }}"><dt>{{ $label }}</dt><dd><span class="ns-num">{{ $meal->amount($code) !== null ? \App\Support\Amount::short(round($meal->amount($code), 1)) : '—' }}</span> غ</dd></div>
                                    @endforeach
                                </dl>
                            </div>
                            <div class="ns-kept-card__actions">
                                @include('site.components.daily.eaten-sheet', ['meal' => $facts, 'action' => route('site.my-meals.eaten', $meal->id), 'sheetId' => '-'.$meal->id, 'hint' => false])
                                <a class="ns-btn ns-btn--secondary" href="{{ route('site.calculator', ['meal' => $meal->id]) }}">افتحها بالحاسبة</a>
                                <form method="post" action="{{ route('site.my-meals.destroy', $meal->id) }}" x-data="{ sending: false }" @submit="if (sending || ! confirm(@js('تحذف «'.$meal->name.'» من وجباتي؟ ما فيك ترجّعها بعدين.'))) { $event.preventDefault(); return; } sending = true">
                                    @csrf
                                    @method('DELETE')
                                    <button class="ns-kept-card__delete" type="submit" :disabled="sending" aria-label="احذف {{ $meal->name }}">@include('site.partials.icon', ['name' => 'trash', 'size' => 'sm']) احذف</button>
                                </form>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>
@endsection
