<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Actions;

use App\Domains\PublicIntake\TherapistLeads\DTO\UpdateTherapistLeadData;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\DuplicateTherapistLeadEmailException;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\DuplicateTherapistLeadInstagramException;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\DuplicateTherapistLeadPhoneException;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\InvalidTherapistLeadDataException;
use App\Domains\PublicIntake\TherapistLeads\Interface\Repositories\ITherapistLeadRepository;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadContactResolver;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final class UpdateTherapistLeadAction
{
    public function __construct(
        private readonly ITherapistLeadRepository $repository,
        private readonly TherapistLeadContactResolver $contactResolver,
    ) {}

    /**
     * Stamps last_contacted_at whenever the status changes.
     *
     * @throws ModelNotFoundException
     * @throws InvalidTherapistLeadDataException
     * @throws DuplicateTherapistLeadPhoneException
     * @throws DuplicateTherapistLeadInstagramException
     * @throws DuplicateTherapistLeadEmailException
     */
    public function execute(UpdateTherapistLeadData $data): TherapistLead
    {
        $lead = $this->repository->find($data->leadId);

        if ($lead === null) {
            throw new ModelNotFoundException('Therapist lead not found.');
        }

        $contact = $this->contactResolver->resolve($data->phone, $data->instagramHandle, $data->website, $data->email, $data->leadId);

        $lastContactedAt = $lead->status !== $data->status
            ? CarbonImmutable::now()
            : null;

        return $this->repository->update(
            lead: $lead,
            data: $data,
            contact: $contact,
            lastContactedAt: $lastContactedAt,
        );
    }
}
