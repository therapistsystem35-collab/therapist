<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Interface\Services;

interface INotificationVisibleUserResolver
{
    /**
     * @return list<int>
     */
    public function resolveForUser(int $userId): array;
}
