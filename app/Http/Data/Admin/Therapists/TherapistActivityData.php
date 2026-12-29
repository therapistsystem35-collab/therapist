<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Therapists;

use App\Domains\Analytics\Admin\DTO\TherapistWhatsAppUsageDTO;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/admin/therapists/{therapist}/activity: WhatsApp messages sent for the therapist in the period. */
#[MapOutputName(SnakeCaseMapper::class)]
final class TherapistActivityData extends Data
{
    public function __construct(
        public int $activation,
        public int $reminders,
        public int $total,
        public string $periodLabel,
    ) {}

    public static function forUsage(TherapistWhatsAppUsageDTO $usage): self
    {
        return new self($usage->activation, $usage->reminders, $usage->total, $usage->periodLabel);
    }
}
