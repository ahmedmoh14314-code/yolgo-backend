@extends('layouts.site', ['canonicalPath' => $deletionMode ? '/account-deletion' : '/support'])

@section('title', ($deletionMode ? 'طلب حذف الحساب' : 'مركز المساعدة').' | رحّال')
@section('description', $deletionMode ? 'قدّم طلباً موثقاً لحذف حساب رحّال والبيانات المرتبطة به.' : 'مركز مساعدة رحّال: إجابات للأسئلة الشائعة، بلاغات المشكلات، طلبات الخصوصية وحذف الحساب.')

@section('content')
<header class="page-hero support-hero">
    <div class="container narrow"><p class="eyebrow">نحن هنا للمساعدة</p><h1>{{ $deletionMode ? 'طلب حذف الحساب' : 'مركز المساعدة' }}</h1><p>{{ $deletionMode ? 'مسار واضح لطلب حذف حسابك والبيانات المرتبطة به.' : 'إجابات مباشرة، ومسار واحد للوصول إلى فريق رحّال.' }}</p></div>
</header>

<section class="section compact-section">
    <div class="container support-highlights">
        <article><x-icon name="mail" /><div><h2>البريد</h2><a class="ltr" href="mailto:{{ config('yolgo.support_email') }}">{{ config('yolgo.support_email') }}</a></div></article>
        <article><x-icon name="clock" /><div><h2>وقت الرد</h2><p>نهدف إلى الرد خلال يومي عمل.</p></div></article>
        <article><x-icon name="alert" /><div><h2>حالات الطوارئ</h2><p>اتصل بالجهات المحلية المختصة أولاً.</p></div></article>
    </div>
</section>

<section class="section faq-section" aria-labelledby="faq-title">
    <div class="container support-layout">
        <div>
            <div class="section-heading aligned"><p class="eyebrow">الأسئلة الشائعة</p><h2 id="faq-title">إجابات قبل أن تراسلنا</h2></div>
            <div class="faq-list">
                <details><summary>متى يصبح التواصل مع السائق أو الراكب متاحاً؟<span>+</span></summary><p>بعد قبول طلب المقعد. قبل القبول تبقى أرقام الاتصال والمحادثة غير متاحة لحماية خصوصية الطرفين.</p></details>
                <details><summary>ماذا أفعل إذا رُفض طلبي؟<span>+</span></summary><p>الرفض يعني أن الطلب لم يتحول إلى حجز مؤكد. يمكنك البحث عن رحلة أخرى، ولا تصبح المحادثة متاحة للطلبات المرفوضة.</p></details>
                <details><summary>كيف أبلغ عن مشكلة أمان أو إساءة؟<span>+</span></summary><p>اختر «بلاغ أمان أو إساءة» في النموذج، وأضف تفاصيل الرحلة دون إرسال معلومات شديدة الحساسية. في حالة الخطر المباشر تواصل مع الجهات المحلية أولاً.</p></details>
                <details id="account-deletion"><summary>كيف أحذف حسابي وبياناتي؟<span>+</span></summary><p>استخدم النموذج أدناه بالبريد المرتبط بحسابك واختر «حذف الحساب والبيانات». نتحقق من ملكية الحساب ثم نحذف أو نُخفي هوية البيانات، باستثناء السجلات التي يجب الاحتفاظ بها مؤقتاً لأسباب قانونية أو أمنية.</p></details>
                <details><summary>هل يعالج رحّال المدفوعات؟<span>+</span></summary><p>لا. الإصدار الحالي لا يجمع المدفوعات إلكترونياً ولا يحتفظ بأموال المستخدمين. أي تسوية متاحة تتم مباشرة بين طرفي الرحلة.</p></details>
                <details><summary>لم تصلني رسالة أو إشعار، ماذا أفعل؟<span>+</span></summary><p>تحقق من اتصال الإنترنت، وصندوق الرسائل غير المرغوبة للبريد، وإذن الإشعارات في إعدادات الجهاز. إذا استمرت المشكلة، أرسل نوع الجهاز ووقت حدوثها.</p></details>
            </div>
        </div>
        <x-support-form :deletion-mode="$deletionMode" />
    </div>
</section>
@endsection
