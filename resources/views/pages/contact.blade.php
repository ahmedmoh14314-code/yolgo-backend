@extends('layouts.site')

@section('title', __('site.contact.title'))
@section('description', __('site.contact.description'))

@section('content')
<header class="page-hero contact-hero">
    <div class="container narrow"><p class="eyebrow">{{ __('site.contact.eyebrow') }}</p><h1>{{ __('site.contact.heading') }}</h1><p>{{ __('site.contact.intro') }}</p></div>
</header>

<section class="section contact-section">
    <div class="container contact-grid">
        <article class="contact-primary">
            <span class="feature-icon"><x-icon name="mail" /></span>
            <p class="eyebrow">{{ __('site.contact.official_email') }}</p>
            <h2>{{ __('site.contact.team') }}</h2>
            <a class="contact-email ltr" href="mailto:{{ config('yolgo.support_email') }}">{{ config('yolgo.support_email') }}</a>
            <p>{{ __('site.contact.email_scope') }}</p>
            <a class="button button-primary" href="{{ route('support') }}#support-form">{{ __('site.contact.send_request') }} <x-icon name="arrow" size="18" /></a>
        </article>
        <div class="contact-details">
            {{-- OWNER APPROVAL REQUIRED: support days, hours and time zone. --}}
            <article><x-icon name="clock" /><div><h2>{{ __('site.contact.hours') }}</h2><p>{{ __('site.pending_owner_approval') }}</p></div></article>
            <article><x-icon name="shield" /><div><h2>{{ __('site.contact.privacy_requests') }}</h2><p>{{ __('site.contact.privacy_body') }}</p><a href="{{ route('account-deletion') }}">{{ __('site.contact.deletion_link') }}</a></div></article>
            <article><x-icon name="alert" /><div><h2>{{ __('site.contact.safety') }}</h2><p>{{ __('site.contact.safety_body') }}</p><a href="{{ route('support') }}#support-form">{{ __('site.contact.report_link') }}</a></div></article>
        </div>
    </div>
</section>

<section class="contact-band"><div class="container"><div><p class="eyebrow">{{ __('site.contact.band_eyebrow') }}</p><h2>{{ __('site.contact.band_title') }}</h2></div><a class="button button-secondary" href="{{ route('support') }}">{{ __('site.contact.band_button') }}</a></div></section>
@endsection
