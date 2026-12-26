<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Presenters\TherapistProfilePresenter;
use App\Domains\Users\Models\User;

describe('TherapistProfilePresenter', function (): void {
    it('returns override reminder_display_name when set', function (): void {
        $profile = new TherapistProfile(['reminder_display_name' => 'Dr. Smith Clinic']);

        expect(TherapistProfilePresenter::reminderDisplayName($profile))->toBe('Dr. Smith Clinic');
    });

    it('falls back to linked user name when reminder_display_name is not set', function (): void {
        $user = User::factory()->make([
            'first_name' => 'John',
            'middle_name' => null,
            'last_name' => 'Doe',
        ]);
        $profile = new TherapistProfile;
        $profile->setRelation('user', $user);

        expect(TherapistProfilePresenter::reminderDisplayName($profile))->toBe('Dr. John Doe');
    });

    it('falls back to fallbackUser when profile user is missing', function (): void {
        $profile = new TherapistProfile;
        $fallbackUser = User::factory()->make([
            'first_name' => 'Jane',
            'middle_name' => null,
            'last_name' => 'Roe',
        ]);

        expect(TherapistProfilePresenter::reminderDisplayName($profile, $fallbackUser))->toBe('Dr. Jane Roe');
    });

    it('returns Therapist when profile and fallback user are null or have empty names', function (): void {
        expect(TherapistProfilePresenter::reminderDisplayName(null))->toBe('Therapist');

        $profile = new TherapistProfile;
        expect(TherapistProfilePresenter::reminderDisplayName($profile))->toBe('Therapist');
    });

    it('returns null phone when profile is null or user has no phone', function (): void {
        expect(TherapistProfilePresenter::phone(null))->toBeNull();

        $profile = new TherapistProfile;
        expect(TherapistProfilePresenter::phone($profile))->toBeNull();

        $user = User::factory()->make(['phone' => null]);
        $profile->setRelation('user', $user);
        expect(TherapistProfilePresenter::phone($profile))->toBeNull();
    });

    it('returns user phone when profile has linked user with phone', function (): void {
        $user = User::factory()->make(['phone' => '+9613123456']);
        $profile = new TherapistProfile;
        $profile->setRelation('user', $user);

        expect(TherapistProfilePresenter::phone($profile))->toBe('+9613123456');
    });
});
