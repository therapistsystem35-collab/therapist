<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\DTO;

final readonly class CaseAgentBriefLimitRowData
{
    public function __construct(
        public string $id,
        public string $therapistName,
        public string $therapistEmail,
        public int $used,
        public int $requestLimit,
        public string $status,
        public string $statusLabel,
    ) {}

    /**
     * @return array{
     *     id: string,
     *     therapist_name: string,
     *     therapist_email: string,
     *     used: int,
     *     request_limit: int,
     *     status: string,
     *     status_label: string,
     *     min_limit: int
     * }
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'therapist_name' => $this->therapistName,
            'therapist_email' => $this->therapistEmail,
            'used' => $this->used,
            'request_limit' => $this->requestLimit,
            'status' => $this->status,
            'status_label' => $this->statusLabel,
            'min_limit' => max(1, $this->used),
        ];
    }
}
