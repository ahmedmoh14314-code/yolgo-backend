@extends('layouts.site', ['bodyClass' => 'home-page'])

@section('title', 'رحّال | رحلات مشتركة بين المدن السورية')
@section('description', 'احجز مقعدك أو انشر رحلتك بين المدن بسهولة وأمان مع رحّال، منصة سورية لتنسيق الرحلات المشتركة.')

@section('content')
<section class="hero" aria-labelledby="hero-title">
    <img class="hero-image" src="/images/site/hero-car.jpg" alt="سيارة على طريق بين المدن" fetchpriority="high">
    <div class="container hero-content">
        <p class="eyebrow">من مدينة لمدينة، أقرب</p>
        <h1 id="hero-title">رحّال</h1>
        <p class="hero-lead">احجز مقعدك أو انشر رحلتك بين المدن بسهولة وأمان.</p>
        <div class="hero-actions">
            <span class="button button-primary button-disabled" aria-disabled="true">
                <x-icon name="arrow" size="20" />
                قريباً على Google Play
            </span>
            <a class="button button-secondary" href="{{ route('support') }}">مركز المساعدة</a>
        </div>
        <div class="hero-links" aria-label="روابط قانونية">
            <a href="{{ route('privacy') }}">الخصوصية</a>
            <span aria-hidden="true">•</span>
            <a href="{{ route('terms') }}">الشروط</a>
            <span aria-hidden="true">•</span>
            <a href="{{ route('contact') }}">التواصل</a>
        </div>
    </div>
</section>

<section id="features" class="section feature-section" aria-labelledby="features-title">
    <div class="container">
        <div class="section-heading">
            <p class="eyebrow">كل ما تحتاجه للرحلة</p>
            <h2 id="features-title">خطوات واضحة، من البحث حتى الوصول</h2>
            <p>رحّال يساعد السائق والراكب على تنسيق رحلة مخطط لها مسبقاً، من دون تعقيد.</p>
        </div>
        <div class="feature-grid">
            <article><span class="feature-icon"><x-icon name="shield" /></span><h3>حجز آمن</h3><p>طلب المقعد يبقى بانتظار موافقة السائق، ولا تُفتح قنوات التواصل إلا بعد القبول.</p></article>
            <article><span class="feature-icon"><x-icon name="users" /></span><h3>سائقون بملفات واضحة</h3><p>شاهد معلومات السائق والمركبة المتاحة قبل أن تقرر إرسال طلبك.</p></article>
            <article><span class="feature-icon"><x-icon name="route" /></span><h3>نشر رحلة بسهولة</h3><p>حدد المدينة والوجهة والموعد والمقاعد المتاحة في خطوات مباشرة.</p></article>
            <article><span class="feature-icon"><x-icon name="calendar" /></span><h3>إدارة الرحلات</h3><p>تابع الطلبات وحالة الرحلة وعدد المقاعد من مكان واحد.</p></article>
            <article><span class="feature-icon"><x-icon name="chat" /></span><h3>محادثة داخل التطبيق</h3><p>تواصل مع الطرف الآخر بعد قبول الطلب لتنسيق تفاصيل الانطلاق.</p></article>
            <article><span class="feature-icon"><x-icon name="car" /></span><h3>مصمم للمدن السورية</h3><p>وجهات ومناطق محلية تساعدك على وصف مسارك بوضوح.</p></article>
        </div>
    </div>
</section>

<section class="section experience-section" aria-labelledby="experience-title">
    <div class="container">
        <div class="section-heading split-heading">
            <div><p class="eyebrow">التجربة في لمحة</p><h2 id="experience-title">واجهة هادئة تبقي الرحلة أمامك</h2></div>
            <p>معلومات الرحلة الأساسية واضحة، والقرارات المهمة في مكانها الطبيعي.</p>
        </div>
        <div class="phone-gallery" aria-label="نماذج من واجهة تطبيق رحّال">
            <article class="phone phone-search">
                <div class="phone-status"><span>9:41</span><span>● ●</span></div>
                <div class="phone-body"><p class="phone-kicker">ابحث عن رحلتك</p><h3>إلى أين تريد الذهاب؟</h3><div class="route-field"><span class="route-dot"></span><div><small>من</small><strong>دمشق</strong></div></div><div class="route-line"></div><div class="route-field"><span class="route-dot destination"></span><div><small>إلى</small><strong>حلب</strong></div></div><button type="button" tabindex="-1">استكشف الرحلات</button></div>
            </article>
            <article class="phone phone-trip">
                <div class="phone-status"><span>9:41</span><span>● ●</span></div>
                <div class="phone-body"><p class="phone-kicker">تفاصيل الرحلة</p><div class="mini-route"><strong>دمشق</strong><span>←</span><strong>حمص</strong></div><div class="trip-visual"><img src="/images/site/road-scene.jpg" alt=""></div><dl><div><dt>الانطلاق</dt><dd>8:30 صباحاً</dd></div><div><dt>المقاعد</dt><dd>3 متاحة</dd></div></dl><div class="driver-row"><span class="avatar">م</span><div><small>السائق</small><strong>ملف موثوق وواضح</strong></div></div></div>
            </article>
            <article class="phone phone-manage">
                <div class="phone-status"><span>9:41</span><span>● ●</span></div>
                <div class="phone-body"><p class="phone-kicker">رحلاتي</p><h3>كل شيء في موعده</h3><div class="manage-card"><span class="status-pill">منشورة</span><strong>حلب ← اللاذقية</strong><p>غداً، 10:00 صباحاً</p><div class="seat-row"><span>3 مقاعد متاحة</span><span>طلبان جديدان</span></div></div><div class="manage-card muted"><span class="status-pill">مكتملة</span><strong>دمشق ← حمص</strong><p>12 يوليو، 4:30 مساءً</p></div></div>
            </article>
        </div>
    </div>
</section>

<section class="section trust-section" aria-labelledby="trust-title">
    <div class="container trust-grid">
        <div class="trust-copy">
            <p class="eyebrow">بُني للثقة</p>
            <h2 id="trust-title">التواصل يبدأ في الوقت الصحيح</h2>
            <p>لا يظهر رقم الهاتف ولا تتاح المحادثة لمجرد إرسال الطلب. يفتح التواصل فقط بعد قبول السائق، ليعرف الطرفان أن هناك رحلة مؤكدة.</p>
            <ul class="check-list">
                <li><x-icon name="check" size="20" /> ملفات ومعلومات رحلة واضحة</li>
                <li><x-icon name="check" size="20" /> إشعارات عند تغير حالة الطلب</li>
                <li><x-icon name="check" size="20" /> أدوات للإبلاغ والتواصل مع الدعم</li>
            </ul>
            <a class="text-link" href="{{ route('privacy') }}">كيف نحمي بياناتك <x-icon name="arrow" size="18" /></a>
        </div>
        <div class="map-frame"><img src="/images/site/syria-map.jpg" alt="خريطة سوريا وأبرز المحافظات" loading="lazy"></div>
    </div>
</section>

<section class="closing-cta" aria-labelledby="closing-title">
    <div class="container">
        <img src="/images/brand/rahal-mark.png" alt="" width="72" height="72" loading="lazy">
        <p class="eyebrow">الطريق يجمعنا</p>
        <h2 id="closing-title">رحلتك القادمة تبدأ بخطوة أبسط.</h2>
        <p>رحّال قادم قريباً إلى Google Play.</p>
        <span class="button button-light button-disabled" aria-disabled="true">تحميل قريباً</span>
    </div>
</section>
@endsection
