<?php

declare(strict_types=1);

/**
 * Copy of the Physio portal pages and shell (resources/js/spa/pages/physio, shells/physio).
 */
// Strings live in resources/lang-parts/fr/physio/; a new top-level key goes into a part file there, not here.
return [
    ...require __DIR__.'/../../resources/lang-parts/fr/physio/analytics.php',
    ...require __DIR__.'/../../resources/lang-parts/fr/physio/appointments.php',
    ...require __DIR__.'/../../resources/lang-parts/fr/physio/shell.php',
    ...require __DIR__.'/../../resources/lang-parts/fr/physio/exercises.php',
    ...require __DIR__.'/../../resources/lang-parts/fr/physio/patients.php',
    ...require __DIR__.'/../../resources/lang-parts/fr/physio/settings.php',
    ...require __DIR__.'/../../resources/lang-parts/fr/physio/subscription.php',
    ...require __DIR__.'/../../resources/lang-parts/fr/physio/templates.php',
    ...require __DIR__.'/../../resources/lang-parts/fr/physio/library.php',
    ...require __DIR__.'/../../resources/lang-parts/fr/physio/cases.php',
    ...require __DIR__.'/../../resources/lang-parts/fr/physio/icf.php',
    ...require __DIR__.'/../../resources/lang-parts/fr/physio/patient_health.php',
    ...require __DIR__.'/../../resources/lang-parts/fr/physio/sessions.php',
    ...require __DIR__.'/../../resources/lang-parts/fr/physio/reminders.php',
];
