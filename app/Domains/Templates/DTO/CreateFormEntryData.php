<?php

declare(strict_types=1);

namespace App\Domains\Templates\DTO;

readonly class CreateFormEntryData
{
    /**
     * @param  array<int, string>  $answers  field_id => value
     */
    public function __construct(
        public int $templateId,
        public int $therapistId,
        public ?int $patientUserId,
        public ?int $injuryId,
        public ?int $sessionId,
        public array $answers,
    ) {}
}
