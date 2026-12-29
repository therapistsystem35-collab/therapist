<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Settings;

use App\Domains\Settings\Models\AdminSetting;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Which reminder emails the platform sends. */
#[MapOutputName(SnakeCaseMapper::class)]
final class NotificationSettingsData extends Data
{
    public function __construct(
        public bool $paymentReminder,
        public bool $expiryReminders,
    ) {}

    public static function forRow(AdminSetting $row): self
    {
        return new self((bool) $row->payment_reminder, (bool) $row->expiry_reminders);
    }
}
