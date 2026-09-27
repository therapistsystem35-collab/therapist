<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Domains\Therapists\DTO\TherapistDeletabilityResult;
use App\Domains\Therapists\Interface\Repositories\ITherapistDeletionGuardRepository;
use App\Domains\Therapists\Interface\Repositories\ITherapistRepository;

class CheckTherapistDeletableAction
{
    public function __construct(
        private readonly ITherapistRepository $therapistRepository,
        private readonly ITherapistDeletionGuardRepository $deletionGuardRepository,
    ) {}

    public function execute(int $therapistProfileId): TherapistDeletabilityResult
    {
        $profile = $this->therapistRepository->findById($therapistProfileId);
        $blockingReasons = $this->deletionGuardRepository->getBlockingReasons((int) $profile->user_id);

        return new TherapistDeletabilityResult(
            canDelete: $blockingReasons === [],
            blockingReasons: $blockingReasons,
        );
    }
}
