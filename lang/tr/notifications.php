<?php

/*
|--------------------------------------------------------------------------
| Push notification copy (FCM title/body)
|--------------------------------------------------------------------------
|
| Rendered in the RECIPIENT's locale (User::preferredLocale()), never the
| locale of the request that triggered the event. The `type` and id fields
| of the data payload are machine-readable and are never translated.
|
| Placeholders (:from, :to, :driver, :rider) never carry a Turkish case
| suffix, because the correct suffix depends on the inserted name.
|
*/

return [
    'trip_started' => [
        'title' => 'Yolculuğunuz başladı',
        'body' => 'Yolculuğunuz başladı.',
        'body_with_route' => ':from - :to yolculuğunuz başladı.',
    ],
    'trip_expired' => [
        'title' => 'Yolculuğun süresi doldu',
        'body' => 'Yolculuğunuz zamanında başlamadığı için süresi otomatik olarak doldu.',
        'body_with_route' => ':from - :to yolculuğunuz zamanında başlamadığı için süresi otomatik olarak doldu.',
    ],
    'trip_completed' => [
        'title' => 'Yolculuğunuz tamamlandı',
        'body' => 'İyi bir yolculuk geçirdiğinizi umuyoruz. Artık yolculuğu değerlendirebilirsiniz.',
    ],
    'trip_auto_completed' => [
        'title' => 'Yolculuk tamamlandı',
        'body' => 'Yolculuğunuz planlanan süresi sona erdiği için otomatik olarak tamamlandı.',
        'body_with_route' => ':from - :to yolculuğunuz planlanan süresi sona erdiği için otomatik olarak tamamlandı.',
    ],
    'trip_cancelled' => [
        'title' => 'Yolculuk iptal edildi',
        'body' => 'Sürücü yolculuğu iptal etti.',
        'body_with_driver' => 'Sürücü :driver yolculuğu iptal etti.',
    ],
    'seat_request_created' => [
        'title' => 'Yeni rezervasyon talebi',
        'body' => 'Yeni bir rezervasyon talebiniz var.',
        'body_with_rider' => 'Yolcu :rider yolculuğunuza katılmak istiyor.',
    ],
    'seat_request_accepted' => [
        'title' => 'Talebiniz kabul edildi',
        'body' => 'Rezervasyon talebiniz kabul edildi.',
        'body_with_driver' => 'Sürücü :driver rezervasyon talebinizi kabul etti.',
    ],
    'seat_request_rejected' => [
        'title' => 'Talebiniz reddedildi',
        'body' => 'Bu yolculuk için rezervasyon talebiniz kabul edilmedi.',
    ],
    'booking_withdrawn' => [
        'title' => 'Rezervasyon talebi geri çekildi',
        'body' => 'Yolcu, siz kabul etmeden önce rezervasyon talebini geri çekti.',
    ],
    'booking_cancelled' => [
        'title' => 'Rezervasyon iptal edildi',
        'body_by_rider' => 'Yolcu, yolculuk başlamadan önce rezervasyonunu iptal etti.',
        'body_by_driver' => 'Sürücü, yolculuk başlamadan önce rezervasyonunuzu iptal etti.',
    ],
    'new_message' => [
        'title' => 'Yeni mesaj',
        'body' => 'Yeni bir mesajınız var.',
    ],
];
