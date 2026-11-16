@extends('emails.layouts.branded')

@section('title', __('mail.verify_email.heading'))
@section('preheader', __('mail.verify_email.preheader'))

@section('content')
    <h1 style="margin: 0 0 18px; color: #25211e; font-size: 25px; line-height: 1.5;">{{ __('mail.verify_email.heading') }}</h1>
    <p style="margin: 0 0 14px; color: #4f4742; font-size: 16px; line-height: 1.9;">{{ __('mail.verify_email.greeting') }}</p>
    <p style="margin: 0; color: #4f4742; font-size: 16px; line-height: 1.9;">{{ __('mail.verify_email.intro') }}</p>

    @include('emails.components.action', ['url' => $verificationUrl, 'label' => __('mail.verify_email.action')])

    <p style="margin: 0 0 18px; color: #6f655f; font-size: 14px; line-height: 1.8;">{{ __('mail.verify_email.ignore') }}</p>
    <p style="margin: 0 0 8px; color: #6f655f; font-size: 13px; line-height: 1.8;">{{ __('mail.verify_email.fallback') }}</p>
    <p dir="ltr" style="margin: 0; color: #6f655f; font-size: 12px; line-height: 1.7; overflow-wrap: anywhere; text-align: left;"><a href="{{ $verificationUrl }}" style="color: #b94719;">{{ $verificationUrl }}</a></p>
@endsection
