<?php

declare(strict_types=1);

/*
| Ceilings for page markup that the kit should own (PageMarkupRatchetTest). They may only fall: when a count drops,
| lower the number here in the same change. Set from the pages as they stood at the end of Phase 7 (2026-11-07).
*/

return [
    // `<p>` with no props in a page: use Text, or a kit component that renders the copy.
    'bare_paragraphs' => 108,
    // `<span>` with no props in a page.
    'bare_spans' => 68,
    // `<div>` with no props in a page: use Stack, Cluster or Grid.
    'classless_divs' => 10,
    // `variant={cond ? 'a' : 'b'}` on a page: name the intent in the kit instead.
    'variant_ternaries' => 8,
    // `<SettingsSection>` inside a modal, drawer or sheet file: a modal body is a FormSection or plain Field stack.
    'settings_sections_in_modals' => 5,
];
