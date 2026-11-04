<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domains\Settings\Models\AdminSetting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The admin notification toggles (`formNotifications` on GET /api/admin/settings, `data` on PUT .../notifications).
 *
 * @mixin AdminSetting
 */
final class AdminNotificationSettingsResource extends JsonResource
{
    /**
     * @return array<string, bool>
     */
    public function toArray(Request $request): array
    {
        return [
            'payment_reminder' => (bool) $this->payment_reminder,
            'expiry_reminders' => (bool) $this->expiry_reminders,
        ];
    }
}
