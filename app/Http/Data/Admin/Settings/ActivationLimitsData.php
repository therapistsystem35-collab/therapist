<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Settings;

use App\Domains\Settings\Models\AdminSetting;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;

/** How many portal activation messages may go out. */
final class ActivationLimitsData extends Data
{
    public function __construct(
        #[MapOutputName('activation_sends_per_therapist_per_hour')]
        public int $perTherapistPerHour,
        #[MapOutputName('activation_sends_per_patient_per_15min')]
        public int $perPatientPer15Min,
    ) {}

    public static function forRow(AdminSetting $row): self
    {
        return new self((int) $row->activation_sends_per_therapist_per_hour, (int) $row->activation_sends_per_patient_per_15min);
    }
}
