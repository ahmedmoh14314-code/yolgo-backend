@php
    $siteUrl = rtrim(config('yolgo.website_url'), '/');
    $path = $canonicalPath ?? (request()->path() === '/' ? '' : '/'.request()->path());
    $canonical = $siteUrl.$path;
    $pageTitle = trim($__env->yieldContent('title', __('site.default_title')));
    $description = trim($__env->yieldContent('description', __('site.default_description')));
@endphp
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#E6672E">
    <meta name="description" content="{{ $description }}">
    <meta name="robots" content="index, follow, max-image-preview:large">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $pageTitle }}</title>
    <link rel="canonical" href="{{ $canonical }}">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="manifest" href="/site.webmanifest">

    <meta property="og:locale" content="{{ __('site.og_locale') }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ __('site.brand') }}">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:image" content="{{ $siteUrl }}/images/site/hero-car.jpg">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $pageTitle }}">
    <meta name="twitter:description" content="{{ $description }}">
    <meta name="twitter:image" content="{{ $siteUrl }}/images/site/hero-car.jpg">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
</head>
<body class="{{ $bodyClass ?? '' }}">
    <a class="skip-link" href="#main-content">{{ __('site.layout.skip_to_content') }}</a>

    <header class="site-header" data-header>
        <div class="container header-inner">
            <a class="brand" href="{{ route('home') }}" aria-label="{{ __('site.layout.home_aria') }}">
                <img src="/images/brand/mark.png" alt="" width="44" height="44">
                <span>{{ __('site.brand') }}</span>
            </a>

            <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="primary-navigation" data-nav-toggle>
                <span class="sr-only">{{ __('site.layout.open_menu') }}</span>
                <span></span><span></span><span></span>
            </button>

            <nav id="primary-navigation" class="primary-nav" aria-label="{{ __('site.layout.primary_nav') }}" data-nav>
                <a href="{{ route('home') }}#features">{{ __('site.layout.nav.features') }}</a>
                <a href="{{ route('privacy') }}" @class(['active' => request()->routeIs('privacy')])>{{ __('site.layout.nav.privacy') }}</a>
                <a href="{{ route('terms') }}" @class(['active' => request()->routeIs('terms')])>{{ __('site.layout.nav.terms') }}</a>
                <a href="{{ route('support') }}" @class(['active' => request()->routeIs('support', 'account-deletion')])>{{ __('site.layout.nav.support') }}</a>
                <a class="nav-cta" href="{{ route('contact') }}">{{ __('site.layout.nav.contact') }}</a>
            </nav>
        </div>
    </header>

    <main id="main-content">
        @yield('content')
    </main>

    <footer class="site-footer">
        <div class="container footer-grid">
            <div class="footer-brand">
                <a class="brand brand-light" href="{{ route('home') }}">
                    <img src="/images/brand/mark.png" alt="" width="44" height="44">
                    <span>{{ __('site.brand') }}</span>
                </a>
                <p>{{ __('site.layout.footer.tagline') }}</p>
            </div>
            <div>
                <h2>{{ __('site.layout.footer.information') }}</h2>
                <a href="{{ route('privacy') }}">{{ __('site.layout.footer.privacy') }}</a>
                <a href="{{ route('terms') }}">{{ __('site.layout.footer.terms') }}</a>
                <a href="{{ route('account-deletion') }}">{{ __('site.layout.footer.account_deletion') }}</a>
            </div>
            <div>
                <h2>{{ __('site.layout.footer.help') }}</h2>
                <a href="{{ route('support') }}">{{ __('site.layout.footer.help_center') }}</a>
                <a href="{{ route('contact') }}">{{ __('site.layout.footer.contact') }}</a>
                <a class="ltr" href="mailto:{{ config('yolgo.support_email') }}">{{ config('yolgo.support_email') }}</a>
            </div>
        </div>
        <div class="container footer-bottom">
            <p>{{ __('site.layout.footer.copyright', ['year' => date('Y')]) }}</p>
            <p class="footer-note">{{ __('site.layout.footer.note') }}</p>
        </div>
    </footer>
</body>
</html>
