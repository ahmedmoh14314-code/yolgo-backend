<?php

declare(strict_types=1);

use App\Models\AdminUser;
use Illuminate\Support\Facades\Hash;

it('creates a super_admin via admin:create with a hashed password', function () {
    $this->artisan('admin:create', [
        '--first' => 'Ahmed',
        '--last' => 'Admin',
        '--email' => 'admin@yolgo.test',
        '--password' => 'secret12345',
        '--role' => 'super_admin',
    ])->assertSuccessful();

    $admin = AdminUser::where('email', 'admin@yolgo.test')->firstOrFail();

    expect($admin->role)->toBe('super_admin')
        ->and($admin->is_active)->toBeTrue()
        ->and($admin->password)->not->toBe('secret12345')
        ->and(Hash::check('secret12345', $admin->password))->toBeTrue();
});

it('defaults to super_admin when no role is given', function () {
    $this->artisan('admin:create', [
        '--first' => 'A',
        '--last' => 'B',
        '--email' => 'first@yolgo.test',
        '--password' => 'secret12345',
    ])->assertSuccessful();

    expect(AdminUser::where('email', 'first@yolgo.test')->firstOrFail()->role)
        ->toBe('super_admin');
});

it('rejects a duplicate admin email', function () {
    AdminUser::factory()->create(['email' => 'dupe@yolgo.test']);

    $this->artisan('admin:create', [
        '--first' => 'A',
        '--last' => 'B',
        '--email' => 'dupe@yolgo.test',
        '--password' => 'secret12345',
        '--role' => 'moderator',
    ])->assertFailed();

    expect(AdminUser::where('email', 'dupe@yolgo.test')->count())->toBe(1);
});

it('rejects an invalid role', function () {
    $this->artisan('admin:create', [
        '--first' => 'A',
        '--last' => 'B',
        '--email' => 'x@yolgo.test',
        '--password' => 'secret12345',
        '--role' => 'wizard',
    ])->assertFailed();

    expect(AdminUser::where('email', 'x@yolgo.test')->exists())->toBeFalse();
});

it('rejects a too-short password', function () {
    $this->artisan('admin:create', [
        '--first' => 'A',
        '--last' => 'B',
        '--email' => 'short@yolgo.test',
        '--password' => 'short',
        '--role' => 'moderator',
    ])->assertFailed();
});
