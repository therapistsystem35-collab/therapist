<?php

/*
|--------------------------------------------------------------------------
| Appointment auto close backstop sweep
|--------------------------------------------------------------------------
|
| Each Scheduled appointment gets one delayed job that completes it at its end time. The
| sweep (theralink:sweep-overdue-appointments) completes the ones whose job was lost. It only
| ever touches rows that ended at or after the cutoff, a single instant for every environment,
| so appointments that were already stuck before it shipped are left exactly as they are.
|
*/

return [

    'auto_close_sweep' => [

        'every_minutes' => 5, // how often the sweep runs; must divide 60

        'batch_size' => 200, // rows read per chunk

        'cutoff' => '2026-11-05 00:00:00', // rows that ended before this are never touched

        'cutoff_timezone' => 'Asia/Beirut', // the zone the cutoff wall clock is read in

    ],

];
