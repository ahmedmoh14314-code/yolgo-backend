<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;

it('creates the otp_codes table with the expected columns', function () {
    expect(Schema::hasTable('otp_codes'))->toBeTrue();

    expect(Schema::hasColumns('otp_codes', [
        'id',
        'user_id',
        'phone',
        'code_hash',
        'attempts',
        'expires_at',
        'consumed_at',
        'created_at',
    ]))->toBeTrue();
});
