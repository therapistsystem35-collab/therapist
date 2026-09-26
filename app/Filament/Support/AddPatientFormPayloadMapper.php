<?php

declare(strict_types=1);

namespace App\Filament\Support;

/**
 * Maps Alpine draft / form-modal payloads onto shared `addForm_*` Livewire props.
 *
 * Physio (and any future Admin Alpine bridge) use the same wire keys so panels
 * stay aligned without duplicating field-by-field assignment.
 */
final class AddPatientFormPayloadMapper
{
    /**
     * @param  object{
     *     addForm_phone: string,
     *     addForm_firstName: string,
     *     addForm_lastName: string,
     *     addForm_middleName: string,
     *     addForm_dob: string,
     *     addForm_gender: string,
     *     addForm_email: string,
     *     addForm_hasGuardian: bool,
     *     addForm_isClinicPatient: bool,
     *     addForm_isPrivatePatient: bool,
     *     addForm_guardianFirstName: string,
     *     addForm_guardianLastName: string,
     *     addForm_guardianPhone: string,
     *     addForm_guardianRelationship: string,
     * }  $host
     * @param  array<string, mixed>  $formPayload
     */
    public static function hydrate(object $host, array $formPayload): void
    {
        // Prefer a usable payload phone. When the payload phone is empty
        // (common after Livewire morph wipes the hidden E.164 input) but
        // Alpine already synced a complete number into Livewire via
        // wire.set, keep the existing Livewire value instead of wiping it.
        $payloadPhone = trim((string) ($formPayload['phone'] ?? ''));

        if ($payloadPhone !== '') {
            $host->addForm_phone = $payloadPhone;
        } elseif (trim($host->addForm_phone) === '') {
            $host->addForm_phone = '';
        }

        $host->addForm_firstName = (string) ($formPayload['firstName'] ?? '');
        $host->addForm_lastName = (string) ($formPayload['lastName'] ?? '');
        $host->addForm_middleName = (string) ($formPayload['middleName'] ?? '');
        $host->addForm_dob = (string) ($formPayload['dob'] ?? '');
        $host->addForm_gender = (string) ($formPayload['gender'] ?? '');
        $host->addForm_email = (string) ($formPayload['email'] ?? '');
        $host->addForm_hasGuardian = (bool) ($formPayload['hasGuardian'] ?? false);

        if (array_key_exists('isClinicPatient', $formPayload)) {
            $host->addForm_isClinicPatient = (bool) $formPayload['isClinicPatient'];
        }

        if (array_key_exists('isPrivatePatient', $formPayload)) {
            $host->addForm_isPrivatePatient = (bool) $formPayload['isPrivatePatient'];
        }

        $payloadGuardianPhone = trim((string) ($formPayload['guardianPhone'] ?? ''));

        if ($payloadGuardianPhone !== '') {
            $host->addForm_guardianPhone = $payloadGuardianPhone;
        } elseif (trim($host->addForm_guardianPhone) === '') {
            $host->addForm_guardianPhone = '';
        }

        $host->addForm_guardianFirstName = (string) ($formPayload['guardianFirstName'] ?? '');
        $host->addForm_guardianLastName = (string) ($formPayload['guardianLastName'] ?? '');
        $host->addForm_guardianRelationship = (string) ($formPayload['guardianRelationship'] ?? '');
    }
}
