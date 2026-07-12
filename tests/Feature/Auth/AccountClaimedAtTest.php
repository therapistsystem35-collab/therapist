<?php

declare(strict_types=1);

use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;

describe('account_claimed_at — portal first-login stamp', function (): void {
    it('is null on a newly created patient before any login', function (): void {
        $patient = User::factory()->patient()->create();

        expect($patient->account_claimed_at)->toBeNull();
    });

    it('is stamped to now() on the patient first successful login', function (): void {
        Carbon::setTestNow('2026-06-20 10:00:00');

        $patient = User::factory()->patient()->create([
            'phone' => '+96171234567',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        $this->post('/login', withTurnstile([
            'email' => '+96171234567',
            'password' => 'password',
        ]))->assertRedirect('/patient-dashboard');

        $patient->refresh();

        expect($patient->account_claimed_at)->not->toBeNull()
            ->and($patient->account_claimed_at->toDateTimeString())->toBe('2026-06-20 10:00:00');

        Carbon::setTestNow();
    });

    it('does not change on a second login', function (): void {
        Carbon::setTestNow('2026-06-20 10:00:00');

        $patient = User::factory()->patient()->create([
            'phone' => '+96171234567',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        $this->post('/login', withTurnstile([
            'email' => '+96171234567',
            'password' => 'password',
        ]))->assertRedirect('/patient-dashboard');

        $patient->refresh();
        $firstClaimedAt = $patient->account_claimed_at;

        Carbon::setTestNow('2026-06-21 14:30:00');

        $this->post('/logout');

        $this->post('/login', withTurnstile([
            'email' => '+96171234567',
            'password' => 'password',
        ]))->assertRedirect('/patient-dashboard');

        $patient->refresh();

        expect($patient->account_claimed_at?->toDateTimeString())
            ->toBe($firstClaimedAt?->toDateTimeString());

        Carbon::setTestNow();
    });

    it('writes patient.account_claimed audit event once on first login', function (): void {
        $patient = User::factory()->patient()->create([
            'phone' => '+96171234567',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        $this->post('/login', withTurnstile([
            'email' => '+96171234567',
            'password' => 'password',
        ]))->assertRedirect('/patient-dashboard');

        expect(AuditLog::query()
            ->where('action', 'patient.account_claimed')
            ->where('entity_id', $patient->id)
            ->count()
        )->toBe(1);

        Carbon::setTestNow(now()->addSeconds(11));

        $this->post('/logout');

        $this->post('/login', withTurnstile([
            'email' => '+96171234567',
            'password' => 'password',
        ]))->assertRedirect('/patient-dashboard');

        expect(AuditLog::query()
            ->where('action', 'patient.account_claimed')
            ->where('entity_id', $patient->id)
            ->count()
        )->toBe(1);

        Carbon::setTestNow();
    });

    it('stamps account_claimed_at on therapist first login', function (): void {
        Carbon::setTestNow('2026-06-20 10:00:00');

        $therapist = User::factory()->therapist()->create([
            'email' => 'therapist@theralink.test',
            'password' => bcrypt('password'),
            'is_active' => true,
            'account_claimed_at' => null,
        ]);

        TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

        $this->post('/login', withTurnstile([
            'email' => 'therapist@theralink.test',
            'password' => 'password',
        ]))->assertRedirect('/physio-dashboard');

        $therapist->refresh();

        expect($therapist->account_claimed_at)->not->toBeNull()
            ->and($therapist->account_claimed_at->toDateTimeString())->toBe('2026-06-20 10:00:00');

        Carbon::setTestNow();
    });

    it('stamps account_claimed_at on admin first login', function (): void {
        Carbon::setTestNow('2026-06-20 10:00:00');

        $admin = User::factory()->admin()->create([
            'email' => 'admin@theralink.test',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        $this->post('/login', withTurnstile([
            'email' => 'admin@theralink.test',
            'password' => 'password',
        ]))->assertRedirect('/admin-dashboard');

        $admin->refresh();

        expect($admin->account_claimed_at)->not->toBeNull()
            ->and($admin->account_claimed_at->toDateTimeString())->toBe('2026-06-20 10:00:00');

        Carbon::setTestNow();
    });

    it('stamps account_claimed_at on guardian-only first login', function (): void {
        Carbon::setTestNow('2026-06-20 10:00:00');

        $guardian = User::factory()->patient()->create([
            'phone' => '+96179998888',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        $child = User::factory()->patient()->create(['phone' => null]);
        $profile = TherapistProfile::factory()->physicalTherapist()->create();

        $patient = Patient::factory()->create([
            'user_id' => $child->id,
            'therapist_id' => $profile->user_id,
        ]);

        GuardianPatient::factory()->create([
            'guardian_user_id' => $guardian->id,
            'patient_id' => $patient->id,
        ]);

        expect(Patient::query()->where('user_id', $guardian->id)->exists())->toBeFalse()
            ->and($guardian->account_claimed_at)->toBeNull();

        $this->post('/login', withTurnstile([
            'email' => '+96179998888',
            'password' => 'password',
        ]))->assertRedirect('/patient-dashboard');

        $guardian->refresh();

        expect($guardian->account_claimed_at)->not->toBeNull()
            ->and($guardian->account_claimed_at->toDateTimeString())->toBe('2026-06-20 10:00:00');

        Carbon::setTestNow();
    });
});
