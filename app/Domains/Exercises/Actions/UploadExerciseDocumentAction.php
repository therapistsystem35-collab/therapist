<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\UploadExerciseDocumentData;
use App\Domains\Exercises\Interface\Services\IExerciseDocumentService;
use App\Domains\Exercises\Models\ExerciseDocument;

final class UploadExerciseDocumentAction
{
    public function __construct(
        private readonly IExerciseDocumentService $service,
    ) {}

    public function execute(UploadExerciseDocumentData $data): ExerciseDocument
    {
        return $this->service->upload($data);
    }
}
