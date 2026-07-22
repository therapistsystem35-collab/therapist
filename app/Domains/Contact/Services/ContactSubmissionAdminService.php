<?php

declare(strict_types=1);

namespace App\Domains\Contact\Services;

use App\Domains\Contact\DTOs\ContactSubmissionFilterData;
use App\Domains\Contact\Models\ContactSubmission;
use App\Domains\Contact\Repositories\Contracts\IContactSubmissionRepository;
use App\Domains\Contact\Services\Contracts\IContactSubmissionAdminService;
use App\Domains\Contact\Support\ContactSubmissionRowPresenter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class ContactSubmissionAdminService implements IContactSubmissionAdminService
{
    public function __construct(
        private readonly IContactSubmissionRepository $repository,
    ) {}

    public function paginate(
        ContactSubmissionFilterData $filters,
        int $perPage,
        int $page = 1,
    ): LengthAwarePaginator {
        return $this->repository
            ->paginate($filters, $perPage, $page)
            ->through(static fn (ContactSubmission $submission): array => ContactSubmissionRowPresenter::present($submission));
    }
}
