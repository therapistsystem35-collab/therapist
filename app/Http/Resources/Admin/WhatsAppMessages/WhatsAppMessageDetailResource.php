<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\WhatsAppMessages;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One message in full for the admin detail drawer: the message as sent (plain text halves, never HTML), the
 * phone (decrypted for this request only), the timeline, button taps, link clicks and what went wrong.
 * Built from WhatsAppMessageAdminService::details(), merged with the reminder's own detail for a reminder.
 * Button codes are never stored, so they can never be here. `therapist_id` and `patient_id` are EncryptedIds
 * and only a reminder knows them.
 */
final class WhatsAppMessageDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $detail */
        $detail = $this->resource;
        /** @var array<string, mixed> $message */
        $message = (array) ($detail['message'] ?? []);

        return [
            'id' => $detail['id'],
            'is_reminder' => (bool) $detail['is_reminder'],
            'sent_iso' => $detail['sent_iso'],
            'sent_label' => $detail['sent_label'],
            'from_name' => $detail['from_name'],
            'from_note' => $detail['from_note'],
            'to_name' => $detail['to_name'],
            'to_note' => $detail['to_note'],
            'file_no' => $detail['file_no'] ?? null,
            'is_guardian' => (bool) $detail['is_guardian'],
            'recipient_name' => $detail['recipient_name'] ?? null,
            'phone' => $detail['phone'] ?? null,
            'therapist_id' => $detail['therapist_id'] ?? null,
            'patient_id' => $detail['patient_id'] ?? null,
            'type_key' => $detail['type_key'],
            'type_label' => $detail['type_label'],
            'is_private' => (bool) $detail['is_private'],
            'status' => $detail['status'],
            'status_label' => $detail['status_label'],
            'status_tone' => $detail['status_tone'],
            'progress' => $detail['progress'],
            'is_backfill' => (bool) $detail['is_backfill'],
            'appointment_label' => $detail['appointment_label'] ?? null,
            'location' => $detail['location'] ?? null,
            'message' => [
                'stored' => (bool) ($message['stored'] ?? false),
                'header' => $message['header'] ?? null,
                'footer' => $message['footer'] ?? null,
                'buttons' => array_values((array) ($message['buttons'] ?? [])),
                'ltr_text' => $message['ltr_text'] ?? null,
                'rtl_text' => $message['rtl_text'] ?? null,
                'copy_version' => $message['copy_version'] ?? null,
            ],
            'problem' => $this->problem($detail['problem'] ?? null),
            'not_sent_reason' => $detail['not_sent_reason'] ?? null,
            'timeline' => array_map(static fn (array $step): array => [
                'key' => $step['key'],
                'type' => $step['type'],
                'label' => $step['label'],
                'tone' => $step['tone'],
                'at' => $step['at'],
                'at_iso' => $step['at_iso'],
                'note' => $step['note'],
                'raw' => $step['raw'],
                'raw_pruned' => $step['raw_pruned'],
                'hint' => $step['hint'],
            ], array_values((array) $detail['timeline'])),
            'taps' => array_map(static fn (array $tap): array => [
                'label' => $tap['label'],
                'at' => $tap['at'],
            ], array_values((array) $detail['taps'])),
            'clicks' => array_map(static fn (array $click): array => [
                'label' => $click['label'],
                'at' => $click['at'],
                'by_bot' => (bool) $click['by_bot'],
            ], array_values((array) $detail['clicks'])),
            'pricing' => $this->pricing($detail['pricing'] ?? null),
            'raw_retention_days' => (int) config('whatsapp_reminder_log.raw_payload_retention_days'),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function problem(mixed $problem): ?array
    {
        if (! is_array($problem)) {
            return null;
        }

        return [
            'stage' => $problem['stage'],
            'label' => $problem['label'],
            'explanation' => $problem['explanation'],
            'what_to_do' => $problem['what_to_do'],
            'code' => $problem['code'] !== null ? (string) $problem['code'] : null,
            'title' => $problem['title'],
            'message' => $problem['message'],
            'details' => is_scalar($problem['details'] ?? null) ? (string) $problem['details'] : null,
            'reference_url' => $problem['reference_url'],
        ];
    }

    /**
     * @return array{category: string, billable: string}|null
     */
    private function pricing(mixed $pricing): ?array
    {
        if (! is_array($pricing)) {
            return null;
        }

        return ['category' => $pricing['category'], 'billable' => $pricing['billable']];
    }
}
