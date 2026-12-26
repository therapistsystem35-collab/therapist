<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Appointments;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\DTO\AppointmentDetailContextData;
use App\Domains\Finance\Support\CurrencyHelper;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Names, "Paid" / "Not paid" and the fee note are built on the client so they can be translated.
 */
final class AppointmentDetailContextResource extends JsonResource
{
    public function __construct(
        AppointmentDetailContextData $context,
        private readonly string $currency,
        private readonly float $lbpRate,
    ) {
        parent::__construct($context);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var AppointmentDetailContextData $context */
        $context = $this->resource;
        $last = $context->lastSession;

        return [
            'last_session' => $last === null ? null : [
                'date' => $last->session_date->format('Y-m-d'),
                'date_label' => $last->session_date->format('M d, Y'),
            ],
            'day_sessions' => $context->daySessions->map(fn ($session): array => [
                'id' => EncryptedId::encode((int) $session->id),
                'case_title' => $session->injury?->title,
            ])->values()->all(),
            'day_paid' => $context->dayPaid,
            'day_paid_total_label' => $context->dayPaid
                ? CurrencyHelper::formatStorageAmount($context->dayPaidTotal, $this->currency, $this->lbpRate)
                : null,
        ];
    }
}
