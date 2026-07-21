<?php

declare(strict_types=1);

namespace App\Domains\Exercises\DTO;

final readonly class DeleteExerciseDocumentData
{
    public function __construct(public int $documentId, public ?int $deletedBy) {}
}
