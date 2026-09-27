<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\DTO;

final readonly class TherapistWhatsAppUsageDTO
{
    public function __construct(
        public int $activation,
        public int $reminders,
        public int $total,
        public string $periodLabel,
    ) {}

    /**
     * @return array{activation: int, reminders: int, total: int, periodLabel: string}
     */
    public function toArray(): array
    {
        return [
            'activation' => $this->activation,
            'reminders' => $this->reminders,
            'total' => $this->total,
            'periodLabel' => $this->periodLabel,
        ];
    }
}
