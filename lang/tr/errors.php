<?php

/*
|--------------------------------------------------------------------------
| API error envelope messages (bootstrap/app.php, middleware)
|--------------------------------------------------------------------------
|
| Human-readable copy only. Machine-readable values (error `code`s, enum
| and status values, JSON field names) are never translated.
|
*/

return [
    'validation_error' => 'Gönderilen veriler geçersiz.',
    'unauthenticated' => 'Bu işlem için giriş yapmanız gerekiyor.',
    'invalid_google_token' => 'Google hesabınız doğrulanamadı. Lütfen tekrar deneyin.',
    'forbidden' => 'Bu işlem için yetkiniz yok.',
    'not_found' => 'İstenen sayfa veya kaynak bulunamadı.',
    'rate_limited' => 'Çok fazla deneme yapıldı. Lütfen daha sonra tekrar deneyin.',
    'idempotency_conflict' => 'Bu idempotency anahtarı farklı bir istekle zaten kullanılmış.',
    'account_disabled' => 'Bu yönetici hesabı devre dışı.',
    'account_suspended' => 'Bu hesap askıya alındı. Daha fazla bilgi için lütfen destek ekibiyle iletişime geçin.',
    'state_conflict' => 'Bu işlem mevcut durumda tamamlanamaz.',
    'cannot_book_with_active_trip' => 'Sürücü olarak etkin bir yolculuğunuz varken başka bir yolculuk için rezervasyon yapamazsınız. Önce yolculuğunuzu tamamlayın veya iptal edin.',
    'driver_not_eligible' => 'Yolculuk yayınlamadan önce lütfen profilinizi tamamlayın.',
    'internal_error' => 'Beklenmeyen bir hata oluştu.',
    'idempotency_key_required' => 'Bu istek için Idempotency-Key başlığı zorunludur.',
];
