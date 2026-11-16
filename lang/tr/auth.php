<?php

/*
|--------------------------------------------------------------------------
| Authentication, registration, OTP, password and email verification
|--------------------------------------------------------------------------
|
| Human-readable copy only. Machine-readable values (error `code`s, enum
| and status values, JSON field names) are never translated.
|
*/

return [
    'validation' => [
        'email_required' => 'E-posta adresi zorunludur.',
        'email_invalid' => 'E-posta adresi geçersiz.',
        'password_required' => 'Şifre zorunludur.',
        'account_type_required' => 'Hesap türü zorunludur.',
        'account_type_in' => 'Hesap türü yolcu veya sürücü olmalıdır.',
        'first_name_required' => 'Ad zorunludur.',
        'last_name_required' => 'Soyad zorunludur.',
        'email_taken' => 'Bu e-posta adresi zaten kullanılıyor.',
        'phone_required' => 'Telefon numarası zorunludur.',
        'phone_international' => 'Geçerli bir Türkiye cep telefonu numarası girin, örneğin +90 532 123 45 67.',
        'phone_taken' => 'Bu telefon numarası zaten kullanılıyor.',
        'password_min' => 'Şifre en az 8 karakter olmalıdır.',
        'password_confirmed' => 'Şifre onayı eşleşmiyor.',
        'google_token_required' => 'Google belirteci zorunludur.',
        'google_token_invalid' => 'Google belirteci geçersiz.',
        'email_enter_valid' => 'Geçerli bir e-posta adresi girin.',
        'email_used_by_another' => 'Bu e-posta adresi başka bir hesap tarafından kullanılıyor.',
        'email_too_long' => 'E-posta adresi çok uzun.',
        'otp_required' => 'Doğrulama kodu zorunludur.',
        'otp_format' => 'Doğrulama kodu 6 haneli olmalıdır.',
        'device_token_required' => 'Cihaz belirteci zorunludur.',
        'platform_required' => 'Cihaz platformu zorunludur.',
        'platform_in' => 'Cihaz platformu ios veya android olmalıdır.',
        'first_name_too_long' => 'Ad çok uzun.',
        'last_name_too_long' => 'Soyad çok uzun.',
        'phone_invalid' => 'Geçerli bir Türkiye cep telefonu numarası girin, örneğin +90 532 123 45 67.',
        'reset_code_required' => 'Sıfırlama kodu zorunludur.',
        'reset_code_format' => 'Kod 6 haneli olmalıdır.',
        'new_password_required' => 'Yeni şifre zorunludur.',
        'current_password_required' => 'Mevcut şifre zorunludur.',
        'password_different' => 'Yeni şifre mevcut şifreden farklı olmalıdır.',
    ],
    'password_reset' => [
        'invalid_code' => 'Kod hatalı veya süresi dolmuş. Kodu kontrol edin ya da yeni bir kod isteyin.',
        'code_sent' => 'Bu e-posta adresi sistemimizde kayıtlıysa sıfırlama kodunu içeren bir e-posta alacaksınız.',
        'too_many_attempts' => 'Çok fazla deneme yapıldı. Lütfen yeni bir kod isteyin.',
        'account_not_found' => 'Hesap bulunamadı.',
        'reset_success' => 'Şifreniz güncellendi. Artık giriş yapabilirsiniz.',
    ],
    'password_change' => [
        'no_current_password' => 'Bu hesabın mevcut şifresini buradan değiştiremezsiniz. Yeni bir şifre belirlemek için e-posta ile şifre sıfırlamayı kullanın.',
        'current_password_incorrect' => 'Mevcut şifre hatalı.',
        'success' => 'Şifreniz güncellendi.',
    ],
    'otp' => [
        'invalid' => 'Doğrulama kodu hatalı.',
        'expired' => 'Doğrulama kodunun süresi doldu. Yeni bir kod isteyin.',
        'too_many_attempts' => 'Çok fazla deneme yapıldı. Yeni bir kod isteyin.',
        'not_found' => 'Etkin bir doğrulama kodu yok. Yeni bir kod isteyin.',
    ],
    'email_verification' => [
        'success_title' => 'E-posta doğrulandı',
        'success_headline' => 'Doğrulama başarılı',
        'success_body' => 'E-posta adresiniz onaylandı. Artık uygulamaya dönüp devam edebilirsiniz.',
        'already_title' => 'E-posta zaten doğrulanmış',
        'already_headline' => 'Zaten doğrulanmış',
        'already_body' => 'E-posta adresiniz zaten doğrulanmış. Uygulamaya dönebilirsiniz.',
        'invalid_title' => 'Geçersiz bağlantı',
        'invalid_headline' => 'Doğrulama başarısız',
        'invalid_body' => 'Bu bağlantı geçersiz veya süresi dolmuş. Uygulamayı açıp yeni bir doğrulama bağlantısı isteyin.',
    ],
    'change_email' => [
        'already_verified' => 'E-posta adresiniz zaten doğrulanmış ve buradan değiştirilemez.',
        'same_email' => 'Bu, mevcut e-posta adresiniz. Farklı bir adres girin.',
        'taken' => 'Bu e-posta adresi başka bir hesap tarafından kullanılıyor.',
    ],
    'failed' => 'Bu bilgiler kayıtlarımızla eşleşmiyor.',
    'password' => 'Girilen şifre hatalı.',
    'throttle' => 'Çok fazla giriş denemesi yapıldı. Lütfen :seconds saniye sonra tekrar deneyin.',
];
