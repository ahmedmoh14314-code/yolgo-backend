@extends('emails.layouts.branded')

@section('title', 'رسالة تواصل جديدة')
@section('preheader', 'رسالة جديدة من مستخدم مسجل في تطبيق رحّال.')

@section('content')
    <h1 style="margin: 0 0 20px; color: #25211e; font-size: 24px; line-height: 1.5;">رسالة من تطبيق رحّال</h1>
    <table width="100%" role="presentation" cellpadding="0" cellspacing="0" style="width: 100%; margin-bottom: 22px;">
        <tr><td style="padding: 7px 0; color: #6f655f; width: 90px;">الاسم</td><td style="padding: 7px 0; color: #25211e;">{{ $senderName }}</td></tr>
        <tr><td style="padding: 7px 0; color: #6f655f;">البريد</td><td dir="ltr" style="padding: 7px 0; color: #25211e; text-align: right;">{{ $senderEmail }}</td></tr>
        <tr><td style="padding: 7px 0; color: #6f655f;">الهاتف</td><td dir="ltr" style="padding: 7px 0; color: #25211e; text-align: right;">{{ $senderPhone }}</td></tr>
        <tr><td style="padding: 7px 0; color: #6f655f;">الموضوع</td><td style="padding: 7px 0; color: #25211e;">{{ $contactSubject }}</td></tr>
    </table>
    <div style="padding: 18px; border-right: 4px solid #e6672e; background: #fbf8f3; color: #4f4742; font-size: 15px; line-height: 1.9; white-space: pre-wrap;">{{ $contactMessage }}</div>
@endsection
