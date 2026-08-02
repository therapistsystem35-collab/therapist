<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\DTO;

final readonly class CopilotPageContextData
{
    public function __construct(
        public ?int $patientId = null,
        public ?int $caseId = null,
        public ?int $sessionId = null,
    ) {}

    /**
     * @param  array{patient_id?: mixed, case_id?: mixed, session_id?: mixed}  $payload
     */
    public static function fromArray(array $payload): self
    {
        return new self(
            patientId: self::nullablePositiveInt($payload['patient_id'] ?? null),
            caseId: self::nullablePositiveInt($payload['case_id'] ?? null),
            sessionId: self::nullablePositiveInt($payload['session_id'] ?? null),
        );
    }

    private static function nullablePositiveInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value)) {
            return null;
        }

        $int = (int) $value;

        return $int > 0 ? $int : null;
    }
}
