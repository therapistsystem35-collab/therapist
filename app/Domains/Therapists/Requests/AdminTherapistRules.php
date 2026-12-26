<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Requests;

/**
 * Query and toggle bags of the admin therapist endpoints (AdminTherapistController,
 * AdminTherapistActivityController). Field names are the API's and its 422 keys.
 */
final class AdminTherapistRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function list(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'search' => ['sometimes', 'nullable', 'string', 'max:200'],
            'status' => ['sometimes', 'string', 'in:all,active,suspended,pending'],
            'plan_id' => ['sometimes', 'nullable', 'string'],
            'ending_within' => ['sometimes', 'string', 'in:all,today,week,month,expired,current,reminder,next30'],
            'plan_state' => ['sometimes', 'string', 'in:all,active,expiring,grace,read_only,cancelled'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function active(): array
    {
        return ['is_active' => ['required', 'boolean']];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function patientIdentityPermission(): array
    {
        return ['can_edit_patient_identity' => ['required', 'boolean']];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function activity(): array
    {
        return [
            'period' => ['sometimes', 'string', 'max:40'],
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function quotaPage(): array
    {
        return ['page' => ['sometimes', 'integer', 'min:1']];
    }
}
