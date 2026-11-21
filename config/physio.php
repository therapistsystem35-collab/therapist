<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Recent patients (Physio patients search)
    |--------------------------------------------------------------------------
    |
    | How many patients the topbar search remembers per therapist. Stored in
    | the session as patient ids only, newest first.
    |
    */
    'recent_patients' => [
        'limit' => 5,
    ],

];
