<?php

declare(strict_types=1);

namespace App\Domains\Injuries\DTO;

final readonly class UpdatePhysicalAssessmentData
{
    public function __construct(
        public int $injuryId,
        public ?array $impairments,
        public ?string $inspection,
        public ?string $palpation,
        public ?array $romData,
        public ?array $strengthData,
        public ?int $painLevel,
        public ?string $medicationsForProblem,
        public ?string $functionalLimitations,
        public ?string $sensoryMotorReflexes,
        public ?string $ergoGait,
    ) {}
}
