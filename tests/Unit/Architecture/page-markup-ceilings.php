<?php

declare(strict_types=1);

/*
| Ceilings for page markup that the kit should own (PageMarkupRatchetTest). They may only fall: when a count drops,
| lower the number here in the same change. Set from the pages as they stood at the end of Phase 7 (2026-11-07);
| bare_paragraphs, bare_spans and classless_divs raised on 2026-12-20 to the from-play staging state.
*/

return [
    // `<p>` with no props in a page: use Text, or a kit component that renders the copy.
    'bare_paragraphs' => 42,
    // `<span>` with no props in a page.
    'bare_spans' => 58,
    // `<div>` with no props in a page: use Stack, Cluster or Grid.
    'classless_divs' => 26,
    // `variant={cond ? 'a' : 'b'}` on a page: name the intent in the kit instead.
    // 6: the frozen Leads pager moved from raw <button>s to the kit Button (current page = primary).
    'variant_ternaries' => 6,
    // `<SettingsSection>` inside a modal, drawer or sheet file: a modal body is a FormSection or plain Field stack.
    'settings_sections_in_modals' => 3,
];
