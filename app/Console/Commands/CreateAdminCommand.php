<?php

namespace App\Console\Commands;

use App\Models\Admin;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class CreateAdminCommand extends Command
{
    protected $signature = 'admin:create';
    protected $description = 'Create an admin or staff account';

    public function handle(): int
    {
        $name = trim((string) $this->ask('Admin name'));
        $email = strtolower(trim((string) $this->ask('Admin email')));
        $password = (string) $this->secret('Password (minimum 10 characters)');
        $confirmation = (string) $this->secret('Confirm password');

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('A valid name and email are required.');
            return self::FAILURE;
        }

        if (strlen($password) < 10 || !hash_equals($password, $confirmation)) {
            $this->error('Password must be at least 10 characters and both entries must match.');
            return self::FAILURE;
        }

        if (Admin::where('email', $email)->exists()) {
            $this->error('An admin account with this email already exists.');
            return self::FAILURE;
        }

        $role = Admin::count() === 0
            ? 'super_admin'
            : $this->choice('Choose staff role', ['manager', 'catalog_manager', 'order_manager', 'support'], 'support');

        Admin::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'role' => $role,
            'permissions' => $role === 'manager'
                ? ['dashboard.view', 'catalog.manage', 'inventory.manage', 'orders.manage', 'customers.view', 'reports.view', 'coupons.manage']
                : ($role === 'catalog_manager'
                    ? ['dashboard.view', 'catalog.manage', 'inventory.manage']
                    : ($role === 'order_manager'
                        ? ['dashboard.view', 'orders.manage', 'customers.view']
                        : ['dashboard.view', 'customers.view'])),
            'is_active' => true,
        ]);

        $this->info("Admin account created with role: {$role}");
        return self::SUCCESS;
    }
}
