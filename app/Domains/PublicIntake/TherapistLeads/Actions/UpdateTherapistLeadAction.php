<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Actions;

use App\Domains\PublicIntake\TherapistLeads\DTO\UpdateTherapistLeadData;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\DuplicateTherapistLeadPhoneException;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\InvalidTherapistLeadDataException;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use App\Domains\PublicIntake\TherapistLeads\Repositories\TherapistLeadRepository;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadPhone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final class UpdateTherapistLeadAction
{
    public function __construct(
        private readonly TherapistLeadRepository $repository,
        private readonly TherapistLeadPhone $leadPhone,
    ) {}

    public function execute(UpdateTherapistLeadData $data): TherapistLead
    {
        $lead = $this->repository->find($data->leadId);

        if ($lead === null) {
            throw new ModelNotFoundException('Therapist lead not found.');
        }

        $normalizedPhone = $this->leadPhone->normalize($data->phone);

        if ($normalizedPhone === '') {
            throw new InvalidTherapistLeadDataException('Phone number must be in E.164 format.');
        }

        $phoneDigits = $this->leadPhone->digits($normalizedPhone);

        if ($this->repository->existsByPhoneDigits($phoneDigits, $data->leadId)) {
            throw new DuplicateTherapistLeadPhoneException();
        }

        $lastContactedAt = $lead->status !== $data->status
            ? CarbonImmutable::now()
            : null;

        return $this->repository->update(
            lead: $lead,
            data: $data,
            normalizedPhone: $normalizedPhone,
            phoneDigits: $phoneDigits,
            lastContactedAt: $lastContactedAt,
        );
    }
}
