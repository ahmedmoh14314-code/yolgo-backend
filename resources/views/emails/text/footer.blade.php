
--
{{ __('mail.brand') }}
{{ __('mail.footer.help') }} {{ config('yolgo.support_email') }}
{{ __('mail.footer.privacy') }}: {{ rtrim(config('yolgo.website_url'), '/') }}/privacy
{{ __('mail.footer.terms') }}: {{ rtrim(config('yolgo.website_url'), '/') }}/terms
{{ __('mail.footer.support') }}: {{ rtrim(config('yolgo.website_url'), '/') }}/support
