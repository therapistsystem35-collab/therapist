# React CSS → Tailwind: batch 4 (Patient portal: shell, book appointment, notifications, therapist detail, home)

Branch `work/from-play`, uncommitted. Date: 2026-11-28. Track: [recon](react-css-to-tailwind-recon.md), [batch 0](react-css-to-tailwind-batch-0.md).

**Scope.** The batch started with all Patient CSS. Partway through, the coordinator moved `styles/patient/case-detail.css` and
`styles/patient/profile.css` (with their pages and components) to two other agents. Neither file was touched here.
This batch covers:
- `patient-shell.css`
- `patient-tokens.css`
- `dark-theme.css`
- `book-appointment.css`
- `notifications.css`
- `therapist-detail.css`
- `home.css`
- the components each of these styles.

**Rule for what stays CSS.** The harness renders 6 Patient routes (colored + dark, en/ar, 4 widths, 13 states). A rule whose element or state the harness never renders cannot be proved at 0 px, so it was left exactly as it was. Each one is listed below.

## 1. Results

| File | Styling rules (ceiling) | Hex (ceiling) |
|---|---:|---:|
| `styles/patient-shell.css` | 139 → **35** | 2 → 2 |
| `styles/patient/book-appointment.css` | 27 → **9** | 9 → **5** |
| `styles/patient/notifications.css` | 41 → **36** | 24 → 24 |
| `styles/patient/therapist-detail.css` | 66 → **14** | 26 → **4** |
| `styles/patient/home.css` | 110 → **62** | 97 → **79** |
| `styles/patient-tokens.css` | 0 → 0 | 0 → 0 |
| `styles/dark-theme.css` | 1 → 1 (untouched) | 0 → 0 |
| **Total** | **384 → 165** (−219) | 158 → 114 |

The ceilings are lowered in `tests/Unit/Architecture/styling-source-ceilings.php`, with targeted edits to these entries only.

**Patient sheet** (`patient-*.css` from a `vite build`):

| Build | Raw (bytes) | Gzip (bytes) | Notes |
|---|---:|---:|---|
| `b4-before` | 429,909 | 61,578 | Before any batch 4 edit, with the other agents' work at that time. |
| `b4-home` | 423,425 | 61,499 | All batch 4 work, a few minutes later: −6,484 raw / −79 gzip. |
| `b4-final` | 433,141 | 62,978 | Also contains the other agents' in-progress edits from that time, e.g. the case-detail and profile ports, which add utilities to this sheet. Not comparable on its own. |

**Screenshot diffs** (patient portal, against the locked baseline, `diff --subset`):

| Run | What | Result |
|---|---|---|
| `b4-before` | Pre-edit build, full portal (sanity) | 144/144 identical |
| `b4-shell` | Shell only, full portal | 144/144 identical |
| `b4-book` | Shell + book appointment, full portal | 144/144 identical |
| `b4-td` | + notifications + in-page breadcrumb + therapist detail, full portal | 140/144 identical: 4 notifications shots (colored ≥768) differed. See 4.1: a flake, not a change. |
| `b4-td` notifications re-capture | Patient notifications route (16 default + 8 state shots) | **24/24 identical** |
| `b4-td` Physio notifications route | Physio must stay unchanged | **32/32 identical** |
| `b4-home` | + home: routes home, book-appointment, therapist-detail | **72/72 identical** |
| `b4-final` | Full patient portal + Physio notifications | see section 7 |

**Tests**
- Patient Vitest (`CI=true`), before and after: 9 files / 82 tests before. After: 10 files / 86 tests, all passing. The run included `PatientShell.test`, `NotificationsPage.test`, every `pages/patient/*.test`, `portalSources.test` and `cn.test`.
- tsc: the same 10 known errors, none new.
- Architecture (`tests/Unit/Architecture`): 11 failed, 110 passed. The 11 are exactly the known HEAD failures: ComponentKit, DataDisplayPrimitive, DesignSystemContract ×4, DesignSystemToken, PageMarkupRatchet, TranslationSource ×2, UiDebt.
  - `StylingSourceGuardTest` and `CssReachabilityGuardTest` pass.
  - Two new entries in already-failing guards were caught and fixed. One was a `tm-btn` word in a doc comment under `components/` (DesignSystemContract "components"). The other was a `[color-mix(…)]` arbitrary class in `shells/patient/classes.ts` (DesignSystemToken); those three colours are now tokens. After both fixes, no failing guard lists a batch 4 file.

## 2. What changed, per file

### `patient-shell.css` → `shells/patient/classes.ts` (new)
Components touched:
- `PatientLayout`
- `PatientSidebarBody`
- `PatientAccountMenu`
- `PatientAvatar`
- `PatientBreadcrumb`
- `PatientLocaleToggle`
- `PatientMobileNav`
- `PatientNotificationCount`: gains an optional `className`, used by the mobile nav for its badge offset.

Every base, hover, focus, media and RTL rule of the shell is a utility now: frame, sidebar, rail, brand, nav, badge, footer, avatar, sign-out, inset card, top bar, breadcrumb, mobile brand, account menu, language switch, body/page and mobile nav.

Left as CSS (35 rules):
- **Collapsed icon rail** (18): the `[data-state="collapsed"]` / `[data-collapsible="icon"]` rules, including the two white-theme collapsed icon rules. The harness never collapses the sidebar.
- **White theme** (5 + 2 in the sheet): the harness captures colored and dark only.
- **Phone sheet** (overlay/panel/inner, RTL animation): opened only by Ctrl/Cmd+B. No harness state.
- `@media (pointer: coarse)` and `@media (prefers-reduced-motion)`: the harness emulates neither.
- **Kept on purpose:**
  - the shadcn alias variables on `.pshell` (a variables-only block);
  - the portal-wide focus ring `.pshell :is(a, button, …):focus-visible`;
  - the portal-wide `svg:not(.fc-icon)` 2em cap;
  - the `html.pshell-sheet-open` and `html:has([data-pshell])` rules;
  - the two dark `!important` text blankets, which reach every descendant tag;
  - the notifications `--patient-shell-base-text` override.

All kept rules are unlayered and more specific than the old base rules, so they win over the new utilities exactly where they used to win over the old base rules. The BEM names they select stay in the markup as hooks. `.pshell-account-menu__trigger` also stays because the harness clicks it.

### `book-appointment.css` → `BookAppointmentPage` + `components/patient/PatientPageHeader.tsx` (new)
Converted: the `.pt-book` column, the page header and the row-actions layout. The back link is now `md:hidden`.

Deleted as dead code:
- the two `.tm-btn--cancel` rules: nothing under `.pt-book` prints that class;
- the `.pt-book :is(a, button, summary):focus-visible` rule: identical declarations and specificity to the shell's focus rule.

Left as CSS: every `.tm-btn` face. The confirm and cancel buttons render only after a time is picked or for a cancellable booking, and the fixture has neither.

### `notifications.css` → `pages/shared/NotificationsPage.tsx` (Physio-safe)
- Three page-owned spacing rules became utilities: the controls margin, the select-all height (45px / 49px at ≤1100) and the pagination strip.
- They are gated on `panel === 'patient'`. `cn()` drops the shared `min-h-11` only on the patient select-all bar. The merge was checked.
- Physio markup is byte-for-byte the same class set, and its notifications route is 32/32 identical.

Left as CSS (36 rules): everything that styles children this page cannot pass classes to without editing shared components. Those components belong to other agents:
- `FilterBar` internals (`> div > div:nth-child(n)`);
- `NotificationRow` (row grid, title, time bidi);
- `Pagination`;
- the kit filter popover and toggle items;
- `Checkbox`.

The first dark rule also lists the page's own boxes next to those kit children, so it was kept whole.

### `therapist-detail.css` → `components/patient/therapist/{classes.ts, TherapistCaseCard.tsx}` (new), `TherapistDetailView`, `PatientPageBreadcrumb`, `components/patient/classes.ts` (new)
- **Converted:** the page column, header (via `PatientPageHeader` with `meta` badges), contact details, section label, masked folder icon, group headings, case list, case cards, case button, empty state, and the in-page breadcrumb (`PatientPageBreadcrumb`, also used by the case page).
- **Dark colours:** where production forced a dark colour, the colour is a token that switches in `patient-tokens.css` (`--pt-badge-*`, `--pt-td-*`, `--pt-crumb-*`). Elsewhere it is `dark:`.
- **Split:** `TherapistCaseCard` was split out so the view stays under 200 lines.
- **Kept as CSS** (portal-wide rules other pages still print):
  - `.pt-back-link`: the case page;
  - the `.admin-page-header__*` parts and header badges: the case page;
  - `.contact-link`: home, plus the therapist page, which keeps the class because `TherapistDetailPage.test` queries `a.contact-link`;
  - its dark colour;
  - the empty state's `--td-empty-*` variables, as a variables-only block.

The header, badge and back-link rules can go once the case-detail port stops printing those classes. That agent was told.

### `home.css` → `pages/patient/components/{homeClasses.ts, HomeTherapistCard.tsx}` (new), `HomePage`
- **Converted:** the page column (including its dark surface), the header with its actions slot, the stats strip, the care-team section and label, the grid, the card body (panel, identity, title row, name, active badge, type, contact summary, tags row, case count, actions row), and the reports empty state with its amber pill.
- **Fixed:** the `pt-section` class, which collided with Tailwind's `pt-section` utility (recon E5.4), is gone.
- **`!` utilities:** production's dark blankets stay as CSS (see the list below). Where production let a colour beat them, the utility is `!`, because important layered rules beat normal unlayered ones. This applies to:
  - the subtitle, stat label and therapist type (#a8b7cc = dark `--pt-text-muted`);
  - the active badge's border.
- **Kept as CSS** (62 rules):
  - the guardian banner and care-team notices (`.pt-home-top`);
  - the pending/declined/waiting card faces, and therefore the card frame they recolour;
  - the inactive badge;
  - the contact list inside the closed `<details>`;
  - the access tags;
  - all `.tm-btn` faces;
  - the compact empty state;
  - the dark blankets: `:is(h1…button)` white, `.pt-home svg` white, `.pt-therapist-card *` border .24.

### `patient-tokens.css`, `tokens.css`, `cn.ts`
- **`patient-tokens.css`:** new "Page colours (batch 4)" sections in the light and dark blocks:
  - `--pt-crumb-*`, `--pt-folder-icon`, `--pt-badge-*`, `--pt-td-*`, `--pt-home-*`;
  - `--tl-empty-*`, moved out of home.css;
  - `--patient-shell-email-text` and `--patient-shell-lang-{hover,focus}-border` (the old color-mix values).
- **`tokens.css`:** their `@theme inline` names, in a new "Patient pages (batch 4)" block at the end of the theme-name area.
- **`cn.ts`:** the names, on a "patient pages (batch 4)" line.
- **`dark-theme.css`:** unchanged. Its one rule, `color-scheme: dark` on the Admin, Physio and Patient `html`, is shared with the other portals.

## 3. Decisions

1. **Unverifiable means untouched.** This covers states, faces and pages the harness never renders: collapsed rail, white theme, phone sheet, coarse pointer, reduced motion, unrendered buttons, cards and banners. Hover and focus rules on rendered elements were converted, as exact `[&:hover]:` / `focus-visible:` translations.
2. **Plain `:hover` becomes `[&:hover]:`**, not `hover:`, because the old rules had no `@media (hover: hover)`. The language switch uses `[&:hover:not(:focus-visible)]` so focus still wins over hover, as the old source order did.
3. **Dark colours that production forced** are tokens that switch in `patient-tokens.css`, rather than `dark:` pairs. Pure white uses `dark:text-white` (`--color-white` is `#fff`).
4. **`!` is used only to beat a kept unlayered blanket** where production's colour already won over it (home: 4 utilities).
5. **Shared components for the patient pages:** `PatientPageHeader` (title/subtitle/meta/actions/data-pt/dir/colour props) and `components/patient/classes.ts` (`patientBackLinkClass`, `patientContactSummaryClass`, `patientStatusBadge` cva).
6. **Mobile nav link and icon utilities apply at every width.** The old rules sat inside `@media (max-width: 767px)`, but the bar is `display:none` above that, so nothing renders differently. Their computed styles differ above 767px, with no visual effect.
7. **Visually inert declarations were dropped**, with nothing rendered differently:
   - the sidebar inner's `border: 0 solid …` with side colours (zero width);
   - redundant `box-sizing: border-box` (preflight sets it);
   - `box-shadow: none` and `border: 0` on elements that have neither.
8. **`rounded-full` replaces `9999px` radii.** It renders the same on these small elements.
9. **Shadows are composed by Tailwind** (`shadow-*` adds transparent ring layers). These render identically.
10. **`--patient-shell-*` sizes are read through `(--var)` utilities.** Sizes are not colours, so no new names were added for them.
11. **NotificationsPage changes are gated on `panel === 'patient'`.** The class strings now go through `cn()`; the merges were checked: nothing dropped except the intended `min-h-11`.
12. **Test-read hooks kept:**
    - `pt-desktop-breadcrumb` (`PatientTrail.test`);
    - `contact-link` (`TherapistDetailPage.test`);
    - `pshell-account-menu__trigger` (the harness).

## 4. Notes

### 4.1 The `b4-td` notifications flake
- **What happened:** the first full capture of `b4-td` showed 4 notifications shots (colored, en 768/1024/1440, ar 768) with the controls card 3–4 px shorter and the content below 3 px higher.
- **Probe:** a `PROBE_POINT` probe of the same build showed the same filter-button and card geometry as the earlier passing build. The CSS atoms of the two builds differ only by the intended rules.
- **Re-capture:** the notifications route captured again from the unchanged build was **24/24 identical**.
- **Likely cause:** most likely timing. The filter button receives its `data-pt="notif-filter-btn"` hook in an effect, and the 44px height rule keys on it.

### 4.2 Other
- No vite build went to `public/build`, and the baseline was never written. Run, diff and build folders were deleted after reading. `b4-final` is kept.

## 5. Left for later (not done here)
- Everything listed above as kept CSS, mainly the white theme and collapsed rail, which needs harness states first.
- Shared-component work:
  - `FilterBar`, `NotificationRow`, `Pagination` patient props, for notifications;
  - one patient `.tm-btn` component, once its ghost, cancel and disabled faces can be captured.
- The portal-wide header, badge and back-link rules in `therapist-detail.css`. These are for the case-detail owner.

## 6. Files

- **New:**
  - `shells/patient/classes.ts`
  - `components/patient/{PatientPageHeader.tsx, classes.ts}`
  - `components/patient/therapist/{classes.ts, TherapistCaseCard.tsx}`
  - `pages/patient/components/{homeClasses.ts, HomeTherapistCard.tsx}`
- **Changed:**
  - shell: `shells/patient/{PatientLayout, PatientSidebarBody, PatientAccountMenu, PatientAvatar, PatientBreadcrumb, PatientLocaleToggle, PatientMobileNav, PatientNotificationCount}.tsx`
  - pages and components: `pages/patient/{BookAppointmentPage, HomePage}.tsx`, `pages/shared/NotificationsPage.tsx`, `components/patient/{PatientPageBreadcrumb.tsx, therapist/TherapistDetailView.tsx}`
  - CSS: `styles/{patient-shell, patient-tokens, tokens}.css`, `styles/patient/{book-appointment, notifications, therapist-detail, home}.css`
  - other: `lib/cn.ts`, `tests/Unit/Architecture/styling-source-ceilings.php`

## 7. Final check
**Builds and captures**
- Build `b4-final` was made from the whole tree after the last batch 4 edit (the color-mix tokens).
- Full Patient portal capture (`--workers 3`, 841 s): **143/144 identical, 1 different.**
  - The different shot is `notifications__default__colored__en__1440`, 73,713 px. It has the same signature as the 4.1 flake: the controls card is ~4 px shorter and everything below moves up.
  - The same shot was captured again 3 times from the same build: **3/3 identical**.
- Physio notifications from `b4-final`: **32/32 identical**.

**Notifications flake: what is and is not proved**
- I could not reproduce it on demand.
- Every time this route was re-captured, it was identical: 24/24 for the route and 3/3 for the single shot.
- The 44px rule it depends on is unchanged batch-0 CSS keyed on a `data-pt` attribute that `NotificationsPage` sets imperatively in an effect. A shorter card matches that attribute being briefly missing when the screenshot is taken.
- I did not prove that the pre-batch build never shows it. That build passed both full captures it had (`b4-before`, `b4-book`). The flake appeared in 2 of the 3 full captures that included the notifications edit, both times under load from parallel agents.
- **Treat it as open.** A clean re-run of this route on a quiet machine, or a harness wait on `[data-pt=notif-filter-btn]`, would settle it.

**Tests on the final tree**
- Patient Vitest: 10 files / 86 tests passed.
- tsc: 10 known errors.
- Architecture: the 11 known failures. StylingSourceGuard and CssReachability pass.
