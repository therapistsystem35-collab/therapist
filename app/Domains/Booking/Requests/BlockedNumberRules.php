<?php

declare(strict_types=1);

namespace App\Domains\Booking\Requests;

use App\Domains\Booking\Actions\BlockBookingPhoneAction;

/** The platform admin blocks a number from online booking. */
final class BlockedNumberRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:40'],
            'therapist_id' => ['nullable', 'string', 'max:500'],
            'reason' => ['required', 'string', 'max:'.BlockBookingPhoneAction::REASON_MAX],
        ];
    }
}
