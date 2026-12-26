<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\WhatsAppMessages;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the admin WhatsApp Messages list, from WhatsAppMessageAdminService::paginate(). `id` is an
 * EncryptedId. A row never carries a phone number or the message text: those come with the detail.
 */
final class WhatsAppMessageRowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $row */
        $row = $this->resource;

        return [
            'id' => $row['id'],
            'sent_iso' => $row['sent_iso'],
            'sent_label' => $row['sent_label'],
            'sent_date' => $row['sent_date'],
            'sent_time' => $row['sent_time'],
            'sent_relative' => $row['sent_relative'],
            'from_name' => $row['from_name'],
            'from_note' => $row['from_note'],
            'to_name' => $row['to_name'],
            'to_note' => $row['to_note'],
            'is_guardian' => $row['is_guardian'],
            'type_key' => $row['type_key'],
            'type_label' => $row['type_label'],
            'is_private' => $row['is_private'],
            'about_label' => $row['about_label'],
            'about_title' => $row['about_title'],
            'about_note' => $row['about_note'],
            'status' => $row['status'],
            'status_label' => $row['status_label'],
            'status_tone' => $row['status_tone'],
            'progress' => $row['progress'],
            'is_problem' => $row['is_problem'],
            'is_backfill' => $row['is_backfill'],
            'last_update_label' => $row['last_update_label'],
            'last_update_title' => $row['last_update_title'],
            'last_update_relative' => $row['last_update_relative'],
            'last_update_iso' => $row['last_update_iso'],
            'status_title' => $row['status_title'],
            'reason' => $row['reason'],
        ];
    }
}
