{{-- Params: $suggestions (search chips). One message and one action, over a Syrian table (the owner's photo). --}}
{{-- Asked for before the stylesheet arrives: it is the first thing seen. A phone gets a lighter copy of the
     photo, which it shows under the pine veil (home.css, same width). --}}
@push('head')
    <link rel="preload" as="image" href="{{ asset('images/site/hero-table-small.webp') }}" media="(max-width: 1080px)" fetchpriority="high">
    <link rel="preload" as="image" href="{{ asset('images/site/hero-table.webp') }}" media="(min-width: 1080.02px)" fetchpriority="high">
@endpush
<section class="ns-hero" id="search" style="--hero-photo: url('{{ asset('images/site/hero-table.webp') }}'); --hero-photo-small: url('{{ asset('images/site/hero-table-small.webp') }}')">
    <div class="ns-wrap ns-hero__in">
        <div class="ns-hero__copy" x-data="{ q: '' }">
            <p class="ns-eyebrow">القيم الغذائية لوجبات المطاعم السورية</p>
            <h1 class="t-display ns-hero__title">اعرف ما في وجبتك<br>وكم تناسبك <span>أنت</span></h1>
            <p class="t-lead ns-muted ns-hero__lead">مرجع غذائي موثّق المصدر لوجبات المطاعم. ابحث عن وجبة أو مطعم، واعرف مدى مناسبتها لجسمك وهدفك.</p>

            @include('site.components.search-field', [
                'id' => 'q',
                'placeholder' => 'ابحث عن وجبة أو مطعم…',
                'action' => route('site.meals'),
                'model' => 'q',
                'typing' => ['اكتب اسم الوجبة…', 'اكتب اسم مطعم…', 'اكتب اسم براند…'],
            ])

            <div class="ns-try">
                <span>جرّب:</span>
                @foreach ($suggestions as $term)
                    <button class="ns-chip" type="button" @click="q = @js($term); $refs.q.focus()">{{ $term }}</button>
                @endforeach
            </div>
        </div>
    </div>
</section>
