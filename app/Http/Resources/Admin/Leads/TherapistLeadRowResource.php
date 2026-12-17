<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Leads;

use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\PublicIntake\TherapistLeads\Models\TherapistLead;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadContactLinks;
use App\Domains\PublicIntake\TherapistLeads\Support\TherapistLeadStatusBadgeVariant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * One row of the admin leads table and the details drawer. `overdue`: the follow-up date has passed and the lead
 * is still open. `contact_links` are built on the server and only for safe schemes (null = no such contact).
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
        $links = app(TherapistLeadContactLinks::class);

        return [
            'id' => EncryptedId::encode((int) $lead->id),
            'name' => $lead->name,
            'phone' => (string) ($lead->phone ?? ''),
            'phone_display' => $lead->phone === null ? '' : app(PhoneDisplayFormatter::class)->format($lead->phone),
            'instagram_handle' => (string) ($lead->instagram_handle ?? ''),
            'email' => (string) ($lead->email ?? ''),
            'website' => (string) ($lead->website ?? ''),
            'status' => $lead->status->value,
            'status_label' => $lead->status->label(),
            'badge' => TherapistLeadStatusBadgeVariant::for($lead->status),
            'source' => $lead->source?->value ?? '',
            'source_label' => $lead->source?->label(),
            'type' => $lead->type?->value ?? '',
            'type_label' => $lead->type?->label(),
            'city' => (string) ($lead->city ?? ''),
            'region' => (string) ($lead->region ?? ''),
            'followers' => $lead->followers,
            'found_at' => $lead->found_at?->format('Y-m-d') ?? '',
            'found_at_label' => $lead->found_at?->format(DisplayDate::FORMAT),
            'import_batch' => $lead->import_batch,
            'follow_up_date' => $lead->follow_up_date?->format('Y-m-d') ?? '',
            'follow_up_label' => $lead->follow_up_date?->format(DisplayDate::FORMAT),
            'last_contacted_label' => $lead->last_contacted_at?->format(DisplayDate::FORMAT),
            'created_label' => $lead->created_at?->format(DisplayDate::FORMAT),
            'last_contacted_at_label' => $lead->last_contacted_at?->format('j M Y, g:i A'),
            'record_line' => implode(' · ', array_filter([
                filled($lead->import_batch) ? 'Imported from batch '.$lead->import_batch : '',
                filled($lead->external_id) ? 'File ID '.$lead->external_id : '',
                $lead->created_at !== null ? 'Added '.$lead->created_at->format('j M Y') : '',
                $lead->updated_at !== null ? 'Updated '.$lead->updated_at->format('j M Y') : '',
            ])),
            'converted_user_id' => $lead->converted_user_id,
            'overdue' => $lead->follow_up_date !== null
                && $lead->follow_up_date->lt(today())
                && ! $lead->status->isTerminal(),
            'notes' => (string) ($notes ?? ''),
            'notes_preview' => filled($notes) ? Str::limit((string) $notes, (int) config('therapist_leads.notes_preview_length', 80)) : null,
            'contact_links' => [
                'tel' => $links->telUrl($lead),
                'whatsapp' => $links->whatsappUrl($lead),
                'instagram' => $links->instagramUrl($lead),
                'email' => $links->emailUrl($lead),
                'website' => $links->websiteUrl($lead),
            ],
        ];
    }
}
