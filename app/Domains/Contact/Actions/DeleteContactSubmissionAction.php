<?php

declare(strict_types=1);

namespace App\Domains\Contact\Actions;

use App\Domains\Contact\DTO\DeleteContactSubmissionDTO;
use App\Domains\Contact\Repositories\ContactSubmissionRepository;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final class DeleteContactSubmissionAction
{
    public function __construct(
        private readonly ContactSubmissionRepository $repository,
    ) {}

    public function execute(DeleteContactSubmissionDTO $dto): void
    {
        if (! $this->repository->delete($dto->submissionId)) {
            throw new ModelNotFoundException('Contact submission not found.');
        }
    }
}
