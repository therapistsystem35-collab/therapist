<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('therapist_profiles')
            ->select('therapist_profiles.id', 'therapist_profiles.user_id', 'therapist_profiles.clinic_address')
            ->orderBy('therapist_profiles.id')
            ->chunkById(100, function ($profiles): void {
                foreach ($profiles as $profile) {
                    $existingDefault = DB::table('therapist_locations')
                        ->where('therapist_profile_id', $profile->id)
                        ->where('is_default', true)
                        ->exists();

                    if ($existingDefault) {
                        continue;
                    }

                    $phone = DB::table('users')
                        ->where('id', $profile->user_id)
                        ->value('phone');

                    $address = trim((string) ($profile->clinic_address ?? ''));
                    $phone = trim((string) ($phone ?? ''));

                    DB::table('therapist_locations')->insert([
                        'therapist_profile_id' => $profile->id,
                        'name' => 'Main Clinic',
                        'address' => $address !== '' ? $address : null,
                        'phone' => $phone !== '' ? $phone : null,
                        'is_default' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            });
    }

    public function down(): void
    {
        DB::table('therapist_locations')
            ->where('name', 'Main Clinic')
            ->where('is_default', true)
            ->delete();
    }
};
