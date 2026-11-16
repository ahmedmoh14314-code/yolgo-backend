@extends('layouts.site', ['canonicalPath' => request()->getPathInfo()])

@section('title', __('site.not_found.title'))
@section('description', __('site.not_found.description'))

@section('content')
<section class="error-page">
    <div class="container narrow">
        <img src="/images/brand/mark.png" alt="" width="72" height="72">
        <p class="error-code">404</p>
        <h1>{{ __('site.not_found.heading') }}</h1>
        <p>{{ __('site.not_found.body') }}</p>
        <div class="hero-actions">
            <a class="button button-primary" href="{{ route('home') }}">{{ __('site.not_found.home') }}</a>
            <a class="button button-secondary" href="{{ route('support') }}">{{ __('site.not_found.help_center') }}</a>
        </div>
    </div>
</section>
@endsection
