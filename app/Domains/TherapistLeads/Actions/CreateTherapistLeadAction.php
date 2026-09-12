<?php

declare(strict_types=1);

namespace App\Domains\TherapistLeads\Actions;

use App\Domains\TherapistLeads\DTOs\CreateTherapistLeadData;
use App\Domains\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\TherapistLeads\Exceptions\DuplicateTherapistLeadPhoneException;
use App\Domains\TherapistLeads\Exceptions\InvalidTherapistLeadDataException;
use App\Domains\TherapistLeads\Models\TherapistLead;
use App\Domains\TherapistLeads\Repositories\Contracts\ITherapistLeadRepository;
use App\Domains\TherapistLeads\Support\TherapistLeadPhone;
use Carbon\CarbonImmutable;

final class CreateTherapistLeadAction
{
    public function __construct(
        private readonly ITherapistLeadRepository $repository,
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
