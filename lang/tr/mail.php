<?php

/*
|--------------------------------------------------------------------------
| Transactional email copy
|--------------------------------------------------------------------------
|
| User-facing emails render in the recipient's locale (verification) or the
| requester's locale (password reset). Messages addressed to the Yolgo team
| (support / contact) always render in the default locale.
|
| Human-readable copy only. Machine-readable values are never translated.
|
*/

return [
    'brand' => 'Yolgo',
    'logo_alt' => 'Yolgo logosu',
    'footer' => [
        'help' => 'Yardıma mı ihtiyacınız var?',
        'privacy' => 'Gizlilik Politikası',
        'terms' => 'Kullanım Koşulları',
        'support' => 'Destek',
        'copyright' => '© :year Yolgo. Tüm hakları saklıdır.',
    ],
    'verify_email' => [
        'subject' => 'E-posta adresinizi doğrulayın - Yolgo',
        'preheader' => 'Yolgo\'yu kullanmaya devam etmek için e-posta adresinizi doğrulayın.',
        'heading' => 'E-posta adresinizi doğrulayın',
        'greeting' => 'Merhaba,',
        'intro' => 'E-posta adresinizi doğrulamak ve Yolgo\'yu kullanmaya devam etmek için aşağıdaki düğmeye tıklayın.',
        'text_intro' => 'E-posta adresinizi doğrulamak ve Yolgo\'yu kullanmaya devam etmek için aşağıdaki bağlantıyı kullanın:',
        'action' => 'E-posta adresini doğrula',
        'ignore' => 'Bir Yolgo hesabı oluşturmadıysanız bu e-postayı dikkate almayabilirsiniz.',
        'fallback' => 'Düğme çalışmıyorsa bu bağlantıyı kopyalayıp tarayıcınıza yapıştırın:',
    ],
    'password_reset' => [
        'subject' => 'Şifre sıfırlama kodunuz - Yolgo',
        'preheader' => 'Yolgo hesabınız için şifre sıfırlama kodu.',
        'heading' => 'Şifre sıfırlama kodu',
        'intro' => 'Şifrenizi sıfırlamak için aşağıdaki kodu kullanın. Kod 15 dakika geçerlidir.',
        'ignore' => 'Şifre sıfırlama talebinde bulunmadıysanız bu e-postayı dikkate almayabilirsiniz.',
    ],
    'labels' => [
        'name' => 'Ad',
        'email' => 'E-posta',
        'phone' => 'Telefon',
        'category' => 'Kategori',
        'subject' => 'Konu',
    ],
    'public_support' => [
        'subject' => 'Yolgo web sitesi | :category: :subject',
        'title' => 'Yeni destek mesajı',
        'preheader' => 'Yolgo web sitesi destek formundan yeni bir mesaj.',
        'heading' => 'Yolgo web sitesinden mesaj',
    ],
    'contact' => [
        'subject' => 'Bize ulaşın: :subject',
        'title' => 'Yeni iletişim mesajı',
        'preheader' => 'Kayıtlı bir Yolgo uygulaması kullanıcısından yeni bir mesaj.',
        'heading' => 'Yolgo uygulamasından mesaj',
    ],
];
