<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\Actions;

use App\Domains\System_Loggings\DTO\RecordSystemErrorData;
use App\Domains\System_Loggings\Interface\Repositories\ISystemErrorRepository;
use App\Domains\System_Loggings\Models\SystemError;
use Throwable;

final class RecordSystemErrorAction
{
    public function __construct(
        private readonly ISystemErrorRepository $systemErrorRepository,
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
