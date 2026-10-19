@extends('layouts.site')

@section('title', 'تواصل معنا | رحّال')
@section('description', 'تواصل مع فريق رحّال للدعم والأسئلة المتعلقة بالحساب والخصوصية والرحلات.')

@section('content')
<header class="page-hero contact-hero">
    <div class="container narrow"><p class="eyebrow">قناة واضحة للتواصل</p><h1>تواصل معنا</h1><p>اختر المسار المناسب ليصل طلبك إلى المكان الصحيح.</p></div>
</header>

<section class="section contact-section">
    <div class="container contact-grid">
        <article class="contact-primary">
            <span class="feature-icon"><x-icon name="mail" /></span>
            <p class="eyebrow">البريد الرسمي</p>
            <h2>فريق رحّال</h2>
            <a class="contact-email ltr" href="mailto:{{ config('rahal.support_email') }}">{{ config('rahal.support_email') }}</a>
            <p>للدعم الفني، الحسابات، الخصوصية، البلاغات، والاستفسارات العامة.</p>
            <a class="button button-primary" href="{{ route('support') }}#support-form">أرسل طلب دعم <x-icon name="arrow" size="18" /></a>
        </article>
        <div class="contact-details">
            <article><x-icon name="clock" /><div><h2>ساعات المتابعة</h2><p>السبت – الخميس</p><strong>9:00 صباحاً – 9:00 مساءً</strong><small>بتوقيت دمشق. الجمعة مغلق.</small></div></article>
            <article><x-icon name="shield" /><div><h2>طلبات الخصوصية</h2><p>لطلب الوصول أو التصحيح أو حذف الحساب، استخدم النموذج المخصص لتسهيل التحقق والمتابعة.</p><a href="{{ route('account-deletion') }}">طلب حذف الحساب</a></div></article>
            <article><x-icon name="alert" /><div><h2>السلامة</h2><p>الدعم ليس قناة طوارئ. عند وجود خطر مباشر تواصل مع الجهات المحلية المختصة، ثم أرسل بلاغاً بالتفاصيل.</p><a href="{{ route('support') }}#support-form">إرسال بلاغ</a></div></article>
        </div>
    </div>
</section>

<section class="contact-band"><div class="container"><div><p class="eyebrow">قبل أن تراسلنا</p><h2>قد تجد الإجابة في مركز المساعدة.</h2></div><a class="button button-secondary" href="{{ route('support') }}">عرض الأسئلة الشائعة</a></div></section>
@endsection
