<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Presenters\PatientPresenter;
use App\Domains\Users\Models\User;

describe('PatientPresenter', function (): void {
    it('returns empty string for null patient name', function (): void {
        expect(PatientPresenter::fullName(null))->toBe('');
    });

    it('returns empty string for null patient initials', function (): void {
        expect(PatientPresenter::initials(null))->toBe('');
    });

    it('formats patient full name and initials from linked user', function (): void {
        $user = User::factory()->make([
            'first_name' => 'Sara',
            'middle_name' => null,
            'last_name' => 'Connor',
        ]);
        $patient = new Patient;
        $patient->setRelation('user', $user);

        expect(PatientPresenter::fullName($patient))->toBe('Sara Connor')
            ->and(PatientPresenter::initials($patient))->toBe('SC');
    });

    it('returns 0 age for null patient or missing date of birth', function (): void {
        expect(PatientPresenter::age(null))->toBe(0);

        $patient = new Patient;
        expect(PatientPresenter::age($patient))->toBe(0);

        $user = User::factory()->make(['date_of_birth' => null]);
        $patient->setRelation('user', $user);
        expect(PatientPresenter::age($patient))->toBe(0);
    });

    it('calculates correct age from linked user date of birth', function (): void {
        $user = User::factory()->make([
            'date_of_birth' => now()->subYears(30)->toDateString(),
        ]);
        $patient = new Patient;
        $patient->setRelation('user', $user);

        expect(PatientPresenter::age($patient))->toBe(30);
    });

    it('returns null phone for null patient or missing user phone', function (): void {
        expect(PatientPresenter::phone(null))->toBeNull();

        $patient = new Patient;
        expect(PatientPresenter::phone($patient))->toBeNull();

        $user = User::factory()->make(['phone' => null]);
        $patient->setRelation('user', $user);
        expect(PatientPresenter::phone($patient))->toBeNull();
    });

    it('returns user phone when present', function (): void {
        $user = User::factory()->make(['phone' => '+96170123456']);
        $patient = new Patient;
        $patient->setRelation('user', $user);

        expect(PatientPresenter::phone($patient))->toBe('+96170123456');
    });

    it('returns false for hasActiveCase when patient is null or unpersisted', function (): void {
        expect(PatientPresenter::hasActiveCase(null))->toBeFalse()
            ->and(PatientPresenter::hasActiveInjury(null))->toBeFalse();

        $unpersisted = new Patient;
        expect(PatientPresenter::hasActiveCase($unpersisted))->toBeFalse()
            ->and(PatientPresenter::hasActiveInjury($unpersisted))->toBeFalse();
    });

    it('uses loaded injuries relationship without executing queries when relation is loaded', function (): void {
        $patient = Patient::factory()->create();
        $injuryActive = new Injury(['status' => 'active']);
        $injuryClosed = new Injury(['status' => 'closed']);

        $patient->setRelation('injuries', collect([$injuryClosed]));
        expect(PatientPresenter::hasActiveCase($patient))->toBeFalse();

        $patient->setRelation('injuries', collect([$injuryClosed, $injuryActive]));
        expect(PatientPresenter::hasActiveCase($patient))->toBeTrue();
    });

    it('returns false for hasActiveInjury when injuries relation is not loaded (no queries)', function (): void {
        $patient = Patient::factory()->create();
        Injury::factory()->forPatient($patient)->create(['status' => 'active']);

        expect($patient->relationLoaded('injuries'))->toBeFalse()
            ->and(PatientPresenter::hasActiveInjury($patient->fresh()))->toBeFalse();
    });
});
