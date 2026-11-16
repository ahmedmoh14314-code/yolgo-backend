@extends('emails.layouts.branded')

@section('title', __('mail.public_support.title'))
@section('preheader', __('mail.public_support.preheader'))

@section('content')
    <h1 style="margin: 0 0 20px; color: #25211e; font-size: 24px; line-height: 1.5;">{{ __('mail.public_support.heading') }}</h1>
    <table width="100%" role="presentation" cellpadding="0" cellspacing="0" style="width: 100%; margin-bottom: 22px;">
        <tr><td style="padding: 7px 0; color: #6f655f; width: 90px;">{{ __('mail.labels.name') }}</td><td style="padding: 7px 0; color: #25211e;">{{ $senderName }}</td></tr>
        <tr><td style="padding: 7px 0; color: #6f655f;">{{ __('mail.labels.email') }}</td><td dir="ltr" style="padding: 7px 0; color: #25211e; text-align: left;">{{ $senderEmail }}</td></tr>
        <tr><td style="padding: 7px 0; color: #6f655f;">{{ __('mail.labels.category') }}</td><td style="padding: 7px 0; color: #25211e;">{{ $category }}</td></tr>
        <tr><td style="padding: 7px 0; color: #6f655f;">{{ __('mail.labels.subject') }}</td><td style="padding: 7px 0; color: #25211e;">{{ $supportSubject }}</td></tr>
    </table>
    <div style="padding: 18px; border-left: 4px solid #e6672e; background: #fbf8f3; color: #4f4742; font-size: 15px; line-height: 1.9; white-space: pre-wrap;">{{ $supportMessage }}</div>
@endsection
