@extends('site.layouts.app')

@section('content')
    @include('site.sections.home.hero')
    @include('site.sections.home.dishes')
    @include('site.sections.home.join')
    @include('site.sections.home.steps')
    {{-- Only for a signed-in person whose profile is complete (the owner's request). --}}
    @if ($suits !== null)
        @include('site.sections.home.suits')
    @endif
    @include('site.sections.home.restaurants')
    @include('site.sections.home.trust')
    @include('site.sections.home.goals')
@endsection
