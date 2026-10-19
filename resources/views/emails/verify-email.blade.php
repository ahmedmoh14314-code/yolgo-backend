@extends('emails.layouts.branded')

@section('title', 'تأكيد البريد الإلكتروني')
@section('preheader', 'أكد بريدك الإلكتروني للمتابعة في رحّال.')

@section('content')
    <h1 style="margin: 0 0 18px; color: #25211e; font-size: 25px; line-height: 1.5;">تأكيد البريد الإلكتروني</h1>
    <p style="margin: 0 0 14px; color: #4f4742; font-size: 16px; line-height: 1.9;">مرحباً،</p>
    <p style="margin: 0; color: #4f4742; font-size: 16px; line-height: 1.9;">اضغط على الزر التالي لتأكيد بريدك الإلكتروني ومتابعة استخدام رحّال.</p>

    @include('emails.components.action', ['url' => $verificationUrl, 'label' => 'تأكيد البريد الإلكتروني'])

    <p style="margin: 0 0 18px; color: #6f655f; font-size: 14px; line-height: 1.8;">إذا لم تنشئ حساباً في رحّال، يمكنك تجاهل هذه الرسالة.</p>
    <p style="margin: 0 0 8px; color: #6f655f; font-size: 13px; line-height: 1.8;">إذا تعذّر فتح الزر، انسخ الرابط التالي والصقه في المتصفح:</p>
    <p dir="ltr" style="margin: 0; color: #6f655f; font-size: 12px; line-height: 1.7; overflow-wrap: anywhere; text-align: left;"><a href="{{ $verificationUrl }}" style="color: #b94719;">{{ $verificationUrl }}</a></p>
@endsection
