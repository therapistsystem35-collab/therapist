<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Settings;

use App\Domains\Settings\Models\AdminSetting;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The platform switches. */
#[MapOutputName(SnakeCaseMapper::class)]
final class GeneralSettingsData extends Data
{
    public function __construct(
        public bool $maintenanceMode,
        public bool $plansPurchaseEnabled,
        public bool $whatsappRemindersEnabled,
        public bool $loginTurnstileEnabled,
        public bool $onlineBookingEnabled,
    ) {}

    public static function forRow(AdminSetting $row): self
    {
        return new self(
            maintenanceMode: (bool) $row->maintenance_mode,
            plansPurchaseEnabled: (bool) $row->plans_purchase_enabled,
            whatsappRemindersEnabled: (bool) $row->whatsapp_reminders_enabled,
            loginTurnstileEnabled: (bool) $row->login_turnstile_enabled,
            onlineBookingEnabled: (bool) $row->online_booking_enabled,
        );
    }
}
