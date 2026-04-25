<?php

namespace Database\Seeders;

use App\Domains\Users\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Admin account (role = admin, type = null)
        User::factory()->admin()->create([
            'name' => 'Admin User',
            'email' => 'admin@example.com',
        ]);

        // Physio therapist account (role = therapist, type = physio)
        User::factory()->therapist('physio')->create([
            'name' => 'Physio Therapist',
            'email' => 'physio@example.com',
        ]);
    }
}
