<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Database\Seeder;

/**
 * Idempotent admin logins — no demo data, therapists, or patients.
 *
 * Password for all accounts: password
 * Panel: /admin-dashboard
 *
 * php artisan db:seed --class=AdminAccountSeeder
 * php artisan db:seed --class=AdminNotificationTestSeeder
 */
class AdminAccountSeeder extends Seeder
{
    /**
     * @var list<array{email: string, first_name: string, last_name: string}>
     */
    private const DEMO_ADMINS = [
        [
            'email' => 'admin@example.com',
            'first_name' => 'Admin',
            'last_name' => 'User',
        ],
        [
            'email' => 'admin2@example.com',
            'first_name' => 'Operations',
            'last_name' => 'Admin',
        ],
        [
            'email' => 'admin3@example.com',
            'first_name' => 'Support',
            'last_name' => 'Admin',
        ],
    ];

    public function run(): void
    {
        foreach (self::DEMO_ADMINS as $admin) {
            User::updateOrCreate(
                ['email' => $admin['email']],
                [
                    ...User::factory()->admin()->raw([
                        'first_name' => $admin['first_name'],
                        'middle_name' => null,
                        'last_name' => $admin['last_name'],
                        'email' => $admin['email'],
                    ]),
                    'role' => UserRole::Admin->value,
                    'is_active' => true,
                ],
            );
        }

        $this->command?->info('Seeded '.count(self::DEMO_ADMINS).' admin accounts (password: password).');
    }
}
