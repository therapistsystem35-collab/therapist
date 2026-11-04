<?php

/*
|--------------------------------------------------------------------------
| WhatsApp reminder log (Admin → System → WhatsApp Reminders)
|--------------------------------------------------------------------------
|
| Every appointment reminder sent through Meta, with its timeline. Rows and link clicks are deleted
| after retention_days. The raw Meta payloads on the timeline are cleared sooner, after
| raw_payload_retention_days, while the rest of the row stays.
|
*/

return [

    'retention_days' => 180, // days a reminder message, its timeline and its link clicks are kept

    'raw_payload_retention_days' => 30, // days the raw Meta webhook objects are kept on the timeline

    'per_page_options' => [50, 100, 200], // rows per page the admin can pick

    'default_per_page' => 50, // rows per page when nothing is picked

    'click_fold_seconds' => 30, // a reopen of the same link from the same IP within this many seconds counts once

    'raw_payload_max_bytes' => 16384, // a raw Meta object larger than this is stored as a short notice instead

];
