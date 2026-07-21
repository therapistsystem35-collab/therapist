<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Database\Seeder;

/**
 * Idempotent admin login only — no demo data, therapists, or patients.
 *
 * Email:    admin@example.com
 * Password: password
 * Panel:    /admin-dashboard
 *
 * php artisan db:seed --class=AdminAccountSeeder
 * php artisan db:seed --class=AdminNotificationTestSeeder
 */
class AdminAccountSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'admin@example.com'],
            [
                ...User::factory()->admin()->raw([
                    'first_name' => 'Admin',
                    'middle_name' => null,
                    'last_name' => 'User',
                    'email' => 'admin@example.com',
                ]),
                'role' => UserRole::Admin->value,
                'is_active' => true,
            ],
        );
    }
}
