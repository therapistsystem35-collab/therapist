<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Livewire\AdminPatientModal;
use App\Filament\Physio\Livewire\PhysioPatientModal;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/**
 * Regression coverage for Add Patient modal search matching.
 *
 * Mirrors the production bug: guardian-only users (role=patient,
 * zero patients rows) were findable by phone via userByNormalizedPhone()
 * but invisible to name / email / DOB when directory search previously
 * scoped to whereHas('patient').
 */
function seedTherapistPair(): array
{
    $therapistAUser = User::factory()->therapist()->create();
    $therapistAProfile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistAUser->id]);

    $therapistBUser = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistBUser->id]);

    return [$therapistAProfile, $therapistBUser];
}

function createGuardianOnlyAccount(array $overrides = []): User
{
    return User::factory()->patient()->create(array_merge([
        'first_name' => 'guardain',
        'last_name' => 'test',
        'phone' => '+96181995013',
        'email' => 'guardain.test@example.com',
        'date_of_birth' => '1990-03-15',
    ], $overrides));
}

describe('physio add patient search — guardian-only accounts', function (): void {
    it('finds an existing account by exact first and last name when no patients row exists', function (): void {
        [, $therapistBUser] = seedTherapistPair();
        $existing = createGuardianOnlyAccount();

        $this->actingAs($therapistBUser);

        $component = Livewire::test(PhysioPatientModal::class)
            ->call('openAddModal')
            ->set('addForm_firstName', 'guardain')
            ->set('addForm_lastName', 'test')
            ->set('addForm_isClinicPatient', true)
            ->call('searchPatient')
            ->assertHasNoErrors()
            ->assertSet('searchState', 'results');

        $results = $component->get('searchResults');
        expect($results)->toHaveCount(1)
            ->and(EncryptedId::decode((string) $results[0]['encrypted_user_id']))->toBe((int) $existing->id);
    });

    it('finds an existing account by email when no patients row exists', function (): void {
        [, $therapistBUser] = seedTherapistPair();
        $existing = createGuardianOnlyAccount();

        $this->actingAs($therapistBUser);

        $component = Livewire::test(PhysioPatientModal::class)
            ->call('openAddModal')
            ->set('addForm_email', 'guardain.test@example.com')
            ->set('addForm_dob', '1990-03-15')
            ->set('addForm_isClinicPatient', true)
            ->call('searchPatient')
            ->assertHasNoErrors()
            ->assertSet('searchState', 'results');

        $results = $component->get('searchResults');
        expect($results)->toHaveCount(1)
            ->and(EncryptedId::decode((string) $results[0]['encrypted_user_id']))->toBe((int) $existing->id);
    });

    it('finds an existing account by exact date of birth when no patients row exists', function (): void {
        [, $therapistBUser] = seedTherapistPair();
        $existing = createGuardianOnlyAccount();

        $this->actingAs($therapistBUser);

        $component = Livewire::test(PhysioPatientModal::class)
            ->call('openAddModal')
            ->set('addForm_firstName', 'guardain')
            ->set('addForm_dob', '1990-03-15')
            ->set('addForm_isClinicPatient', true)
            ->call('searchPatient')
            ->assertHasNoErrors()
            ->assertSet('searchState', 'results');

        $results = $component->get('searchResults');
        expect($results)->toHaveCount(1)
            ->and(EncryptedId::decode((string) $results[0]['encrypted_user_id']))->toBe((int) $existing->id);
    });

    it('still finds an existing account by phone when no patients row exists', function (): void {
        [, $therapistBUser] = seedTherapistPair();
        $existing = createGuardianOnlyAccount();

        $this->actingAs($therapistBUser);

        $component = Livewire::test(PhysioPatientModal::class)
            ->call('openAddModal')
            ->set('addForm_phone', '+96181995013')
            ->set('addForm_isClinicPatient', true)
            ->call('searchPatient')
            ->assertHasNoErrors()
            ->assertSet('searchState', 'results');

        $results = $component->get('searchResults');
        expect($results)->toHaveCount(1)
            ->and(EncryptedId::decode((string) $results[0]['encrypted_user_id']))->toBe((int) $existing->id);
    });

    it('matches a stored 8-digit local number when searched with the legacy 7-digit local form', function (): void {
        [, $therapistBUser] = seedTherapistPair();
        $existing = createGuardianOnlyAccount([
            'phone' => '03123456',
        ]);

        $this->actingAs($therapistBUser);

        $component = Livewire::test(PhysioPatientModal::class)
            ->call('openAddModal')
            ->set('addForm_phone', '3123456')
            ->set('addForm_isClinicPatient', true)
            ->call('searchPatient')
            ->assertHasNoErrors()
            ->assertSet('addForm_phone', '03123456')
            ->assertSet('searchState', 'results');

        $results = $component->get('searchResults');
        expect($results)->toHaveCount(1)
            ->and(EncryptedId::decode((string) $results[0]['encrypted_user_id']))->toBe((int) $existing->id);
    });
});

describe('admin add patient search — guardian-only accounts', function (): void {
    it('finds an existing account by exact first and last name when no patients row exists', function (): void {
        $admin = User::factory()->admin()->create();
        $existing = createGuardianOnlyAccount([
            'first_name' => 'Admin',
            'last_name' => 'Guardian',
            'email' => 'admin.guardian@example.com',
        ]);

        $this->actingAs($admin);

        $component = Livewire::test(AdminPatientModal::class)
            ->call('resetAddModal')
            ->set('addForm_firstName', 'Admin')
            ->set('addForm_lastName', 'Guardian')
            ->set('addForm_isClinicPatient', true)
            ->call('searchPatient')
            ->assertHasNoErrors()
            ->assertSet('searchState', 'results');

        $results = $component->get('searchResults');
        expect($results)->toHaveCount(1)
            ->and($results[0]['user_id'])->toBe((int) $existing->id);
    });

    it('finds an existing account by email when no patients row exists', function (): void {
        $admin = User::factory()->admin()->create();
        $existing = createGuardianOnlyAccount([
            'first_name' => 'Email',
            'last_name' => 'Only',
            'email' => 'email.only@example.com',
            'date_of_birth' => '1985-07-22',
        ]);

        $this->actingAs($admin);

        $component = Livewire::test(AdminPatientModal::class)
            ->call('resetAddModal')
            ->set('addForm_email', 'email.only@example.com')
            ->set('addForm_dob', '1985-07-22')
            ->set('addForm_isClinicPatient', true)
            ->call('searchPatient')
            ->assertHasNoErrors()
            ->assertSet('searchState', 'results');

        $results = $component->get('searchResults');
        expect($results)->toHaveCount(1)
            ->and($results[0]['user_id'])->toBe((int) $existing->id);
    });

    it('finds an existing account by exact date of birth when no patients row exists', function (): void {
        $admin = User::factory()->admin()->create();
        $existing = createGuardianOnlyAccount([
            'first_name' => 'Dob',
            'last_name' => 'Match',
            'email' => 'dob.match@example.com',
            'date_of_birth' => '1978-11-30',
        ]);

        $this->actingAs($admin);

        $component = Livewire::test(AdminPatientModal::class)
            ->call('resetAddModal')
            ->set('addForm_firstName', 'Dob')
            ->set('addForm_dob', '1978-11-30')
            ->set('addForm_isClinicPatient', true)
            ->call('searchPatient')
            ->assertHasNoErrors()
            ->assertSet('searchState', 'results');

        $results = $component->get('searchResults');
        expect($results)->toHaveCount(1)
            ->and($results[0]['user_id'])->toBe((int) $existing->id);
    });

    it('still finds an existing account by phone when no patients row exists', function (): void {
        $admin = User::factory()->admin()->create();
        $existing = createGuardianOnlyAccount([
            'first_name' => 'Phone',
            'last_name' => 'Regress',
            'phone' => '+96170001234',
        ]);

        $this->actingAs($admin);

        $component = Livewire::test(AdminPatientModal::class)
            ->call('resetAddModal')
            ->set('addForm_phone', '+96170001234')
            ->set('addForm_firstName', 'Phone')
            ->set('addForm_isClinicPatient', true)
            ->call('searchPatient')
            ->assertHasNoErrors()
            ->assertSet('searchState', 'results');

        $results = $component->get('searchResults');
        expect($results)->toHaveCount(1)
            ->and($results[0]['user_id'])->toBe((int) $existing->id);
    });
});

describe('physio add patient search — accounts with patients rows', function (): void {
    it('finds a system user by name alone when phone is left blank', function (): void {
        [$therapistAProfile, $therapistBUser] = seedTherapistPair();

        $existing = User::factory()->patient()->create([
            'first_name' => 'Mariam',
            'last_name' => 'Khoury',
            'date_of_birth' => '1987-09-04',
            'phone' => '+96181000123',
        ]);
        Patient::factory()->create([
            'user_id' => $existing->id,
            'therapist_id' => $therapistAProfile->user_id,
        ]);

        $this->actingAs($therapistBUser);

        $component = Livewire::test(PhysioPatientModal::class)
            ->call('openAddModal')
            ->set('addForm_firstName', 'mariam')
            ->set('addForm_lastName', 'khoury')
            ->set('addForm_isClinicPatient', true)
            ->call('searchPatient')
            ->assertHasNoErrors()
            ->assertSet('searchState', 'results');

        $results = $component->get('searchResults');
        expect($results)->toHaveCount(1)
            ->and(EncryptedId::decode((string) $results[0]['encrypted_user_id']))->toBe((int) $existing->id)
            ->and($results[0]['already_mine'])->toBeFalse();
    });
});

describe('add patient search — SQL-bounded directory query', function (): void {
    it('limits the users query instead of hydrating every patient-role account', function (): void {
        [, $therapistBUser] = seedTherapistPair();

        foreach (range(1, 40) as $i) {
            User::factory()->patient()->create([
                'first_name' => 'Noise'.$i,
                'last_name' => 'Patient'.$i,
                'phone' => '+9618101'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
            ]);
        }

        $target = User::factory()->patient()->create([
            'first_name' => 'Target',
            'last_name' => 'Needle',
            'phone' => '+96181990001',
        ]);

        $sqlLog = [];
        DB::listen(function ($query) use (&$sqlLog): void {
            $sqlLog[] = strtolower((string) $query->sql);
        });

        $this->actingAs($therapistBUser);

        $component = Livewire::test(PhysioPatientModal::class)
            ->call('openAddModal')
            ->set('addForm_firstName', 'Target')
            ->set('addForm_lastName', 'Needle')
            ->set('addForm_isClinicPatient', true)
            ->call('searchPatient')
            ->assertHasNoErrors()
            ->assertSet('searchState', 'results');

        $results = $component->get('searchResults');
        expect($results)->toHaveCount(1)
            ->and(EncryptedId::decode((string) $results[0]['encrypted_user_id']))->toBe((int) $target->id);

        $directoryQueries = array_values(array_filter(
            $sqlLog,
            static fn (string $sql): bool => str_contains($sql, 'from "users"')
                && str_contains($sql, 'limit'),
        ));

        expect($directoryQueries)->not->toBeEmpty();

        $unboundedRoleHydrate = array_filter(
            $sqlLog,
            static fn (string $sql): bool => str_contains($sql, 'from "users"')
                && str_contains($sql, 'role')
                && ! str_contains($sql, 'limit')
                && ! str_contains($sql, 'where "id"'),
        );

        expect($unboundedRoleHydrate)->toBeEmpty();
    });
});
