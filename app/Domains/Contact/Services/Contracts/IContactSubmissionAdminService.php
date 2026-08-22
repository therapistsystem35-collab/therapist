<?php

declare(strict_types=1);

namespace App\Domains\Contact\Services\Contracts;

use App\Domains\Contact\DTOs\ContactSubmissionFilterData;
use App\Domains\Contact\Models\ContactSubmission;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface IContactSubmissionAdminService
{
    public function buildFilter(
        ?string $search = null,
        string $datePreset = 'all',
        string $dateFrom = '',
        string $dateTo = '',
        string $enquiryType = '',
    ): ContactSubmissionFilterData;

    public function paginate(
        ContactSubmissionFilterData $filters,
        int $perPage,
        int $page = 1,
    ): LengthAwarePaginator;

    /** @return Collection<int, array<string, mixed>> */
    public function listAll(ContactSubmissionFilterData $filters): Collection;

    /** @return array<string, mixed>|null */
    public function findPresented(int $id): ?array;

    public function find(int $id): ?ContactSubmission;

    public function getUnviewedCount(): int;

    public function markAsViewed(ContactSubmission $submission): void;
}
