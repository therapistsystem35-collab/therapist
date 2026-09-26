<?php

declare(strict_types=1);

namespace App\Core\Audit\Actions;

use App\Core\Audit\Models\SystemError;
use App\Core\Audit\Repositories\SystemErrorRepository;

final class DeleteSystemErrorAction
{
    public function __construct(
        private readonly SystemErrorRepository $systemErrorRepository,
    ) {}

    public function execute(SystemError $error): void
    {
        $this->systemErrorRepository->delete($error);
    }
}
