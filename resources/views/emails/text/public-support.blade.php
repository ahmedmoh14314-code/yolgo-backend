{{ __('mail.brand') }}

{{ __('mail.public_support.heading') }}

{{ __('mail.labels.name') }}: {!! $senderName !!}
{{ __('mail.labels.email') }}: {!! $senderEmail !!}
{{ __('mail.labels.category') }}: {!! $category !!}
{{ __('mail.labels.subject') }}: {!! $supportSubject !!}

{!! $supportMessage !!}
@include('emails.text.footer')
