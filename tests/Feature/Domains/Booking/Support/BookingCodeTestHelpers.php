<?php

declare(strict_types=1);

use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\AccountBookingCodeService;
use App\Domains\Users\Models\User;

if (! function_exists('bookingCodeAccount')) {
    /**
     * The account whose booking code books for this user or file: the patient's own account when it has a
     * phone, else the guardian who reaches the dependent through an active link.
     */
    function bookingCodeAccount(User|Patient $subject): User
    {
        $user = $subject instanceof Patient ? $subject->user()->firstOrFail() : $subject;

        if (filled($user->phone_normalized) || ! $subject instanceof Patient) {
            return $user;
        }

        $link = GuardianPatient::query()->active()->where('patient_id', $subject->id)->orderBy('id')->first();

        return $link !== null ? User::query()->findOrFail($link->guardian_user_id) : $user;
    }
}

if (! function_exists('bookingCodeFor')) {
    /**
     * The plain booking code of the account behind a user or a patient file (a dependent resolves to the
     * guardian's account). Creates one when the account has none.
     */
    function bookingCodeFor(User|Patient $subject): string
    {
        $account = bookingCodeAccount($subject)->refresh();
        $plain = $account->booking_code_encrypted;

        if (filled($plain) && filled($account->booking_code_hash)) {
            return (string) $plain;
        }

        return app(AccountBookingCodeService::class)->regenerate($account);
    }
}
