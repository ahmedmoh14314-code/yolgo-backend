@extends('emails.layouts.branded')

@section('title', 'رمز استعادة كلمة المرور')
@section('preheader', 'رمز استعادة كلمة مرور حسابك في رحّال.')

@section('content')
    <h1 style="margin: 0 0 18px; color: #25211e; font-size: 25px; line-height: 1.5;">رمز استعادة كلمة المرور</h1>
    <p style="margin: 0; color: #4f4742; font-size: 16px; line-height: 1.9;">استخدم الرمز التالي لإعادة تعيين كلمة المرور. الرمز صالح لمدة 15 دقيقة.</p>
    <div dir="ltr" style="margin: 24px 0; padding: 18px 12px; border: 1px solid #eadfd5; border-radius: 8px; background: #fbf8f3; color: #25211e; font-family: 'Courier New', monospace; font-size: 34px; font-weight: 700; letter-spacing: 8px; text-align: center;">{{ $code }}</div>
    <p style="margin: 0; color: #6f655f; font-size: 14px; line-height: 1.8;">إذا لم تطلب استعادة كلمة المرور، يمكنك تجاهل هذا البريد.</p>
@endsection
