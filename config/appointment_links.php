<?php

/*
|--------------------------------------------------------------------------
| Appointment links (/map/{code}, /contact/{code})
|--------------------------------------------------------------------------
|
| The map and contact buttons of the WhatsApp appointment messages. A code expires this many days
| after the appointment day, and each IP may open this many links per minute.
|
*/

return [

    'days_after_appointment' => 7, // days a map or contact code lives after the appointment day

    'per_minute' => 30, // map and contact links one IP may open per minute

];
