<?php

declare(strict_types=1);

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Exercises\Models\ExerciseImage;
use App\Domains\Finance\Database\Seeders\TransactionCategorySeeder;
use App\Domains\Finance\Enums\TransactionType;
use App\Domains\Finance\Models\Transaction;
use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use App\Domains\Notifications\Models\Notification;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Sessions\Models\SessionDocument;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Actions\CreateTherapistAction;
use App\Domains\Therapists\DTO\CreateTherapistDTO;
use App\Domains\Therapists\Enums\TherapistType;
use App\Domains\Therapists\Models\QuotaLimit;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Therapist\Therapists;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

describe('admin therapist delete guard — tightened blocking rules', function (): void {
    it('blocks confirmDeleteTherapist when the therapist has active patient relationships', function (): void {
        $admin = User::factory()->admin()->create();
        $profile = TherapistProfile::factory()->create();
        $patientUser = User::factory()->patient()->create();

        Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => (int) $profile->user_id,
        ]);

        $this->actingAs($admin);

        Livewire::test(Therapists::class)
            ->call('confirmDeleteTherapist', (int) $profile->id)
            ->assertNotified(
                FilamentNotification::make()
                    ->title('Cannot delete therapist')
                    ->body('This therapist has patient relationship records.')
                    ->danger(),
            );

        expect(TherapistProfile::query()->find($profile->id))->not->toBeNull()
            ->and(User::query()->find($profile->user_id))->not->toBeNull();
    });

    it('blocks confirmDeleteTherapist when only soft-deleted patient relationships remain', function (): void {
        $admin = User::factory()->admin()->create();
        $profile = TherapistProfile::factory()->create();
        $patientUser = User::factory()->patient()->create();

        $patient = Patient::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => (int) $profile->user_id,
        ]);
        $patient->delete();

        $this->actingAs($admin);

        Livewire::test(Therapists::class)
            ->call('confirmDeleteTherapist', (int) $profile->id)
            ->assertNotified(
                FilamentNotification::make()
                    ->title('Cannot delete therapist')
                    ->body('This therapist has patient relationship records.')
                    ->danger(),
            );

        expect(TherapistProfile::query()->find($profile->id))->not->toBeNull()
            ->and(User::query()->find($profile->user_id))->not->toBeNull();
    });

    it('blocks confirmDeleteTherapist when injury records exist with no patient relationships', function (): void {
        $admin = User::factory()->admin()->create();
        $profile = TherapistProfile::factory()->create();
        $patientUser = User::factory()->patient()->create();

        Injury::factory()->create([
            'user_id' => $patientUser->id,
            'therapist_id' => (int) $profile->user_id,
        ]);

        $this->actingAs($admin);

        Livewire::test(Therapists::class)
            ->call('confirmDeleteTherapist', (int) $profile->id)
            ->assertNotified(
                FilamentNotification::make()
                    ->title('Cannot delete therapist')
                    ->body('This therapist has clinical injury records.')
                    ->danger(),
            );

        expect(TherapistProfile::query()->find($profile->id))->not->toBeNull()
            ->and(User::query()->find($profile->user_id))->not->toBeNull();
    });

    it('blocks confirmDeleteTherapist when appointment records exist with no patients', function (): void {
        $admin = User::factory()->admin()->create();
        $profile = TherapistProfile::factory()->create();

        AppointmentSchedule::factory()
            ->guest()
            ->create(['therapist_id' => (int) $profile->user_id]);

        $this->actingAs($admin);

        Livewire::test(Therapists::class)
            ->call('confirmDeleteTherapist', (int) $profile->id)
            ->assertNotified(
                FilamentNotification::make()
                    ->title('Cannot delete therapist')
                    ->body('This therapist has appointment records.')
                    ->danger(),
            );

        expect(TherapistProfile::query()->find($profile->id))->not->toBeNull()
            ->and(User::query()->find($profile->user_id))->not->toBeNull();
    });

    it('blocks confirmDeleteTherapist when transaction records exist with no patients', function (): void {
        (new TransactionCategorySeeder())->run();

        $admin = User::factory()->admin()->create();
        $profile = TherapistProfile::factory()->create();

        $category = TransactionCategory::query()
            ->whereNull('therapist_id')
            ->where('type', TransactionType::Income->value)
            ->firstOrFail();

        Transaction::query()->create([
            'therapist_id' => (int) $profile->user_id,
            'transaction_category_id' => $category->id,
            'type' => TransactionType::Income->value,
            'description' => 'Walk-in consultation',
            'amount' => '150.00',
            'transaction_date' => now()->toDateString(),
        ]);

        $this->actingAs($admin);

        Livewire::test(Therapists::class)
            ->call('confirmDeleteTherapist', (int) $profile->id)
            ->assertNotified(
                FilamentNotification::make()
                    ->title('Cannot delete therapist')
                    ->body('This therapist has finance transaction records.')
                    ->danger(),
            );

        expect(TherapistProfile::query()->find($profile->id))->not->toBeNull()
            ->and(User::query()->find($profile->user_id))->not->toBeNull();
    });

    it('hard-deletes a zero-footprint therapist and cascades non-blocking rows', function (): void {
        Storage::fake('r2');

        $admin = User::factory()->admin()->create();
        $profile = TherapistProfile::factory()->create();
        $therapistUserId = (int) $profile->user_id;
        $profileId = (int) $profile->id;

        $quotaLimit = QuotaLimit::factory()->create(['therapist_id' => $therapistUserId]);
        $notification = Notification::factory()->create([
            'from_user_id' => $therapistUserId,
            'to_user_id' => $admin->id,
            'user_id' => $admin->id,
        ]);
        $activationToken = AccountActivationToken::query()->create([
            'user_id' => $therapistUserId,
            'token_hash' => hash('sha256', 'therapist-delete-guard-token'),
            'expires_at' => now()->addDay(),
        ]);

        $this->actingAs($admin);

        Livewire::test(Therapists::class)
            ->call('confirmDeleteTherapist', $profileId)
            ->assertNotified(
                FilamentNotification::make()
                    ->title('Therapist deleted')
                    ->success(),
            );

        expect(User::query()->find($therapistUserId))->toBeNull()
            ->and(TherapistProfile::query()->find($profileId))->toBeNull()
            ->and(QuotaLimit::query()->find($quotaLimit->id))->toBeNull()
            ->and(Notification::query()->find($notification->id))->toBeNull()
            ->and(AccountActivationToken::query()->find($activationToken->id))->toBeNull()
            ->and(Patient::withTrashed()->where('therapist_id', $therapistUserId)->exists())->toBeFalse()
            ->and(Injury::query()->where('therapist_id', $therapistUserId)->exists())->toBeFalse()
            ->and(AppointmentSchedule::query()->where('therapist_id', $therapistUserId)->exists())->toBeFalse()
            ->and(Transaction::query()->where('therapist_id', $therapistUserId)->exists())->toBeFalse()
            ->and(Storage::disk('r2')->allFiles())->toBe([]);
    });

    it('deletes every R2 object whose document metadata cascades with the therapist', function (): void {
        Storage::fake('r2');

        $admin = User::factory()->admin()->create();
        $profile = TherapistProfile::factory()->create();
        $therapistUserId = (int) $profile->user_id;
        $ownerProfile = TherapistProfile::factory()->create();
        $patient = makePatient((int) $ownerProfile->user_id);
        $injury = Injury::factory()->create([
            'user_id' => $patient->user_id,
            'therapist_id' => $ownerProfile->user_id,
        ]);
        $session = WorkoutSession::factory()->create([
            'injury_id' => $injury->id,
            'therapist_id' => $ownerProfile->user_id,
        ]);
        $exercise = Exercise::query()->create([
            'user_id' => $therapistUserId,
            'name' => 'Surviving Therapist Exercise',
            'is_default' => false,
            'is_active' => true,
        ]);

        $paths = [
            'patient' => 'patients/'.$therapistUserId.'/cascade.pdf',
            'injury' => 'injuries/'.$therapistUserId.'/cascade.pdf',
            'session' => 'sessions/'.$therapistUserId.'/cascade.pdf',
            'exercise' => 'exercises/'.$therapistUserId.'/cascade.pdf',
        ];
        $legacySharedPath = 'exercises/'.$therapistUserId.'/legacy-shared.png';

        foreach ($paths as $path) {
            Storage::disk('r2')->put($path, 'object-content', 'private');
        }
        Storage::disk('r2')->put($legacySharedPath, 'legacy-shared-content', 'private');

        $patientDocument = PatientDocument::query()->create([
            'user_id' => $patient->user_id,
            'uploaded_by' => $therapistUserId,
            'file_path' => $paths['patient'],
            'file_name' => 'cascade.pdf',
            'file_type' => 'pdf',
        ]);
        $injuryDocument = InjuryDocument::query()->create([
            'injury_id' => $injury->id,
            'uploaded_by' => $therapistUserId,
            'file_path' => $paths['injury'],
            'file_name' => 'cascade.pdf',
            'file_type' => 'pdf',
        ]);
        $sessionDocument = SessionDocument::query()->create([
            'session_id' => $session->id,
            'uploaded_by' => $therapistUserId,
            'file_url' => $paths['session'],
            'file_type' => 'pdf',
        ]);
        $exerciseDocument = ExerciseDocument::query()->create([
            'exercise_id' => $exercise->id,
            'uploaded_by' => $therapistUserId,
            'file_path' => $paths['exercise'],
            'file_name' => 'cascade.pdf',
            'file_type' => 'pdf',
            'category' => 'pdf',
        ]);
        $legacySharedDocument = ExerciseDocument::query()->create([
            'exercise_id' => $exercise->id,
            'uploaded_by' => $therapistUserId,
            'file_path' => $legacySharedPath,
            'file_name' => 'legacy-shared.png',
            'file_type' => 'png',
            'category' => 'image',
        ]);
        $legacyImage = ExerciseImage::query()->create([
            'exercise_id' => $exercise->id,
            'image_url' => $legacySharedPath,
            'order_idx' => 1,
        ]);

        $this->actingAs($admin);

        Livewire::test(Therapists::class)
            ->call('confirmDeleteTherapist', (int) $profile->id)
            ->assertNotified(
                FilamentNotification::make()
                    ->title('Therapist deleted')
                    ->success(),
            );

        expect(User::query()->find($therapistUserId))->toBeNull()
            ->and(PatientDocument::query()->find($patientDocument->id))->toBeNull()
            ->and(InjuryDocument::query()->find($injuryDocument->id))->toBeNull()
            ->and(SessionDocument::query()->find($sessionDocument->id))->toBeNull()
            ->and(ExerciseDocument::query()->find($exerciseDocument->id))->toBeNull()
            ->and(ExerciseDocument::query()->find($legacySharedDocument->id))->toBeNull()
            ->and(ExerciseImage::query()->find($legacyImage->id))->not->toBeNull()
            ->and(Exercise::query()->find($exercise->id)?->user_id)->toBeNull();

        foreach ($paths as $path) {
            Storage::disk('r2')->assertMissing($path);
        }
        Storage::disk('r2')->assertExists($legacySharedPath);
    });

    it('allows creating a new therapist with the same email and phone after hard delete', function (): void {
        $admin = User::factory()->admin()->create();
        $email = 'reuse.therapist@theralink.test';
        $phone = '+96170991234';
        $profile = TherapistProfile::factory()->create();
        $profileId = (int) $profile->id;

        $profile->user->update([
            'email' => $email,
            'phone' => $phone,
        ]);

        $this->actingAs($admin);

        Livewire::test(Therapists::class)
            ->call('confirmDeleteTherapist', $profileId)
            ->assertNotified(
                FilamentNotification::make()
                    ->title('Therapist deleted')
                    ->success(),
            );

        expect(User::query()->where('email', $email)->exists())->toBeFalse()
            ->and(User::query()->where('phone', $phone)->exists())->toBeFalse();

        $plan = SubscriptionPlan::factory()->create();

        $replacement = app(CreateTherapistAction::class)->execute(new CreateTherapistDTO(
            firstName: 'New',
            middleName: null,
            lastName: 'Therapist',
            email: $email,
            type: TherapistType::PhysicalTherapist,
            licenseNb: 'LIC-REUSE',
            phone: $phone,
            dateOfBirth: '1990-01-01',
            clinicAddress: 'Beirut',
            planId: (int) $plan->id,
            durationMonths: 1,
        ));

        expect($replacement)->toBeInstanceOf(TherapistProfile::class)
            ->and($replacement->user->email)->toBe($email)
            ->and($replacement->user->phone)->toBe($phone)
            ->and((int) $replacement->id)->not->toBe($profileId);
    });
});
