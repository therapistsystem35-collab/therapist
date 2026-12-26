<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Therapists;

use App\Domains\Analytics\Admin\DTO\TherapistWhatsAppUsageDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * WhatsApp messages sent for one therapist in a period (admin therapist activity tab).
 *
 * @mixin TherapistWhatsAppUsageDTO
 */
final class TherapistActivityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var TherapistWhatsAppUsageDTO $usage */
        $usage = $this->resource;

        return [
            'activation' => $usage->activation,
            'reminders' => $usage->reminders,
            'total' => $usage->total,
            'period_label' => $usage->periodLabel,
        ];
    }
}
