<?php

declare(strict_types=1);

namespace App\Domains\SystemLoggings\Actions;

use App\Domains\SystemLoggings\DTO\RecordSystemErrorData;
use App\Domains\SystemLoggings\Repositories\SystemErrorRepository;
use App\Domains\SystemLoggings\Models\SystemError;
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
