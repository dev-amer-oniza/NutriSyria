@extends('site.layouts.app')

@section('content')
    @include('site.sections.home.hero')
    @include('site.sections.home.tally')
    @include('site.sections.home.services')
    @include('site.sections.home.road')
    @include('site.sections.home.dishes')
    {{-- Only for a signed-in person whose profile is complete (the owner's request). --}}
    @if ($suits !== null)
        @include('site.sections.home.suits')
    @endif
    @include('site.sections.home.restaurants')
    @include('site.sections.home.who')
    @include('site.sections.home.trust', [
        'title' => 'أرقام بتعرف من وين جاية',
        'lead' => 'كل قيمة عنا بتطلع مع درجة التحقق منها، لتعرف قديش فيك تعتمد عليها.',
        'linkLabel' => 'كيف منتحقق؟',
    ])
    @include('site.sections.home.faq')
    @include('site.sections.home.final')
@endsection
