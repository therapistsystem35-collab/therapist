<?php

declare(strict_types=1);

use App\Domains\Therapists\DTO\CreateTherapistDTO;
use App\Domains\Therapists\Enums\TherapistType;

it('maps blank optional create fields to null and defaults therapist type', function (): void {
    $dto = CreateTherapistDTO::fromArray([
        'first_name' => 'Default',
        'last_name' => 'Type',
        'email' => '',
        'phone' => '+96170111777',
        'date_of_birth' => '',
        'type' => '',
        'plan_id' => 1,
        'duration_months' => '1',
    ]);

    expect($dto->type)->toBe(TherapistType::PhysicalTherapist)
        ->and($dto->email)->toBeNull()
        ->and($dto->dateOfBirth)->toBeNull()
        ->and($dto->phone)->toBe('+96170111777')
        ->and($dto->planId)->toBe(1)
        ->and($dto->durationMonths)->toBe(1);
});

it('keeps provided email and date of birth when present', function (): void {
    $dto = CreateTherapistDTO::fromArray([
        'first_name' => 'Full',
        'last_name' => 'Data',
        'email' => 'full@example.test',
        'phone' => '+96170111999',
        'date_of_birth' => '1990-01-01',
        'type' => TherapistType::PhysicalTherapist->value,
        'plan_id' => 2,
        'duration_months' => '12',
    ]);

    expect($dto->email)->toBe('full@example.test')
        ->and($dto->dateOfBirth)->toBe('1990-01-01')
        ->and($dto->type)->toBe(TherapistType::PhysicalTherapist)
        ->and($dto->durationMonths)->toBe(12);
});
