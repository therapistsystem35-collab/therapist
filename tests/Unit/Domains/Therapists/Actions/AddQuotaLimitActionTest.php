<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Storage\Models\FileUsage;
use App\Domains\Therapists\Actions\AddQuotaLimitAction;
use App\Domains\Therapists\Actions\RemoveQuotaLimitAction;
use App\Domains\Therapists\DTO\AddQuotaLimitData;
use App\Domains\Therapists\DTO\RemoveQuotaLimitData;
use App\Domains\Therapists\Enums\QuotaLimitType;
use App\Domains\Therapists\Models\QuotaLimit;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

it('records patient quota limit and increments max_patients', function (): void {
    $profile = TherapistProfile::factory()->create(['max_patients' => 80]);

    $record = app(AddQuotaLimitAction::class)->execute(new AddQuotaLimitData(
        therapistProfileId: (int) $profile->id,
        therapistUserId: (int) $profile->user_id,
        type: QuotaLimitType::Patients,
        nb: 20,
        note: 'Test note',
    ));

    $profile->refresh();

    expect($record)->toBeInstanceOf(QuotaLimit::class)
        ->and($record->number)->toBe(20)
        ->and($record->type)->toBe('patients')
        ->and($profile->max_patients)->toBe(100);
});

it('records storage quota limit and increments max_storage', function (): void {
    $profile = TherapistProfile::factory()->create(['max_storage' => 5120]);

    app(AddQuotaLimitAction::class)->execute(new AddQuotaLimitData(
        therapistProfileId: (int) $profile->id,
        therapistUserId: (int) $profile->user_id,
        type: QuotaLimitType::Storage,
        nb: 1024,
        note: null,
    ));

    expect($profile->fresh()->max_storage)->toBe(6144);
});

it('removes patient quota and decrements max_patients when usage still fits', function (): void {
    $profile = TherapistProfile::factory()->create(['max_patients' => 150]);

    $record = QuotaLimit::factory()->create([
        'therapist_id' => $profile->user_id,
        'type' => QuotaLimitType::Patients->value,
        'number' => 50,
    ]);

    Patient::factory()->count(90)->create([
        'therapist_id' => $profile->user_id,
    ]);

    app(RemoveQuotaLimitAction::class)->execute(new RemoveQuotaLimitData(
        therapistProfileId: (int) $profile->id,
        therapistUserId: (int) $profile->user_id,
        quotaLimitId: (int) $record->id,
    ));

    expect($profile->fresh()->max_patients)->toBe(100)
        ->and(QuotaLimit::query()->whereKey($record->id)->exists())->toBeFalse();
});

it('rejects removing patient quota when current patients would exceed reduced limit', function (): void {
    $profile = TherapistProfile::factory()->create(['max_patients' => 150]);

    $record = QuotaLimit::factory()->create([
        'therapist_id' => $profile->user_id,
        'type' => QuotaLimitType::Patients->value,
        'number' => 50,
    ]);

    Patient::factory()->count(120)->create([
        'therapist_id' => $profile->user_id,
    ]);

    expect(fn () => app(RemoveQuotaLimitAction::class)->execute(new RemoveQuotaLimitData(
        therapistProfileId: (int) $profile->id,
        therapistUserId: (int) $profile->user_id,
        quotaLimitId: (int) $record->id,
    )))->toThrow(\DomainException::class, 'Cannot remove this +50 patient increase');

    expect($profile->fresh()->max_patients)->toBe(150)
        ->and(QuotaLimit::query()->whereKey($record->id)->exists())->toBeTrue();
});

it('rejects removing quota that belongs to another therapist', function (): void {
    $profile = TherapistProfile::factory()->create(['max_patients' => 150]);
    $other = TherapistProfile::factory()->create(['max_patients' => 200]);

    $record = QuotaLimit::factory()->create([
        'therapist_id' => $other->user_id,
        'type' => QuotaLimitType::Patients->value,
        'number' => 25,
    ]);

    expect(fn () => app(RemoveQuotaLimitAction::class)->execute(new RemoveQuotaLimitData(
        therapistProfileId: (int) $profile->id,
        therapistUserId: (int) $profile->user_id,
        quotaLimitId: (int) $record->id,
    )))->toThrow(\DomainException::class, 'Quota increase not found for this therapist.');
});

it('rejects removing storage quota when used storage would exceed reduced limit', function (): void {
    $profile = TherapistProfile::factory()->create(['max_storage' => 2048]);

    $record = QuotaLimit::factory()->create([
        'therapist_id' => $profile->user_id,
        'type' => QuotaLimitType::Storage->value,
        'number' => 1024,
    ]);

    $patientUser = User::factory()->patient()->create();

    FileUsage::query()->create([
        'user_id' => $patientUser->id,
        'uploaded_by' => $profile->user_id,
        'source_type' => 'patient_document',
        'source_id' => 1,
        'file_name' => 'large.pdf',
        'file_size' => 1500 * 1024 * 1024,
        'file_path' => 'patients/1/large.pdf',
    ]);

    expect(fn () => app(RemoveQuotaLimitAction::class)->execute(new RemoveQuotaLimitData(
        therapistProfileId: (int) $profile->id,
        therapistUserId: (int) $profile->user_id,
        quotaLimitId: (int) $record->id,
    )))->toThrow(\DomainException::class, 'Cannot remove this +1024 MB storage increase');

    expect($profile->fresh()->max_storage)->toBe(2048)
        ->and(QuotaLimit::query()->whereKey($record->id)->exists())->toBeTrue();
});
