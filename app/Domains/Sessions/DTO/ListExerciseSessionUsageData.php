<?php

declare(strict_types=1);

namespace App\Domains\Sessions\DTO;

readonly class ListExerciseSessionUsageData
{
    public function __construct(
        public int $exerciseId,
        public int $page = 1,
        public int $perPage = 50,
        public int $maxPages = 100,
        public ?string $search = null,
        public ?int $patientUserId = null,
        public ?int $therapistId = null,
        public ?int $injuryId = null,
        public ?int $sessionId = null,
        public ?int $sessionExerciseId = null,
        public string $datePreset = 'all',
        public ?string $dateFrom = null,
        public ?string $dateTo = null,
        public ?int $injuryTherapistUserId = null,
    ) {}
}
