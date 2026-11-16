@extends('layouts.site', ['canonicalPath' => $deletionMode ? '/account-deletion' : '/support'])

@section('title', $deletionMode ? __('site.support.title_deletion') : __('site.support.title'))
@section('description', $deletionMode ? __('site.support.description_deletion') : __('site.support.description'))

@section('content')
<header class="page-hero support-hero">
    <div class="container narrow"><p class="eyebrow">{{ __('site.support.eyebrow') }}</p><h1>{{ $deletionMode ? __('site.support.heading_deletion') : __('site.support.heading') }}</h1><p>{{ $deletionMode ? __('site.support.intro_deletion') : __('site.support.intro') }}</p></div>
</header>

<section class="section compact-section">
    <div class="container support-highlights">
        <article><x-icon name="mail" /><div><h2>{{ __('site.support.email') }}</h2><a class="ltr" href="mailto:{{ config('yolgo.support_email') }}">{{ config('yolgo.support_email') }}</a></div></article>
        {{-- OWNER APPROVAL REQUIRED: response-time commitment. --}}
        <article><x-icon name="clock" /><div><h2>{{ __('site.support.response_time') }}</h2><p>{{ __('site.pending_owner_approval') }}</p></div></article>
        <article><x-icon name="alert" /><div><h2>{{ __('site.support.emergencies') }}</h2><p>{{ __('site.support.emergencies_body') }}</p></div></article>
    </div>
</section>

<section class="section faq-section" aria-labelledby="faq-title">
    <div class="container support-layout">
        <div>
            <div class="section-heading aligned"><p class="eyebrow">{{ __('site.support.faq_eyebrow') }}</p><h2 id="faq-title">{{ __('site.support.faq_title') }}</h2></div>
            <div class="faq-list">
                <details><summary>{{ __('site.support.faq.contact_q') }}<span>+</span></summary><p>{{ __('site.support.faq.contact_a') }}</p></details>
                <details><summary>{{ __('site.support.faq.rejected_q') }}<span>+</span></summary><p>{{ __('site.support.faq.rejected_a') }}</p></details>
                <details><summary>{{ __('site.support.faq.safety_q') }}<span>+</span></summary><p>{{ __('site.support.faq.safety_a') }}</p></details>
                <details id="account-deletion"><summary>{{ __('site.support.faq.deletion_q') }}<span>+</span></summary><p>{{ __('site.support.faq.deletion_a') }}</p></details>
                <details><summary>{{ __('site.support.faq.payments_q') }}<span>+</span></summary><p>{{ __('site.support.faq.payments_a') }}</p></details>
                <details><summary>{{ __('site.support.faq.notifications_q') }}<span>+</span></summary><p>{{ __('site.support.faq.notifications_a') }}</p></details>
            </div>
        </div>
        <x-support-form :deletion-mode="$deletionMode" />
    </div>
</section>
@endsection
