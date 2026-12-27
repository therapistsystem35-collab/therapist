<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Validation\ValidationException;

if (! function_exists('bookingSetupTherapist')) {
    /**
     * A physio therapist with `$locations` non deleted locations, signed in.
     *
     * @return array{0: User, 1: TherapistProfile, 2: list<TherapistLocation>}
     */
    function bookingSetupTherapist(int $locations = 1, array $userOverrides = []): array
    {
        $user = User::factory()->therapist()->create(array_merge([
            'first_name' => 'Rana',
            'middle_name' => null,
            'last_name' => 'Haddad',
            'phone' => '+9617'.random_int(1000000, 9999999),
        ], $userOverrides));
        $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

        $created = [];
        for ($i = 1; $i <= $locations; $i++) {
            $created[] = TherapistLocation::factory()->create([
                'therapist_profile_id' => $profile->id,
                'name' => "Clinic {$i}",
                'is_default' => $i === 1,
            ]);
        }

        test()->actingAs($user);

        return [$user, $profile, $created];
    }
}

if (! function_exists('bookingSetupValidationErrors')) {
    /**
     * Runs a closure expected to throw a ValidationException and returns its error bag.
     *
     * @return array<string, list<string>>
     */
    function bookingSetupValidationErrors(Closure $callback): array
    {
        try {
            $callback();
        } catch (ValidationException $e) {
            return $e->errors();
        }

        return [];
    }
}
