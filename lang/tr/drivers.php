<?php

/*
|--------------------------------------------------------------------------
| Driver profile, vehicle and photo messages
|--------------------------------------------------------------------------
|
| Human-readable copy only. Machine-readable values (error `code`s, enum
| and status values, JSON field names) are never translated.
|
*/

return [
    'errors' => [
        'vehicle_required' => 'Lütfen önce araç bilgilerinizi ekleyin.',
        'no_vehicle' => 'Kayıtlı bir aracınız yok.',
        'drivers_only' => 'Bu işlem yalnızca sürücüler için kullanılabilir.',
        'max_photos' => 'En fazla fotoğraf sayısına ulaştınız (:max).',
    ],
    'validation' => [
        'photo_max_size' => 'Fotoğraf 5 MB\'tan büyük olmamalıdır.',
        'photo_invalid_format' => 'Fotoğraf biçimi geçersiz.',
        'photo_mimes' => 'Fotoğraf jpeg, png veya webp biçiminde olmalıdır.',
        'photo_valid_image' => 'Dosya geçerli bir jpeg, png veya webp görseli olmalıdır.',
        'make_required' => 'Araç markası zorunludur.',
        'model_required' => 'Araç modeli zorunludur.',
        'color_required' => 'Araç rengi zorunludur.',
        'seat_count_required' => 'Koltuk sayısı zorunludur.',
        'seat_count_min' => 'Koltuk sayısı en az 1 olmalıdır.',
        'seat_count_max' => 'Koltuk sayısı 8\'den fazla olmamalıdır.',
        'year_min' => 'Model yılı 1990\'dan sonra olmalıdır.',
        'features_array' => 'Özellikler biçimi geçersiz.',
        'features_in' => 'Seçilen özelliklerden biri kabul edilmiyor.',
        'photo_required' => 'Fotoğraf zorunludur.',
        'photo_image' => 'Dosya bir görsel olmalıdır.',
        'photo_name_required' => 'Dosya adı zorunludur.',
        'photo_kind_required' => 'Fotoğraf türü zorunludur.',
        'photo_kind_in' => 'Fotoğraf türü geçersiz.',
        'vehicle_photo_required' => 'Araç fotoğrafı zorunludur.',
    ],
];
