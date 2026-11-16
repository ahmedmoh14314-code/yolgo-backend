<?php

/*
|--------------------------------------------------------------------------
| Contact and public support forms
|--------------------------------------------------------------------------
|
| Human-readable copy only. Machine-readable values (error `code`s, enum
| and status values, JSON field names) are never translated.
|
*/

return [
    'validation' => [
        'subject_required' => 'Konu zorunludur.',
        'subject_too_long' => 'Konu çok uzun.',
        'message_required' => 'Mesaj zorunludur.',
        'message_too_long' => 'Mesaj çok uzun.',
        'name_required' => 'Ad zorunludur.',
        'name_too_long' => 'Ad çok uzun.',
        'email_required' => 'E-posta adresi zorunludur.',
        'email_invalid' => 'Geçerli bir e-posta adresi girin.',
        'category_required' => 'Bir talep türü seçin.',
        'category_invalid' => 'Talep türü geçersiz.',
        'subject_invalid_characters' => 'Konu geçersiz karakterler içeriyor.',
        'details_required' => 'Lütfen talebinizi açıklayın.',
        'message_too_short' => 'Size yardımcı olabilmemiz için lütfen yeterli ayrıntı ekleyin.',
        'submission_failed' => 'Talebiniz gönderilemedi.',
    ],
    'contact_sent' => 'Mesajınız gönderildi. En kısa sürede size dönüş yapacağız.',
    'categories' => [
        'safety' => 'Güvenlik veya kötüye kullanım bildirimi',
        'account_deletion' => 'Hesap ve veri silme',
        'privacy' => 'Gizlilik ve veriler',
        'other' => 'Diğer talep',
        'support' => 'Teknik destek',
    ],
    'public_sent' => 'Mesajınızı aldık. Yolgo ekibi mesajınızı inceleyip e-posta ile yanıt verecek.',
];
