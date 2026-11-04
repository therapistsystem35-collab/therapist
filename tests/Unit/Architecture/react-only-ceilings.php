<?php

declare(strict_types=1);

/*
| Ceilings for the React-only frontend counters (scripts/ui-debt.sh,
| tests/Support/ReactOnlyDebt.php), 0 except hardcoded_props: the frontend is
| React-only, nothing may come back. hardcoded_props is the SPA copy still
| waiting for t(); lower its ceiling whenever the count drops, never raise it.
*/

return [
    'blade_views' => 0,
    'view_calls' => 0,
    'site_css_lines' => 0,
    'dompdf_refs' => 0,
    'hardcoded_strings' => 0,
    'hardcoded_props' => 1334,
];
