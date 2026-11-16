@extends('layouts.site')

@section('title', __('site.legal.privacy.title'))
@section('description', __('site.legal.privacy.description'))

{{--
    OWNER APPROVAL REQUIRED: the Yolgo Privacy Policy has not been written or
    approved yet. Section headings only define the page structure; each
    section's body must be supplied by the owner (see lang/<locale>/site.php).
--}}
@php
    $sections = ['scope', 'data', 'use', 'sharing', 'legal_basis', 'retention', 'security', 'rights', 'children', 'changes'];
    $tocAnchors = ['data', 'use', 'rights'];
@endphp

@section('content')
<header class="page-hero legal-hero">
    <div class="container narrow">
        <p class="eyebrow">{{ __('site.legal.privacy.eyebrow') }}</p>
        <h1>{{ __('site.legal.privacy.heading') }}</h1>
        <p>{{ __('site.legal.privacy.intro') }}</p>
        <p class="updated">{{ __('site.pending_owner_approval') }}</p>
    </div>
</header>

<div class="container legal-layout">
    <aside class="legal-toc" aria-label="{{ __('site.legal.privacy.toc_aria') }}">
        <strong>{{ __('site.legal.on_this_page') }}</strong>
        @foreach ($tocAnchors as $anchor)
            <a href="#{{ $anchor }}">{{ __('site.legal.privacy.sections.'.$anchor) }}</a>
        @endforeach
    </aside>

    <article class="legal-document">
        <div id="privacy" class="legal-language">
            <span class="language-badge">{{ __('site.legal.draft_badge') }}</span>
            <p class="legal-note">{{ __('site.legal.draft_notice') }}</p>
            @foreach ($sections as $i => $section)
                <section @if (in_array($section, $tocAnchors, true)) id="{{ $section }}" @endif>
                    <h2>{{ $i + 1 }}. {{ __('site.legal.privacy.sections.'.$section) }}</h2>
                    <p>{{ __('site.legal.section_pending') }}</p>
                    @if ($section === 'rights')
                        <p>{{ __('site.legal.deletion_line') }} <a href="{{ route('account-deletion') }}">{{ __('site.legal.deletion_link') }}</a>.</p>
                    @endif
                </section>
            @endforeach
        </div>
        <p class="legal-note">{{ __('site.legal.contact_line', ['email' => config('yolgo.support_email')]) }}</p>
    </article>
</div>
@endsection
