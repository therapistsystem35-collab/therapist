<?php

declare(strict_types=1);

/**
 * Copy of the Physio portal pages and shell (resources/js/spa/pages/physio, shells/physio).
 * Arabic mirrors the English until the portals are translated.
 */
// Strings live in resources/lang-parts/ar/physio/; a new top-level key goes into a part file there, not here.
return [
    ...require __DIR__.'/../../resources/lang-parts/ar/physio/analytics.php',
    ...require __DIR__.'/../../resources/lang-parts/ar/physio/appointments.php',
    ...require __DIR__.'/../../resources/lang-parts/ar/physio/shell.php',
    ...require __DIR__.'/../../resources/lang-parts/ar/physio/exercises.php',
    ...require __DIR__.'/../../resources/lang-parts/ar/physio/patients.php',
    ...require __DIR__.'/../../resources/lang-parts/ar/physio/settings.php',
    ...require __DIR__.'/../../resources/lang-parts/ar/physio/subscription.php',
    ...require __DIR__.'/../../resources/lang-parts/ar/physio/templates.php',
    ...require __DIR__.'/../../resources/lang-parts/ar/physio/library.php',
    ...require __DIR__.'/../../resources/lang-parts/ar/physio/cases.php',
    ...require __DIR__.'/../../resources/lang-parts/ar/physio/icf.php',
    ...require __DIR__.'/../../resources/lang-parts/ar/physio/patient_health.php',
    ...require __DIR__.'/../../resources/lang-parts/ar/physio/sessions.php',
    ...require __DIR__.'/../../resources/lang-parts/ar/physio/reminders.php',
];
