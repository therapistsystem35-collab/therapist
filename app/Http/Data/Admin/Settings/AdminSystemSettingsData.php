<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Settings;

use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Users\Models\User;
use App\Http\Data\Shared\PhoneCountryData;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/admin/settings: the system settings page. */
#[MapOutputName(SnakeCaseMapper::class)]
final class AdminSystemSettingsData extends Data
{
    /**
     * @param  list<PhoneCountryData>  $phoneCountries
     */
    public function __construct(
        public GeneralSettingsData $general,
        public NotificationSettingsData $notifications,
        public ActivationLimitsData $activationLimits,
        public AdminProfileData $profile,
        public array $phoneCountries,
    ) {}

    public static function forRow(AdminSetting $row, User $admin): self
    {
        return new self(
            general: GeneralSettingsData::forRow($row),
            notifications: NotificationSettingsData::forRow($row),
            activationLimits: ActivationLimitsData::forRow($row),
            profile: AdminProfileData::forUser($admin),
            phoneCountries: PhoneCountryData::options(),
        );
    }
}
