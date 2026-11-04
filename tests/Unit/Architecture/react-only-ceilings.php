<?php

declare(strict_types=1);

/*
| Ceilings for the React-only frontend counters (scripts/ui-debt.sh,
| tests/Support/ReactOnlyDebt.php), all 0: the frontend is React-only,
| nothing may come back.
*/

return [
    'blade_views' => 0,
    'view_calls' => 0,
    'site_css_lines' => 0,
    'dompdf_refs' => 0,
    'hardcoded_strings' => 0,
];
