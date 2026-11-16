<?php

/*
|--------------------------------------------------------------------------
| Driver rating messages
|--------------------------------------------------------------------------
|
| Human-readable copy only. Machine-readable values (error `code`s, enum
| and status values, JSON field names) are never translated.
|
*/

return [
    'errors' => [
        'self_rating' => 'Kendinizi değerlendiremezsiniz.',
        'not_your_booking' => 'Bu rezervasyon size ait değil.',
        'wrong_driver' => 'Bu rezervasyon bu sürücüye ait değil.',
        'not_accepted' => 'Değerlendirme yalnızca rezervasyon kabul edildikten sonra yapılabilir.',
        'trip_not_completed' => 'Değerlendirme yalnızca yolculuk tamamlandıktan sonra yapılabilir.',
    ],
    'validation' => [
        'seat_request_required' => 'Rezervasyon zorunludur.',
        'seat_request_exists' => 'Rezervasyon mevcut değil.',
        'rating_required' => 'Puan zorunludur.',
        'rating_in' => 'Puan 1 ile 5 arasında olmalıdır.',
        'comment_max' => 'Yorum 1000 karakterden uzun olamaz.',
    ],
];
