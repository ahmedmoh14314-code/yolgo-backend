{{ __('mail.brand') }}

{{ __('mail.contact.heading') }}

{{ __('mail.labels.name') }}: {!! $senderName !!}
{{ __('mail.labels.email') }}: {!! $senderEmail !!}
{{ __('mail.labels.phone') }}: {!! $senderPhone !!}
{{ __('mail.labels.subject') }}: {!! $contactSubject !!}

{!! $contactMessage !!}
@include('emails.text.footer')
