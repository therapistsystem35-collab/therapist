<?php

declare(strict_types=1);

/*
| Ceilings for the React-only frontend counters (scripts/ui-debt.sh,
| tests/Support/ReactOnlyDebt.php). Recorded in S0 of
| docs/[09] Sweid/react-conversion/8-react-only-frontend-plan.md.
|
| Only phase Z edits this file. A track that lowers a count leaves its ceiling
| alone: a count below its ceiling never fails.
*/

return [
    'blade_views' => 100,
    'view_calls' => 33,
    'site_css_lines' => 11969,
    'dompdf_refs' => 108,
    'hardcoded_strings' => 2209,
];
