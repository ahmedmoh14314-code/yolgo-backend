<?php

/*
|--------------------------------------------------------------------------
| Admin API messages
|--------------------------------------------------------------------------
|
| Human-readable copy only. Machine-readable values (error `code`s, enum
| and status values, JSON field names) are never translated.
|
*/

return [
    'errors' => [
        'cannot_change_own_role' => 'Kendi hesabınızın rolünü değiştiremezsiniz.',
        'cannot_disable_self' => 'Kendi hesabınızı devre dışı bırakamazsınız.',
        'permanent_suspension_super_admin_only' => 'Bir hesabı yalnızca süper yönetici kalıcı olarak askıya alabilir.',
        'user_not_suspended' => 'Bu kullanıcı şu anda askıya alınmış değil.',
        'case_not_about_user' => 'Bu vaka bir kullanıcıyla ilgili değil.',
        'case_not_about_trip' => 'Bu vaka bir yolculukla ilgili değil.',
        'case_review_requires_open' => 'İnceleme yalnızca açık bir vakada başlatılabilir.',
        'case_already_closed' => 'Bu vaka zaten kapatılmış.',
    ],
    'two_factor' => [
        'no_pending_setup' => 'Onaylanacak bekleyen bir kurulum yok.',
        'invalid_code' => 'Kod hatalı.',
    ],
    'validation' => [
        'subject_not_found' => 'Seçilen kayıt mevcut değil.',
    ],
];
