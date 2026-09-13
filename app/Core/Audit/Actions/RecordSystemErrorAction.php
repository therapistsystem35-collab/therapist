<?php

declare(strict_types=1);

namespace App\Core\Audit\Actions;

use App\Core\Audit\DTO\RecordSystemErrorData;
use App\Core\Audit\Models\SystemError;
use App\Core\Audit\Repositories\SystemErrorRepository;
use Throwable;

final class RecordSystemErrorAction
{
    public function __construct(
        private readonly SystemErrorRepository $systemErrorRepository,
    ) {}

    public function execute(RecordSystemErrorData $data): ?SystemError
    {
        try {
            return $this->systemErrorRepository->create(
                $data->messageStackTrace,
                $data->url,
                $data->userId,
            );
        } catch (Throwable) {
            return null;
        }
    }
}
