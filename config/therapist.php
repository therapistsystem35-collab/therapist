<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | User Roles
    |--------------------------------------------------------------------------
    |
    | Stored on users.role. Authorization must use these values only.
    |
    */
    'roles' => [
        'admin',
        'therapist',
        'patient',
    ],

    /*
    |--------------------------------------------------------------------------
    | Therapist profile types (specialization)
    |--------------------------------------------------------------------------
    |
    | Stored on therapist_profiles.type — not on users. Values must match the
    | therapist_profiles.type enum in your migrations.
    |
    */
    'therapist_profile_types' => [
        'Physical Therapist',
        'psychologists',
        'psychiatrists',
    ],

];
