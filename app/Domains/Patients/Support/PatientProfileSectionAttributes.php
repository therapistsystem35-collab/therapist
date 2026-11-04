<?php

declare(strict_types=1);

namespace App\Domains\Patients\Support;

/**
 * Column allow-lists for Physio patient-profile section saves.
 *
 * Each section persist must write only these keys so empty/stale Livewire
 * props in other cards cannot null unrelated columns.
 */
final class PatientProfileSectionAttributes
{
    /** @var list<string> */
    public const ACTIVITIES = [
        'activities_personal',
        'activities_work',
        'activities_devices',
    ];

    /** @var list<string> */
    public const CLINICAL_NOTE = [
        'clinical_note',
    ];

    /** @var list<string> */
    public const PRACTICE_SETTING = [
        'is_clinic_patient',
        'is_private_patient',
    ];

    /** @var list<string> */
    public const INSURANCE = [
        'insurance_provider',
        'insurance_holder_name',
        'insurance_phone',
    ];

    /** @var list<string> */
    public const REFERRAL = [
        'reffered_by',
        'referred_date',
        'diagnosis',
        'note',
        'pmh',
        'family_history',
        'general_health_status',
        'referral_medication',
    ];

    /**
     * Referral source + reason for referral only (Case Details patient-level card).
     *
     * @var list<string>
     */
    public const REFERRAL_REASON = [
        'reffered_by',
        'referred_date',
        'note',
        'pmh',
        'family_history',
        'general_health_status',
        'referral_medication',
        'diagnosis',
    ];

    /** @var list<string> */
    public const EMERGENCY_CONTACT = [
        'emergency_contact_name',
        'emergency_contact_relation',
        'family_tel',
    ];

    /** @var list<string> */
    public const SOCIAL_BACKGROUND = [
        'profession',
        'educational_level',
        'marital_status',
        'nb_children',
        'mother_name',
        'father_name',
        'first_visit_date',
        'workplace',
        'work_phone',
    ];

    /**
     * All patient-table keys the profile page is allowed to mass-assign
     * through the section updater (defense in depth). file_no is never editable
     * after creation, so it is not in this list.
     *
     * @var list<string>
     */
    public const ALLOWED = [
        'mother_name',
        'father_name',
        'family_tel',
        'profession',
        'educational_level',
        'marital_status',
        'nb_children',
        'reffered_by',
        'referred_date',
        'diagnosis',
        'first_visit_date',
        'note',
        'clinical_note',
        'is_clinic_patient',
        'is_private_patient',
        'emergency_contact_name',
        'emergency_contact_relation',
        'workplace',
        'work_phone',
        'insurance_provider',
        'insurance_holder_name',
        'insurance_phone',
        'pmh',
        'family_history',
        'general_health_status',
        'referral_medication',
        'activities_personal',
        'activities_work',
        'activities_devices',
    ];

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public static function onlyAllowed(array $attributes): array
    {
        return array_intersect_key($attributes, array_flip(self::ALLOWED));
    }
}
