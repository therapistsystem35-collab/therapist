<?php

declare(strict_types=1);

/*
| Ceilings for the React-only frontend counters (scripts/ui-debt.sh,
| tests/Support/ReactOnlyDebt.php). Recorded in S0 of
| docs/[09] Sweid/react-conversion/8-react-only-frontend-plan.md and set to 0
| in phase Z: the frontend is React-only, nothing may come back.
*/

return [
    'blade_views' => 0,
    'view_calls' => 0,
    'site_css_lines' => 0,
    'dompdf_refs' => 0,
    'hardcoded_strings' => 0,
];
