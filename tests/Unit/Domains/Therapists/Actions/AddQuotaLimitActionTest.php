<?php

declare(strict_types=1);

use App\Domains\Therapists\Actions\AddQuotaLimitAction;
use App\Domains\Therapists\DTO\AddQuotaLimitData;
use App\Domains\Therapists\Enums\QuotaLimitType;
use App\Domains\Therapists\Models\QuotaLimit;
use App\Domains\Therapists\Models\TherapistProfile;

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
