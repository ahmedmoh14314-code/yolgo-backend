@php
    $siteUrl = rtrim(config('rahal.website_url'), '/');
    $path = $canonicalPath ?? (request()->path() === '/' ? '' : '/'.request()->path());
    $canonical = $siteUrl.$path;
    $pageTitle = trim($__env->yieldContent('title', 'رحّال'));
    $description = trim($__env->yieldContent('description', 'رحّال منصة سورية لتنسيق الرحلات المشتركة بين المدن بسهولة ووضوح.'));
@endphp
<!doctype html>
<html lang="ar" dir="rtl">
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

    <meta property="og:locale" content="ar_SY">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="رحّال">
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
    <a class="skip-link" href="#main-content">تجاوز إلى المحتوى</a>

    <header class="site-header" data-header>
        <div class="container header-inner">
            <a class="brand" href="{{ route('home') }}" aria-label="رحّال - الصفحة الرئيسية">
                <img src="/images/brand/rahal-mark.png" alt="" width="44" height="44">
                <span>رحّال</span>
            </a>

            <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="primary-navigation" data-nav-toggle>
                <span class="sr-only">فتح القائمة</span>
                <span></span><span></span><span></span>
            </button>

            <nav id="primary-navigation" class="primary-nav" aria-label="التنقل الرئيسي" data-nav>
                <a href="{{ route('home') }}#features">المزايا</a>
                <a href="{{ route('privacy') }}" @class(['active' => request()->routeIs('privacy')])>الخصوصية</a>
                <a href="{{ route('terms') }}" @class(['active' => request()->routeIs('terms')])>الشروط</a>
                <a href="{{ route('support') }}" @class(['active' => request()->routeIs('support', 'account-deletion')])>الدعم</a>
                <a class="nav-cta" href="{{ route('contact') }}">تواصل معنا</a>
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
                    <img src="/images/brand/rahal-mark.png" alt="" width="44" height="44">
                    <span>رحّال</span>
                </a>
                <p>رحلات مشتركة بين المدن، بتنسيق أوضح وتجربة أكثر اطمئناناً.</p>
            </div>
            <div>
                <h2>المعلومات</h2>
                <a href="{{ route('privacy') }}">سياسة الخصوصية</a>
                <a href="{{ route('terms') }}">شروط الاستخدام</a>
                <a href="{{ route('account-deletion') }}">حذف الحساب</a>
            </div>
            <div>
                <h2>المساعدة</h2>
                <a href="{{ route('support') }}">مركز المساعدة</a>
                <a href="{{ route('contact') }}">تواصل معنا</a>
                <a class="ltr" href="mailto:{{ config('rahal.support_email') }}">{{ config('rahal.support_email') }}</a>
            </div>
        </div>
        <div class="container footer-bottom">
            <p>© {{ date('Y') }} رحّال. جميع الحقوق محفوظة.</p>
            <p class="footer-note">منصة لتنسيق الرحلات المشتركة وليست مزود خدمة نقل.</p>
        </div>
    </footer>
</body>
</html>
