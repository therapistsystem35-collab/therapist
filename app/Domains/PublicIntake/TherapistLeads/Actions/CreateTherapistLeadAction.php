<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Actions;

use App\Domains\PublicIntake\TherapistLeads\DTO\CreateTherapistLeadData;
use App\Domains\PublicIntake\TherapistLeads\Enums\TherapistLeadStatus;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\DuplicateTherapistLeadEmailException;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\DuplicateTherapistLeadInstagramException;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\DuplicateTherapistLeadPhoneException;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\InvalidTherapistLeadDataException;
use App\Domains\PublicIntake\TherapistLeads\Interface\Repositories\ITherapistLeadRepository;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadContactResolver;
use Carbon\CarbonImmutable;

final class CreateTherapistLeadAction
{
    public function __construct(
        private readonly ITherapistLeadRepository $repository,
        private readonly TherapistLeadContactResolver $contactResolver,
    ) {}

    /**
     * @throws InvalidTherapistLeadDataException
     * @throws DuplicateTherapistLeadPhoneException
     * @throws DuplicateTherapistLeadInstagramException
     * @throws DuplicateTherapistLeadEmailException
     */
    public function execute(CreateTherapistLeadData $data): TherapistLead
    {
        $contact = $this->contactResolver->resolve($data->phone, $data->instagramHandle, $data->website, $data->email);

        $lastContactedAt = $data->status === TherapistLeadStatus::NotContacted
            ? null
            : CarbonImmutable::now();

        return $this->repository->create(
            data: $data,
            contact: $contact,
            lastContactedAt: $lastContactedAt,
        );
    }
}
