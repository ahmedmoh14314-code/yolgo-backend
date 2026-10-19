@php
    $siteUrl = rtrim(config('rahal.website_url'), '/');
    $logoCid = $message->embed(public_path('images/brand/rahal-mark.png'));
@endphp
<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>@yield('title')</title>
    <style>
        :root { color-scheme: light; supported-color-schemes: light; }
        body, table, td, a { font-family: Tahoma, Arial, sans-serif; }
        table { border-collapse: collapse; }
        img { border: 0; display: block; }
        a { color: #b94719; }
        .preheader { display: none !important; max-height: 0; max-width: 0; opacity: 0; overflow: hidden; mso-hide: all; }
        .email-page { background: #fbf8f3 !important; color: #25211e !important; }
        .email-card { background: #ffffff !important; color: #25211e !important; }
        @media only screen and (max-width: 620px) {
            .email-shell { width: 100% !important; }
            .content-cell { padding: 28px 22px !important; }
            .footer-cell { padding-right: 20px !important; padding-left: 20px !important; }
            .action-link { display: block !important; text-align: center !important; }
        }
        @media (prefers-color-scheme: dark) {
            .email-page { background: #fbf8f3 !important; color: #25211e !important; }
            .email-card { background: #ffffff !important; color: #25211e !important; }
        }
    </style>
</head>
<body class="email-page" dir="rtl" style="margin: 0; padding: 0; width: 100%; background: #fbf8f3; color: #25211e; -webkit-text-size-adjust: 100%;">
    <div class="preheader">@yield('preheader')</div>
    <table class="email-page" width="100%" role="presentation" cellpadding="0" cellspacing="0" style="width: 100%; background: #fbf8f3;">
        <tr>
            <td align="center" style="padding: 32px 12px;">
                <table class="email-shell" width="600" role="presentation" cellpadding="0" cellspacing="0" style="width: 600px; max-width: 600px;">
                    <tr>
                        <td align="center" style="padding: 0 0 20px;">
                            <table role="presentation" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td style="padding-left: 10px; vertical-align: middle;">
                                        <img src="{{ $logoCid }}" alt="شعار رحّال" width="56" height="56" style="width: 56px; height: 56px;">
                                    </td>
                                    <td style="vertical-align: middle; color: #25211e; font-size: 25px; font-weight: 700;">رحّال</td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td class="email-card content-cell" style="padding: 38px 42px; background: #ffffff; border: 1px solid #eadfd5; border-radius: 8px; text-align: right;">
                            @yield('content')
                        </td>
                    </tr>
                    <tr>
                        <td class="footer-cell" align="center" style="padding: 24px 32px 0; color: #6f655f; font-size: 12px; line-height: 1.8;">
                            <p style="margin: 0 0 8px;">للمساعدة: <a href="mailto:{{ config('rahal.support_email') }}" dir="ltr" style="color: #b94719; text-decoration: underline;">{{ config('rahal.support_email') }}</a></p>
                            <p style="margin: 0 0 8px;">
                                <a href="{{ $siteUrl }}/privacy" style="color: #6f655f;">سياسة الخصوصية</a>
                                &nbsp;·&nbsp;
                                <a href="{{ $siteUrl }}/terms" style="color: #6f655f;">شروط الاستخدام</a>
                                &nbsp;·&nbsp;
                                <a href="{{ $siteUrl }}/support" style="color: #6f655f;">الدعم</a>
                            </p>
                            <p style="margin: 0;">© {{ date('Y') }} رحّال. جميع الحقوق محفوظة.</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
