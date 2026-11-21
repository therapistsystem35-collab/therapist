<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Domains\Therapists\DTO\TherapistDeletabilityResult;
use App\Domains\Therapists\Repositories\TherapistDeletionGuardRepository;
use App\Domains\Therapists\Repositories\TherapistRepository;

class CheckTherapistDeletableAction
{
    public function __construct(
        private readonly TherapistRepository $therapistRepository,
        private readonly TherapistDeletionGuardRepository $deletionGuardRepository,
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
