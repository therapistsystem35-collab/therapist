<?php

declare(strict_types=1);

namespace App\Domains\Contact\Repositories\Contracts;

use App\Domains\Contact\DTOs\ContactSubmissionData;
use App\Domains\Contact\DTOs\ContactSubmissionFilterData;
use App\Domains\Contact\Models\ContactSubmission;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface IContactSubmissionRepository
{
    public function create(ContactSubmissionData $data): ContactSubmission;

    public function paginate(
        ContactSubmissionFilterData $filters,
        int $perPage,
        int $page = 1,
    ): LengthAwarePaginator;

    /** @return Collection<int, ContactSubmission> */
    public function listAll(ContactSubmissionFilterData $filters): Collection;

    public function find(int $id): ?ContactSubmission;

    public function delete(int $id): bool;
}
