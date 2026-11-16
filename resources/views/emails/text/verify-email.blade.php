{{ __('mail.brand') }}

{{ __('mail.verify_email.heading') }}

{{ __('mail.verify_email.greeting') }}

{{ __('mail.verify_email.text_intro') }}
{!! $verificationUrl !!}

{{ __('mail.verify_email.ignore') }}
@include('emails.text.footer')
