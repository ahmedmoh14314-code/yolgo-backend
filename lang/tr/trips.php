<?php

/*
|--------------------------------------------------------------------------
| Trip validation and trip lifecycle messages
|--------------------------------------------------------------------------
|
| Human-readable copy only. Machine-readable values (error `code`s, enum
| and status values, JSON field names) are never translated.
|
*/

return [
    'errors' => [
        'invalid_transition' => 'Bu işlem, yolculuğun mevcut durumunda gerçekleştirilemez.',
        'already_cancelled' => 'Yolculuk zaten iptal edilmiş.',
        'already_completed' => 'Yolculuk zaten tamamlanmış.',
        'ended_cannot_edit' => 'Bu yolculuk sona erdi ve artık düzenlenemez.',
        'edit_window_closed' => 'Kalkışa 4 saatten az kala yolculuk düzenlenemez.',
        'seats_exceed_capacity' => 'Koltuk sayısı araç kapasitesini aşamaz.',
        'seats_below_accepted' => 'Koltuk sayısı kabul edilen yolcu sayısından az olamaz.',
        'expired_cannot_cancel' => 'Bu yolculuğun süresi doldu ve iptal edilemez.',
        'active_cannot_cancel' => 'Devam etmekte olan bir yolculuk iptal edilemez.',
        'cannot_start' => 'Bu yolculuk başlatılamaz.',
        'not_in_progress' => 'Bu yolculuk şu anda devam etmiyor.',
    ],
    'validation' => [
        'origin_city_required' => 'Kalkış ili zorunludur.',
        'origin_area_required' => 'Kalkış bölgesi zorunludur.',
        'destination_city_required' => 'Varış ili zorunludur.',
        'destination_area_required' => 'Varış bölgesi zorunludur.',
        'city_unknown' => 'Listeden bir il seçin.',
        'same_city' => 'Varış ili kalkış ilinden farklı olmalıdır.',
        'departure_at_required' => 'Kalkış saati zorunludur.',
        'departure_at_future' => 'Kalkış saati ileri bir zaman olmalıdır.',
        'available_seats_required' => 'Boş koltuk sayısı zorunludur.',
        'available_seats_min' => 'Koltuk sayısı en az 1 olmalıdır.',
        'available_seats_capacity' => 'Koltuk sayısı araç kapasitesini aşamaz.',
        'price_required' => 'Fiyat zorunludur.',
        'price_min' => 'Fiyat en az 1 olmalıdır.',
        'price_max' => 'Fiyat izin verilen üst sınırı aşıyor.',
        'currency_unsupported' => 'Bu para birimi desteklenmiyor.',
        'notes_max' => 'Notlar 500 karakterden uzun olamaz.',
        'price_integer' => 'Fiyat tam sayı olmalıdır.',
        'price_positive' => 'Fiyat sıfırdan büyük olmalıdır.',
        'available_seats_integer' => 'Koltuk sayısı tam sayı olmalıdır.',
        'available_seats_max' => 'Koltuk sayısı 10\'dan fazla olamaz.',
        'departure_at_date' => 'Tarih biçimi geçersiz.',
    ],
];
