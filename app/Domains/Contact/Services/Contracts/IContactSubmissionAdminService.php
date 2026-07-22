<?php

declare(strict_types=1);

namespace App\Domains\Contact\Services\Contracts;

use App\Domains\Contact\DTOs\ContactSubmissionFilterData;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface IContactSubmissionAdminService
{
    public function paginate(
        ContactSubmissionFilterData $filters,
        int $perPage,
        int $page = 1,
    ): LengthAwarePaginator;
}
