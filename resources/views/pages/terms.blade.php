@extends('layouts.site')

@section('title', __('site.legal.terms.title'))
@section('description', __('site.legal.terms.description'))

{{--
    OWNER APPROVAL REQUIRED: the Yolgo Terms of Use have not been written or
    approved yet. Section headings only define the page structure; each
    section's body must be supplied by the owner (see lang/<locale>/site.php).
--}}
@php
    $sections = ['acceptance', 'service', 'accounts', 'driver', 'passenger', 'requests', 'pricing', 'content', 'safety', 'termination', 'liability', 'disputes', 'changes'];
    $tocAnchors = ['driver', 'passenger', 'safety'];
@endphp

@section('content')
<header class="page-hero legal-hero">
    <div class="container narrow"><p class="eyebrow">{{ __('site.legal.terms.eyebrow') }}</p><h1>{{ __('site.legal.terms.heading') }}</h1><p>{{ __('site.legal.terms.intro') }}</p><p class="updated">{{ __('site.pending_owner_approval') }}</p></div>
</header>
<div class="container legal-layout">
    <aside class="legal-toc" aria-label="{{ __('site.legal.terms.toc_aria') }}"><strong>{{ __('site.legal.on_this_page') }}</strong>@foreach ($tocAnchors as $anchor)<a href="#{{ $anchor }}">{{ __('site.legal.terms.sections.'.$anchor) }}</a>@endforeach</aside>
    <article class="legal-document">
        <div id="terms" class="legal-language">
            <span class="language-badge">{{ __('site.legal.draft_badge') }}</span>
            <p class="legal-note">{{ __('site.legal.draft_notice') }}</p>
            @foreach ($sections as $i => $section)
                <section @if (in_array($section, $tocAnchors, true)) id="{{ $section }}" @endif><h2>{{ $i + 1 }}. {{ __('site.legal.terms.sections.'.$section) }}</h2><p>{{ __('site.legal.section_pending') }}</p></section>
            @endforeach
        </div>
        <p class="legal-note">{{ __('site.legal.contact_line', ['email' => config('yolgo.support_email')]) }} {{ __('site.legal.deletion_line') }} <a href="{{ route('account-deletion') }}">{{ __('site.legal.deletion_link') }}</a>.</p>
    </article>
</div>
@endsection
