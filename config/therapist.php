<?php

return [

    /*
    |--------------------------------------------------------------------------
    | User Roles
    |--------------------------------------------------------------------------
    | Only these roles are allowed. Authorization checks must use these values.
    */
    'roles' => [
        'admin',
        'therapist',
    ],

    /*
    |--------------------------------------------------------------------------
    | Therapist Types (specialization)
    |--------------------------------------------------------------------------
    | Allowed values for user.type when role is therapist. Add new types here
    | and in validation when you introduce new therapist specializations.
    */
    'therapist_types' => [
        'physio',
        // Future: 'dietitian', 'psychologist', ...
    ],

];
