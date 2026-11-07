<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Leads;

use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadStatusBadgeVariant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * One row of the admin leads table. `overdue`: the follow-up date has passed and the lead is still open.
 *
 * @mixin TherapistLead
 */
final class TherapistLeadRowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var TherapistLead $lead */
        $lead = $this->resource;
        $notes = $lead->notes;

        return [
            'id' => EncryptedId::encode((int) $lead->id),
            'name' => $lead->name,
            'phone' => $lead->phone,
            'phone_display' => app(PhoneDisplayFormatter::class)->format($lead->phone),
            'status' => $lead->status->value,
            'status_label' => $lead->status->label(),
            'badge' => TherapistLeadStatusBadgeVariant::for($lead->status),
            'source' => $lead->source?->value ?? '',
            'source_label' => $lead->source?->label(),
            'follow_up_date' => $lead->follow_up_date?->format('Y-m-d') ?? '',
            'follow_up_label' => $lead->follow_up_date?->format(DisplayDate::FORMAT),
            'overdue' => $lead->follow_up_date !== null
                && $lead->follow_up_date->isPast()
                && ! $lead->status->isTerminal(),
            'notes' => (string) ($notes ?? ''),
            'notes_preview' => filled($notes) ? Str::limit((string) $notes, 80) : null,
        ];
    }
}
