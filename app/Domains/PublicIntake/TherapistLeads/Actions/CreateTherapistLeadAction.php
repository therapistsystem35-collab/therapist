<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Actions;

use App\Domains\PublicIntake\TherapistLeads\DTO\CreateTherapistLeadData;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\DuplicateTherapistLeadPhoneException;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\InvalidTherapistLeadDataException;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use App\Domains\PublicIntake\TherapistLeads\Repositories\TherapistLeadRepository;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadPhone;
use Carbon\CarbonImmutable;

final class CreateTherapistLeadAction
{
    public function __construct(
        private readonly TherapistLeadRepository $repository,
        private readonly TherapistLeadPhone $leadPhone,
    ) {}

    public function execute(CreateTherapistLeadData $data): TherapistLead
    {
        $normalizedPhone = $this->leadPhone->normalize($data->phone);

        if ($normalizedPhone === '') {
            throw new InvalidTherapistLeadDataException('Phone number must be in E.164 format.');
        }

        $phoneDigits = $this->leadPhone->digits($normalizedPhone);

        if ($this->repository->existsByPhoneDigits($phoneDigits)) {
            throw new DuplicateTherapistLeadPhoneException();
        }

        $lastContactedAt = $data->status === TherapistLeadStatus::NotContacted
            ? null
            : CarbonImmutable::now();

        return $this->repository->create(
            data: $data,
            normalizedPhone: $normalizedPhone,
            phoneDigits: $phoneDigits,
            lastContactedAt: $lastContactedAt,
        );
    }
}
