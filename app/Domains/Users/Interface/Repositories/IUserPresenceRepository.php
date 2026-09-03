<?php

declare(strict_types=1);

namespace App\Domains\Users\Interface\Repositories;

use App\Domains\Users\Models\User;
use DateTimeInterface;
use Illuminate\Support\Collection;

interface IUserPresenceRepository
{
    /**
     * @return array{total: int, therapists: int, patients: int, admins: int}
     */
    public function countSeenSince(DateTimeInterface $since): array;

    /**
     * @return Collection<int, User>
     */
    public function listTherapistsSeenSince(DateTimeInterface $since): Collection;
}
