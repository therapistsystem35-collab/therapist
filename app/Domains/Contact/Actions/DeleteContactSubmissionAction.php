<?php

declare(strict_types=1);

namespace App\Domains\Contact\Actions;

use App\Domains\Contact\DTOs\DeleteContactSubmissionDTO;
use App\Domains\Contact\Repositories\Contracts\IContactSubmissionRepository;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final class DeleteContactSubmissionAction
{
    public function __construct(
        private readonly IContactSubmissionRepository $repository,
    ) {}

    public function execute(DeleteContactSubmissionDTO $dto): void
    {
        if (! $this->repository->delete($dto->submissionId)) {
            throw new ModelNotFoundException('Contact submission not found.');
        }
    }
}
