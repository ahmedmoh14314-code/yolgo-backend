<?php

/*
|--------------------------------------------------------------------------
| Seat request (booking) validation and lifecycle messages
|--------------------------------------------------------------------------
|
| Human-readable copy only. Machine-readable values (error `code`s, enum
| and status values, JSON field names) are never translated.
|
*/

return [
    'errors' => [
        'invalid_transition' => 'Bu işlem, talebin mevcut durumunda gerçekleştirilemez.',
        'trip_departed' => 'Bu yolculuğun zamanı geçti.',
        'not_enough_seats_for_count' => 'Bu sayı için yeterli boş koltuk yok.',
        'not_enough_seats' => 'Yeterli boş koltuk yok.',
        'cannot_cancel_after_start' => 'Yolculuk başladıktan veya sona erdikten sonra rezervasyon iptal edilemez.',
        'trip_unavailable' => 'Bu yolculuk taleplere açık değil.',
        'duplicate_active' => 'Bu yolculuk için zaten etkin bir talebiniz var.',
        'only_pending_can_be_accepted' => 'Yalnızca bekleyen talepler kabul edilebilir.',
        'only_pending_or_accepted_can_be_cancelled' => 'Yalnızca bekleyen veya kabul edilmiş talepler iptal edilebilir.',
    ],
    'validation' => [
        'trip_id_required' => 'Yolculuk kimliği zorunludur.',
        'trip_id_exists' => 'Seçilen yolculuk mevcut değil.',
    ],
];
