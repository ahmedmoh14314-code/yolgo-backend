<?php

declare(strict_types=1);

use App\Support\Phone\TurkishPhone;

it('normalizes common Turkish mobile formats to E.164', function (string $input) {
    expect(TurkishPhone::normalize($input))->toBe('+905321234567')
        ->and(TurkishPhone::isValid(TurkishPhone::normalize($input)))->toBeTrue();
})->with([
    'e164' => '+905321234567',
    'e164 spaced' => '+90 532 123 45 67',
    'international 00' => '0090 532 123 45 67',
    'country code without +' => '905321234567',
    'national with 0' => '0532 123 45 67',
    'national dashed' => '0532-123-45-67',
    'national with parentheses' => '(0532) 123 45 67',
    'subscriber only' => '5321234567',
]);

it('leaves non-Turkish-mobile input unchanged so validation rejects it', function (string $input) {
    expect(TurkishPhone::normalize($input))->toBe($input)
        ->and(TurkishPhone::isValid(TurkishPhone::normalize($input)))->toBeFalse();
})->with([
    'syrian' => '+963912345678',
    'istanbul landline' => '+902121234567',
    'too short' => '053212345',
    'too long' => '+9053212345678',
    'letters' => 'not-a-phone',
]);

it('handles null', function () {
    expect(TurkishPhone::normalize(null))->toBeNull()
        ->and(TurkishPhone::isValid(null))->toBeFalse();
});
