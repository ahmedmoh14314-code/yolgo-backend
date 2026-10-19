@extends('layouts.site', ['canonicalPath' => request()->getPathInfo()])

@section('title', 'الصفحة غير موجودة | رحّال')
@section('description', 'تعذّر العثور على الصفحة المطلوبة في موقع رحّال.')

@section('content')
<section class="error-page">
    <div class="container narrow">
        <img src="/images/brand/rahal-mark.png" alt="" width="72" height="72">
        <p class="error-code">404</p>
        <h1>الطريق غير موجود</h1>
        <p>قد يكون الرابط قديماً أو كُتب بطريقة غير صحيحة. يمكنك العودة إلى الصفحة الرئيسية أو مركز المساعدة.</p>
        <div class="hero-actions">
            <a class="button button-primary" href="{{ route('home') }}">الصفحة الرئيسية</a>
            <a class="button button-secondary" href="{{ route('support') }}">مركز المساعدة</a>
        </div>
    </div>
</section>
@endsection
