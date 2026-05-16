<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Interface\Repositories;

interface ITherapistDeletionGuardRepository
{
    /**
     * Human-readable reasons why deletion is blocked (empty = deletable).
     *
     * @return list<string>
     */
    public function getBlockingReasons(int $therapistUserId): array;
}
