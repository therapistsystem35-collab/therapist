<?php

declare(strict_types=1);

/**
 * Copy of the Physio portal pages and shell (resources/js/spa/pages/physio, shells/physio).
 */
// Strings live in resources/lang-parts/en/physio/; a new top-level key goes into a part file there, not here.
return [
    ...require __DIR__.'/../../resources/lang-parts/en/physio/analytics.php',
    ...require __DIR__.'/../../resources/lang-parts/en/physio/appointments.php',
    ...require __DIR__.'/../../resources/lang-parts/en/physio/shell.php',
    ...require __DIR__.'/../../resources/lang-parts/en/physio/exercises.php',
    ...require __DIR__.'/../../resources/lang-parts/en/physio/patients.php',
    ...require __DIR__.'/../../resources/lang-parts/en/physio/settings.php',
    ...require __DIR__.'/../../resources/lang-parts/en/physio/subscription.php',
    ...require __DIR__.'/../../resources/lang-parts/en/physio/templates.php',
    ...require __DIR__.'/../../resources/lang-parts/en/physio/library.php',
    ...require __DIR__.'/../../resources/lang-parts/en/physio/cases.php',
    ...require __DIR__.'/../../resources/lang-parts/en/physio/icf.php',
    ...require __DIR__.'/../../resources/lang-parts/en/physio/patient_health.php',
    ...require __DIR__.'/../../resources/lang-parts/en/physio/sessions.php',
    ...require __DIR__.'/../../resources/lang-parts/en/physio/reminders.php',
];
