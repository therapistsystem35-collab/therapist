<?php

/*
|--------------------------------------------------------------------------
| WhatsApp message log (Admin → System → WhatsApp Messages)
|--------------------------------------------------------------------------
|
| Every message sent through Meta is in outbound_messages; reminders also keep their timeline in
| appointment_reminder_messages. Rows are never deleted. The raw Meta payloads on reminder
| timelines and on orphan webhook events are cleared after raw_payload_retention_days, link clicks
| deleted after click_retention_days.
|
*/

return [

    'click_retention_days' => 180, // days a map or contact link click is kept

    'raw_payload_retention_days' => 30, // days the raw Meta webhook objects are kept

    'per_page_options' => [50, 100, 200], // rows per page the admin can pick

    'default_per_page' => 50, // rows per page when nothing is picked

    'click_fold_seconds' => 30, // a reopen of the same link from the same IP within this many seconds counts once

    'raw_payload_max_bytes' => 16384, // a raw Meta object larger than this is stored as a short notice instead

    // Therapist Reminders page (Physio): the therapist's own reminders, in plain language.

    'therapist_not_delivered_after_hours' => 3, // a sent reminder with no delivery report shows as "No confirmation yet" after this many hours (display only, the row is not changed; a real Meta failure is "Not delivered" at once). Name kept for existing overrides.

    'therapist_default_per_page' => 20, // reminders per page on the therapist page

];
