<?php

declare(strict_types=1);

namespace App\Domains\Users\Interface\Repositories;

use DateTimeInterface;

interface IUserPresenceRepository
{
    /**
     * @return array{total: int, therapists: int, patients: int, admins: int}
     */
    public function countSeenSince(DateTimeInterface $since): array;
}
