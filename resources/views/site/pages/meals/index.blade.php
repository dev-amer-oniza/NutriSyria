@extends('site.layouts.app')

@section('title', 'الوجبات')

@section('content')
    <section class="ns-section">
        <div class="ns-wrap ns-meals">
            <div class="ns-section__head">
                <div>
                    <p class="ns-eyebrow">الوجبات</p>
                    <h1 class="t-title">وجبات بأرقام نعرف مصدرها</h1>
                    <p class="t-lead ns-muted">من المطاعم ومن <a class="ns-link" href="{{ route('site.kitchen') }}">المطبخ السوري</a>. قيم وجبات المطاعم يراجعها مراجع الوصفات ويعتمدها، ووصفات المطبخ السوري تحسبها المنصة من مكوّنات موثّقة المصدر. القيم لكل حصة.</p>
                </div>
            </div>

            {{-- Where the meals come from (the Syrian kitchen first), each with how many it has for this search. --}}
            @php($sources = ['kitchen' => 'المطبخ السوري', 'brand' => 'براندات', 'restaurant' => 'مطاعم'])
            <nav class="ns-meals__sources" aria-label="مصدر الوجبات">
                @foreach ($sources as $key => $label)
                    <a class="ns-chip" href="{{ route('site.meals', array_filter(['from' => $key === 'kitchen' ? null : $key, 'q' => $search, 'suits' => $onlySuiting ? 1 : null])) }}" @if ($source === $key) aria-current="page" @endif>
                        {{ $label }} <span class="ns-num ns-meals__n">{{ $counts[$key] }}</span>
                    </a>
                @endforeach
            </nav>

            @include('site.components.search-field', [
                'id' => 'meals-q', 'placeholder' => $source === 'kitchen' ? 'ابحث عن أكلة…' : 'ابحث عن وجبة أو '.($source === 'brand' ? 'براند' : 'مطعم').'…', 'action' => route('site.meals'), 'value' => $search,
                'hidden' => array_filter(['from' => $source === 'kitchen' ? null : $source, 'suits' => $onlySuiting ? 1 : null]),
                'typing' => match ($source) {
                    'kitchen' => ['اكتب اسم الأكلة…'],
                    'brand' => ['اكتب اسم الوجبة…', 'اكتب اسم براند…'],
                    default => ['اكتب اسم الوجبة…', 'اكتب اسم مطعم…'],
                },
            ])

            <div class="ns-meals__bar">
                @if ($personal)
                    <nav class="ns-meals__filter" aria-label="تصفية الوجبات">
                        <a class="ns-chip" href="{{ route('site.meals', array_filter(['q' => $search, 'from' => $source === 'kitchen' ? null : $source])) }}" @if (! $onlySuiting) aria-current="page" @endif>كل الوجبات</a>
                        <a class="ns-chip" href="{{ route('site.meals', array_filter(['q' => $search, 'from' => $source === 'kitchen' ? null : $source, 'suits' => 1])) }}" @if ($onlySuiting) aria-current="page" @endif>المناسبة لي</a>
                    </nav>
                @elseif (auth()->check())
                    <p class="ns-meals__hint">أكمل ملفك لترى مدى مناسبة كل وجبة لك. <a class="ns-link" href="{{ route('site.criteria') }}">أكمل ملفك</a></p>
                @else
                    <p class="ns-meals__hint">سجّل الدخول لترى مدى مناسبة كل وجبة لجسمك وهدفك. <a class="ns-link" href="{{ route('site.login') }}">سجّل الدخول</a></p>
                @endif
                <p class="ns-meals__count"><span class="ns-num">{{ $page->total() }}</span> وجبة</p>
            </div>

            @if ($dishes)
                <div class="ns-dishes">
                    @foreach ($dishes as $dish)
                        @include('site.components.dish-card', ['dish' => $dish])
                    @endforeach
                </div>
                @include('site.partials.pager', ['page' => $page])
            @else
                <div class="ns-empty">
                    <span class="ns-empty__mark">@include('site.partials.icon', ['name' => 'bowl'])</span>
                    <p class="t-body ns-muted">
                        @if ($search || $onlySuiting)
                            ما في وجبات تطابق بحثك هون. جرّب كلمة تانية، أو شوف {{ collect($sources)->except($source)->implode(' أو ') }}.
                        @elseif ($source === 'kitchen')
                            قريباً تظهر هنا أكلات المطبخ السوري.
                        @else
                            قريباً تظهر هنا وجبات {{ $sources[$source] === 'براندات' ? 'البراندات' : 'المطاعم' }} بعد ما يراجع مراجع الوصفات قيمها ويعتمدها.
                        @endif
                    </p>
                </div>
            @endif
        </div>
    </section>
@endsection
