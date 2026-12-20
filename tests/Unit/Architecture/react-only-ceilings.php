<?php

declare(strict_types=1);

/*
| Ceilings for the React-only frontend counters (scripts/ui-debt.sh,
| tests/Support/ReactOnlyDebt.php). The frontend is React-only and its copy
| reads from lang/{en,ar} through t(). The two hardcoded counts were raised on
| 2026-12-20 to the from-play staging state (mostly the ported Admin Leads and
| WhatsApp Messages pages); they may only go down.
*/

return [
    'blade_views' => 0,
    'view_calls' => 0,
    'site_css_lines' => 0,
    'dompdf_refs' => 0,
    'hardcoded_strings' => 193,
    'hardcoded_props' => 52,
];
