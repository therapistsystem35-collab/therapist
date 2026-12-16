<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Settings;

use App\Domains\Patients\Support\PhoneCountryHelper;
use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Users\Models\User;
use App\Http\Resources\AdminNotificationSettingsResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The admin system settings page: one block per form, plus the signed-in admin's contact details.
 */
final class AdminSystemSettingsResource extends JsonResource
{
    public function __construct(
        private readonly AdminSetting $row,
        private readonly User $admin,
    ) {
        // Not the row: a row created by this request would turn the answer into a 201.
        parent::__construct(null);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'formGeneral' => self::general($this->row),
            'formNotifications' => (new AdminNotificationSettingsResource($this->row))->resolve($request),
            'formActivationLimits' => self::activationLimits($this->row),
            'formProfile' => self::profile($this->admin),
            'phone_countries' => PhoneCountryHelper::options(),
        ];
    }

    /**
     * @return array<string, bool>
     */
    public static function general(AdminSetting $row): array
    {
        return [
            'maintenance_mode' => (bool) $row->maintenance_mode,
            'plans_purchase_enabled' => (bool) $row->plans_purchase_enabled,
            'waiting_list_enabled' => (bool) $row->waiting_list_enabled,
            'whatsapp_reminders_enabled' => (bool) $row->whatsapp_reminders_enabled,
            'login_turnstile_enabled' => (bool) $row->login_turnstile_enabled,
        ];
    }

    /**
     * @return array{activation_sends_per_therapist_per_hour: int, activation_sends_per_patient_per_15min: int}
     */
    public static function activationLimits(AdminSetting $row): array
    {
        return [
            'activation_sends_per_therapist_per_hour' => (int) $row->activation_sends_per_therapist_per_hour,
            'activation_sends_per_patient_per_15min' => (int) $row->activation_sends_per_patient_per_15min,
        ];
    }

    /**
     * @return array{email: string, phone: string}
     */
    public static function profile(User $admin): array
    {
        return [
            'email' => (string) $admin->email,
            'phone' => (string) ($admin->phone ?? ''),
        ];
    }
}
