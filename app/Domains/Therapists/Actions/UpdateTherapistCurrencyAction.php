<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Domains\Therapists\DTO\UpdateTherapistCurrencyData;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Validation\ValidationException;

final class UpdateTherapistCurrencyAction
{
    public function execute(UpdateTherapistCurrencyData $data): TherapistProfile
    {
        if (! in_array($data->currency, ['USD', 'LBP'], true)) {
            throw ValidationException::withMessages([
                'currency' => 'Please select a valid currency.',
            ]);
        }

        if (! is_finite($data->lbpRate) || $data->lbpRate < 1) {
            throw ValidationException::withMessages([
                'lbpRate' => 'The LBP rate must be a valid whole number of at least 1.',
            ]);
        }

        $lbpRate = (float) (int) round($data->lbpRate);

        $profile = TherapistProfile::query()
            ->where('user_id', $data->therapistUserId)
            ->first();

        if ($profile === null) {
            throw ValidationException::withMessages([
                'therapistUserId' => 'Therapist profile not found.',
            ]);
        }

        $profile->update([
            'currency' => $data->currency,
            'lbp_rate' => $lbpRate,
        ]);

        return $profile->fresh() ?? $profile;
    }
}
