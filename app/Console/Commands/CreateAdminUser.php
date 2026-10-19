<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AdminUser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * Bootstrap an admin-panel account from the server CLI.
 *
 * The intended use is creating the FIRST super_admin (there is no
 * self-registration); thereafter super_admins create other admins from the
 * panel (Phase 5). All fields can be passed as options for non-interactive
 * use, or the command prompts for any that are missing.
 *
 *   php artisan admin:create
 *   php artisan admin:create --first=Ahmed --last=Rahal \
 *       --email=admin@rakeb.app --password=secret123 --role=super_admin
 */
final class CreateAdminUser extends Command
{
    protected $signature = 'admin:create
        {--first= : First name}
        {--last= : Last name}
        {--email= : Login email (must be unique)}
        {--password= : Password (min 8 characters)}
        {--role=super_admin : super_admin|moderator}';

    protected $description = 'Create an admin-panel account (bootstrap the first super_admin).';

    public function handle(): int
    {
        $data = [
            'first' => $this->option('first') ?? $this->ask('First name'),
            'last' => $this->option('last') ?? $this->ask('Last name'),
            'email' => $this->option('email') ?? $this->ask('Email'),
            'password' => $this->option('password') ?? $this->secret('Password (min 8 characters)'),
            'role' => (string) ($this->option('role') ?: AdminUser::ROLE_SUPER_ADMIN),
        ];

        $validator = Validator::make($data, [
            'first' => ['required', 'string', 'max:100'],
            'last' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', 'unique:admin_users,email'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', 'in:'.implode(',', AdminUser::ROLES)],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $admin = AdminUser::create([
            'first_name' => $data['first'],
            'last_name' => $data['last'],
            'email' => $data['email'],
            'password' => $data['password'], // hashed via the model cast
            'role' => $data['role'],
            'is_active' => true,
        ]);

        $this->info("Admin #{$admin->id} created: {$admin->email} ({$admin->role}).");

        return self::SUCCESS;
    }
}
