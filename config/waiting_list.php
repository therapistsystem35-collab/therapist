<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Public waitlist visibility cutoff
    |--------------------------------------------------------------------------
    |
    | The homepage waitlist section is shown only while "now" is strictly
    | before this date (app timezone). On and after this day the section is
    | hidden and POSTs are rejected.
    |
    */
    'hide_from' => env('WAITING_LIST_HIDE_FROM', '2026-09-01'),

    'limits' => [
        'full_name_max' => 120,
        'phone_max' => 30,
        'email_max' => 254,
    ],

];
