@extends('layouts.site', ['bodyClass' => 'home-page'])

@section('title', __('site.home.title'))
@section('description', __('site.home.description'))

@section('content')
<section class="hero" aria-labelledby="hero-title">
    <img class="hero-image" src="/images/site/hero-car.jpg" alt="{{ __('site.home.hero_image_alt') }}" fetchpriority="high">
    <div class="container hero-content">
        <p class="eyebrow">{{ __('site.home.eyebrow') }}</p>
        <h1 id="hero-title">{{ __('site.brand') }}</h1>
        <p class="hero-lead">{{ __('site.home.lead') }}</p>
        <div class="hero-actions">
            <span class="button button-primary button-disabled" aria-disabled="true">
                <x-icon name="arrow" size="20" />
                {{ __('site.home.coming_soon_play') }}
            </span>
            <a class="button button-secondary" href="{{ route('support') }}">{{ __('site.home.help_center') }}</a>
        </div>
        <div class="hero-links" aria-label="{{ __('site.home.legal_links') }}">
            <a href="{{ route('privacy') }}">{{ __('site.home.privacy') }}</a>
            <span aria-hidden="true">•</span>
            <a href="{{ route('terms') }}">{{ __('site.home.terms') }}</a>
            <span aria-hidden="true">•</span>
            <a href="{{ route('contact') }}">{{ __('site.home.contact') }}</a>
        </div>
    </div>
</section>

<section id="features" class="section feature-section" aria-labelledby="features-title">
    <div class="container">
        <div class="section-heading">
            <p class="eyebrow">{{ __('site.home.features.eyebrow') }}</p>
            <h2 id="features-title">{{ __('site.home.features.title') }}</h2>
            <p>{{ __('site.home.features.intro') }}</p>
        </div>
        <div class="feature-grid">
            <article><span class="feature-icon"><x-icon name="shield" /></span><h3>{{ __('site.home.features.safe_booking_title') }}</h3><p>{{ __('site.home.features.safe_booking_body') }}</p></article>
            <article><span class="feature-icon"><x-icon name="users" /></span><h3>{{ __('site.home.features.clear_profiles_title') }}</h3><p>{{ __('site.home.features.clear_profiles_body') }}</p></article>
            <article><span class="feature-icon"><x-icon name="route" /></span><h3>{{ __('site.home.features.easy_publish_title') }}</h3><p>{{ __('site.home.features.easy_publish_body') }}</p></article>
            <article><span class="feature-icon"><x-icon name="calendar" /></span><h3>{{ __('site.home.features.manage_title') }}</h3><p>{{ __('site.home.features.manage_body') }}</p></article>
            <article><span class="feature-icon"><x-icon name="chat" /></span><h3>{{ __('site.home.features.chat_title') }}</h3><p>{{ __('site.home.features.chat_body') }}</p></article>
            <article><span class="feature-icon"><x-icon name="car" /></span><h3>{{ __('site.home.features.routes_title') }}</h3><p>{{ __('site.home.features.routes_body') }}</p></article>
        </div>
    </div>
</section>

<section class="section experience-section" aria-labelledby="experience-title">
    <div class="container">
        <div class="section-heading split-heading">
            <div><p class="eyebrow">{{ __('site.home.experience.eyebrow') }}</p><h2 id="experience-title">{{ __('site.home.experience.title') }}</h2></div>
            <p>{{ __('site.home.experience.intro') }}</p>
        </div>
        <div class="phone-gallery" aria-label="{{ __('site.home.experience.gallery_aria') }}">
            <article class="phone phone-search">
                <div class="phone-status"><span>9:41</span><span>● ●</span></div>
                <div class="phone-body"><p class="phone-kicker">{{ __('site.home.experience.search_kicker') }}</p><h3>{{ __('site.home.experience.search_title') }}</h3><div class="route-field"><span class="route-dot"></span><div><small>{{ __('site.home.experience.from') }}</small><strong>{{ __('site.home.experience.city_a') }}</strong></div></div><div class="route-line"></div><div class="route-field"><span class="route-dot destination"></span><div><small>{{ __('site.home.experience.to') }}</small><strong>{{ __('site.home.experience.city_b') }}</strong></div></div><button type="button" tabindex="-1">{{ __('site.home.experience.explore') }}</button></div>
            </article>
            <article class="phone phone-trip">
                <div class="phone-status"><span>9:41</span><span>● ●</span></div>
                <div class="phone-body"><p class="phone-kicker">{{ __('site.home.experience.trip_kicker') }}</p><div class="mini-route"><strong>{{ __('site.home.experience.city_a') }}</strong><span>→</span><strong>{{ __('site.home.experience.city_c') }}</strong></div><div class="trip-visual"><img src="/images/site/road-scene.jpg" alt=""></div><dl><div><dt>{{ __('site.home.experience.departure') }}</dt><dd>{{ __('site.home.experience.departure_time') }}</dd></div><div><dt>{{ __('site.home.experience.seats') }}</dt><dd>{{ __('site.home.experience.seats_available') }}</dd></div></dl><div class="driver-row"><span class="avatar">{{ __('site.home.experience.avatar_initial') }}</span><div><small>{{ __('site.home.experience.driver') }}</small><strong>{{ __('site.home.experience.driver_profile') }}</strong></div></div></div>
            </article>
            <article class="phone phone-manage">
                <div class="phone-status"><span>9:41</span><span>● ●</span></div>
                <div class="phone-body"><p class="phone-kicker">{{ __('site.home.experience.manage_kicker') }}</p><h3>{{ __('site.home.experience.manage_title') }}</h3><div class="manage-card"><span class="status-pill">{{ __('site.home.experience.status_published') }}</span><strong>{{ __('site.home.experience.city_b') }} → {{ __('site.home.experience.city_d') }}</strong><p>{{ __('site.home.experience.tomorrow') }}</p><div class="seat-row"><span>{{ __('site.home.experience.seats_left') }}</span><span>{{ __('site.home.experience.new_requests') }}</span></div></div><div class="manage-card muted"><span class="status-pill">{{ __('site.home.experience.status_completed') }}</span><strong>{{ __('site.home.experience.city_a') }} → {{ __('site.home.experience.city_c') }}</strong><p>{{ __('site.home.experience.past_date') }}</p></div></div>
            </article>
        </div>
    </div>
</section>

<section class="section trust-section" aria-labelledby="trust-title">
    <div class="container trust-grid">
        <div class="trust-copy">
            <p class="eyebrow">{{ __('site.home.trust.eyebrow') }}</p>
            <h2 id="trust-title">{{ __('site.home.trust.title') }}</h2>
            <p>{{ __('site.home.trust.body') }}</p>
            <ul class="check-list">
                <li><x-icon name="check" size="20" /> {{ __('site.home.trust.point_profiles') }}</li>
                <li><x-icon name="check" size="20" /> {{ __('site.home.trust.point_notifications') }}</li>
                <li><x-icon name="check" size="20" /> {{ __('site.home.trust.point_reporting') }}</li>
            </ul>
            <a class="text-link" href="{{ route('privacy') }}">{{ __('site.home.trust.privacy_link') }} <x-icon name="arrow" size="18" /></a>
        </div>
        <div class="map-frame"><img src="/images/site/turkey-map.svg" alt="{{ __('site.home.trust.map_alt') }}" loading="lazy"></div>
    </div>
</section>

<section class="closing-cta" aria-labelledby="closing-title">
    <div class="container">
        <img src="/images/brand/mark.png" alt="" width="72" height="72" loading="lazy">
        <p class="eyebrow">{{ __('site.home.closing.eyebrow') }}</p>
        <h2 id="closing-title">{{ __('site.home.closing.title') }}</h2>
        <p>{{ __('site.home.closing.body') }}</p>
        <span class="button button-light button-disabled" aria-disabled="true">{{ __('site.home.closing.download_soon') }}</span>
    </div>
</section>
@endsection
