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
        'vehicle_required' => 'Please add your vehicle details first.',
        'no_vehicle' => 'You do not have a registered vehicle.',
        'drivers_only' => 'This action is only available to drivers.',
        'max_photos' => 'You have reached the maximum number of photos (:max).',
    ],
    'validation' => [
        'photo_max_size' => 'The photo must not be larger than 5 MB.',
        'photo_invalid_format' => 'The photo format is invalid.',
        'photo_mimes' => 'The photo must be a jpeg, png or webp image.',
        'photo_valid_image' => 'The file must be a valid jpeg, png or webp image.',
        'make_required' => 'The vehicle make is required.',
        'model_required' => 'The vehicle model is required.',
        'color_required' => 'The vehicle colour is required.',
        'seat_count_required' => 'The number of seats is required.',
        'seat_count_min' => 'The number of seats must be at least 1.',
        'seat_count_max' => 'The number of seats must not be more than 8.',
        'year_min' => 'The model year must be after 1990.',
        'features_array' => 'The features format is invalid.',
        'features_in' => 'One of the selected features is not allowed.',
        'photo_required' => 'A photo is required.',
        'photo_image' => 'The file must be an image.',
        'photo_name_required' => 'The file name is required.',
        'photo_kind_required' => 'The photo type is required.',
        'photo_kind_in' => 'The photo type is invalid.',
        'vehicle_photo_required' => 'A vehicle photo is required.',
    ],
];
