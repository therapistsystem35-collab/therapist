<?php

/**
 * Hard stop before Laravel boots (and before RefreshDatabase can run migrate:fresh).
 *
 * Allowed names end in _test, _testing or _testing_iso (the Browser isolation DB).
 * Anything else, including the dev database `therapist`, aborts the run.
 */
if (! function_exists('assertSafeTestDatabase')) {
    function assertSafeTestDatabase(string $database): void
    {
        if (preg_match('/_(test|testing|testing_iso)$/', $database) !== 1) {
            throw new RuntimeException(
                "DANGER: refusing to run tests against database '{$database}'. ".
                'Test databases must end in _test or _testing. Unset PEST_DB_DATABASE or point it at a testing database.'
            );
        }
    }
}
