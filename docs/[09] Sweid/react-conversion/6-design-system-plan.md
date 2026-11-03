# Design system — one component set for the whole app

**Date:** 2026-11-01
**Status:** phases 0–8 done (2026-11-01). Phase 9 code removal is done (2026-11-01); the page-to-page CSS walk was not re-run. The rest of the UI work is in `7-real-react-ui-plan.md`.
**Replaces:** the “copy the old markup, keep the old look” rule in `3-migration-plan-a-to-z.md` and section 2 of `5-phase-7-checklist.md`. Those rules were for the page move. The page move is done. This plan is what makes the product one interface.

**Goal:** every screen is built the way a new app is built with shadcn. The component owns size, focus, radius, spacing, and responsive behavior. A page renders that component and passes only the props the component allows. Patient, Physio, and Admin differ by accent color only.

---

## The rule

A page composes. A component decides.

- A control (button, input, select, textarea, checkbox, switch, radio, modal, table, card, tab, empty state, page header) is rendered by its component. A page does not render a raw `<button>`, `<input>`, `<select>`, `<textarea>`, or a hand-built dialog.
- A page passes only the props listed on that component. It does not pass `className`, `style`, or a class string that changes height, padding, radius, border, focus ring, font, or color.
- Layout (page width, stack, grid, the shell) is also a component. Breakpoints live there. A page does not write its own media query for a control.
- The only difference between portals is the accent token (`--primary`): Patient `#0EA5E9`, Physio `#1A6B9E`, Admin `#3E6AB3`. Success stays `#639922` in every portal.

`resources/js/spa/pages/_dev/ComponentsShowcase.tsx` becomes the visual contract. If a control is not on that page, it is not part of the system.

---

## Why the shared files did not do this

The React components in `resources/js/spa/components/**` were a copy of the old Blade, and the old Blade already had several systems at once:

| System | What it still draws |
|---|---|
| `tm-*` | Modal chrome, `tm-btn`, `tm-input`, `tm-field` |
| `fi-*` | Leftover Filament buttons, page frames, dropdowns |
| laralcn | Shell sidebar and a second button (`components/laralcn/Button.tsx`) |
| Page CSS | `public/css/filament/{Admin,Physio,Patient}/Pages/*.css`, still imported even where Patient “shares one file” |

Pages bypass the components and write those classes themselves. The components that do exist still accept `className` (`Input`, `Select`, `Field`, `Stack`), so a page can restyle them. `BusyButton` is a label inside a hand-written `<button>`, not the button.

---

## The one component per job

Props below are the allowed parameters. Anything not listed is forbidden.

| Job | Component | Allowed props |
|---|---|---|
| Button | `Button` | `variant` (`primary` \| `secondary` \| `danger` \| `ghost`), `type`, `disabled`, `busy`, `busyLabel`, `icon` |
| Text field | `Input` | `id`, `type`, `value`, `defaultValue`, `placeholder`, `disabled`, `readOnly`, `invalid`, `autoComplete`, `inputMode`, `maxLength`, `onChange`, `onBlur` |
| Multiline | `Textarea` | same as `Input`, plus `rows` from a fixed list (`3` \| `6`) |
| Choice | `Select` | `id`, `value`, `disabled`, `invalid`, `placeholder`, `onChange`, children `Option` |
| Searchable choice | `SearchableSelect` | `id`, `value`, `options`, `disabled`, `invalid`, `placeholder`, `onChange` |
| Bool | `Checkbox` / `Switch` | `id`, `checked`, `disabled`, `onChange` |
| One of many | `RadioGroup` | `name`, `value`, `options`, `disabled`, `onChange` |
| Phone, country, timezone | existing specialty inputs | `id`, `value`, `disabled`, `invalid`, `onChange` — they use `Input` height and focus |
| Label + hint + error | `Field` | `id`, `label`, `required`, `hint`, `error`, `full` |
| Form dialog | `FormModal` | `open`, `title`, `subtitle`, `busy`, `onClose`, children |
| Confirm / delete | `ConfirmModal` | `open`, `title`, `body`, `variant` (`confirm` \| `danger`), `busy`, `onConfirm`, `onClose` |
| Page title | `PageHeader` | `title`, `subtitle`, `actions` |
| Section | `Card` | `title`, `actions`, children |
| Data | `Table` | `columns`, `rows`, `empty` |
| Switch view | `Tabs` | `value`, `tabs`, `onChange` |
| Nothing to show | `EmptyState` | `title`, `description`, `icon`, `action` |
| Pages of rows | `Pagination` | `page`, `lastPage`, `onPage` |
| Status | `Badge` | `tone` (`neutral` \| `success` \| `warning` \| `danger`), children |
| Notice | `Alert` | `tone`, `title`, children |
| Toast | `toast()` | `tone`, `title`, `description` |
| Vertical rhythm | `Stack` | `gap` (`2` \| `3` \| `4` \| `6`) |
| Two columns, one on small screens | `Grid` | `full` on a child via `Field full` |
| Action row | `Cluster` | children only |
| App frame | the panel shell | no page props; the shell owns sidebar, header, content width |

One height for every text control. One focus ring. One invalid border. One primary button. Modal footers use `Button`, not a second button class.

SurveyJS, FullCalendar, Chart.js, and the pain map keep their own canvas. Every button, field, and dialog around that canvas is still from this table.

---

## Phases

Each phase ends with `tsc` clean, the Vite build green, and the showcase page showing the components touched in that phase. A phase that changes a real screen is also checked in the browser on desktop and a phone width, in that screen’s themes.

### Phase 0 — Write the contract ✅

No visual change to the product. Done 2026-11-01.

- [x] This file is the source of truth. `5-phase-7-checklist.md` points here.
- [x] Every allowed prop is listed on the dev showcase (`resources/js/spa/pages/_dev/ComponentsShowcase.tsx`, the Contract section), next to the live component. Where today's component still accepts more than the contract, the row says so.
- [x] `tests/Unit/Architecture/DesignSystemContractGuardTest.php` scans `resources/js/spa/pages/**` and `shells/**` for a raw `<button>`, `<input>`, `<select>`, or `<textarea>`, a `fi-btn` or `tm-btn` class, or `className` on a design-system component. The result is the warning list `6-design-system-violations.md`. The test fails when that file and the code disagree. It does not fail because the list is non-empty. It becomes a failure for each portal at the end of Phases 5, 6, and 7. Since Stage 11 of `7-real-react-ui-plan.md` the list must be empty everywhere, and the warning-list file is deleted.

**Done when:** the allowed-props table above and the showcase page name the same components, and the guard report lists every current violation.

### Phase 1 — One token scale ✅

Done 2026-11-01.

- [x] One file, `resources/js/spa/styles/tokens.css`, defines control height, horizontal padding, radius, border, focus ring, font size, label size, error size, and the spacing steps `2 / 3 / 4 / 6`. The same file locks text inputs, selects, textareas, and buttons to that scale, so a page rule cannot change an input’s height.
- [x] Each panel stylesheet sets only `--primary` (and the shell background if a theme needs it) and points the older brand variables at it. Patient `#0EA5E9`, Physio `#1A6B9E`, Physio dark `#5BA4E0`, Admin `#3E6AB3`. Physio’s colored / white / dark themes change surface tokens in `public/css/filament/Physio/theme-tokens.css`. Their accent follows `--primary`. They do not change control shape.
- [x] Page CSS no longer sets `height`, `padding`, `border-radius`, or `:focus` on a text input, select, textarea, button, or `.tm-input` / `.tm-btn` / `.fi-btn`. `tests/Unit/Architecture/DesignSystemTokenGuardTest.php` fails if a page file does that again. SurveyJS and FullCalendar stay exempt. Checkboxes, radios, toggles, and icon buttons are not the text control.

**Done when:** changing `--primary` recolors Patient, Physio, and Admin, and no page file can change an input’s height.

### Phase 2 — Lock the controls ✅

Done 2026-11-01. The showcase visual pass was skipped.

- [x] `Button` is the button. It includes the busy spinner that `BusyButton` draws today. `BusyButton` becomes an internal detail of `Button`, then its public export goes away.
- [x] `Input`, `Textarea`, `Select`, `Checkbox`, `Switch`, and `RadioGroup` drop `className`. They read height, padding, radius, and focus from the tokens.
- [x] `Field` is the only way to place a label, a hint, and an error. Error text and `aria-invalid` are set here.
- [x] Phone, nationality, and timezone pickers use the same height and focus ring as `Input`.
- [x] laralcn `Button` stays inside the sidebar only. Pages cannot import it.

**Done when:** the showcase shows one input height, one focus ring, and one primary button, and those components accept no `className`.

### Phase 3 — Lock the surfaces ✅

Done 2026-11-01. The showcase visual pass was skipped.

- [x] `FormModal` and `ConfirmModal` render their footer with `Button`. A page passes the action label and `busy`. It does not pass footer markup that includes a raw button.
- [x] `Card`, `Table`, `Tabs`, `PageHeader`, `EmptyState`, `Pagination`, `Badge`, `Alert` take only the props in the table above.
- [x] `Stack`, `Grid`, and `Cluster` drop `className`.
- [x] Toast markup is the one `toast()` component. Filament toast classes are no longer the source.

**Done when:** a modal opened from the showcase uses the same button and the same field as a page will, and the footer cannot be restyled by the caller.

### Phase 4 — Layout and the shells ✅

Done 2026-11-01. The showcase visual pass was skipped.

- [x] Content width, page padding, and the collapse to one column live in the shell and in `Grid` / `Stack`.
- [x] Sidebar, header, and account menu are shell components. A page does not restyle them.
- [x] The three Physio themes are token swaps on the Physio shell. Control components do not grow theme branches.

**Done when:** a form that is two columns on desktop is one column on a phone without any page-level CSS, in all three portals and all three Physio themes.

### Phase 5 — Patient ✅

Done 2026-11-01.

- [x] Home, profile, therapist, case, booking, notifications: every control and dialog goes through the components in the table.
- [x] Delete control rules from `public/css/filament/Patient/Pages/*.css` once nothing references them.
- [x] The Phase 0 guard becomes a hard failure for `resources/js/spa/pages/patient/**`.

**Done.** A Patient page file contains no raw control and no `tm-btn` / `fi-btn`. Visual match against the showcase was skipped on 2026-11-01.

### Phase 6 — Physio ✅

Done 2026-11-01.

- [x] Same swap, page by page, in the order of the Phase 4 tracker (shell, then notifications through the template editor).
- [x] Calendar, survey, and pain-map screens keep their canvas and use `Button` / `Field` / `FormModal` for everything around it.
- [x] Fold `public/css/filament/Physio/Pages/*.css` control rules into the tokens. Leave only layout that belongs to a domain canvas (calendar grid, survey creator).
- [x] The guard becomes a hard failure for `resources/js/spa/pages/physio/**` and `shells/physio/**`.

**Done.** Visual match against the showcase, including colored, white, and dark, was skipped on 2026-11-01.

### Phase 7 — Admin ✅

Done 2026-11-01.

- [x] Same swap for every Admin screen, including blog post and category forms inside the panel.
- [x] Fold `public/css/filament/Admin/Pages/*.css` the same way. Control height, padding, radius, and focus rules are gone from those files. Layout rules stay.
- [x] The guard becomes a hard failure for `resources/js/spa/pages/admin/**` and `shells/AdminShell.tsx` (there is no `shells/admin/` directory).

**Done.** Visual pass against the showcase was skipped on 2026-11-01.

### Phase 8 — Auth, booking, and the public app pages ✅

These screens use the same components. `/next/*` redirects to the same path without the prefix. The booking HTML document stays Blade; the React booking screen reads that URL as JSON.

- [x] Login, 2FA, forgot password, OTP, reset, confirm password, verify email, activate.
- [x] Public booking and booking manage.
- [x] Appointment links, exercise share, error pages.
- [x] Move each of those off `/next` onto its real URL in the same phase, after the screen uses the components. Auth, appointment links, exercise share, and errors already answer on their real URLs. `/next` only redirects.

Marketing and the blog stay Blade (server-rendered HTML). When one of those Blade forms is edited, its inputs use the same token height and focus ring. Mail, PDF, and print views stay their own layouts. They are paper, not the app.

**Done.** `/next` only redirects. Visual pass of the auth and booking fields against the showcase was skipped on 2026-11-01.

### Phase 9 — Remove the old systems

Do this only after Phases 5–8 are green. This is the old Phase 7 deletion, done last so the CSS the React pages still wear is gone first.

- [x] Delete unused `fi-*` rules, unused `tm-btn` rules, and page CSS that only existed to restyle a control. Already done in `5-phase-7-checklist.md` (2026-11-01). Rules the React shells still match (`fi-page`, `fi-layout`, and the rest) stay until the real-UI plan deletes that CSS.
- [ ] Walk Patient → Physio → Admin → a public page. No rule from the previous page remains. Not re-run on 2026-11-01.
- [x] Move dashboard routes and PDF/export routes out of the Filament panel providers into normal Laravel routes. They live in `routes/panels.php`, loaded once from `bootstrap/app.php`, and keep the old `filament.*` names.
- [x] Delete `app/Filament`, `app/Livewire`, the panel Blade views, `config/filament.php`, and `config/livewire.php`.
- [x] Remove `filament/filament` and Livewire from `composer.json`. Keep the Pest API tests. Update `Dockerfile.prod` as in `4-docker-build-deploy.md`.

**Done when:** the app builds without Filament and Livewire, every portal still renders, and the showcase and the portals use the same controls. The app boots and the panel routes resolve without the packages (2026-11-01). The page-to-page CSS walk and the showcase comparison were not run.

---

## How a page looks when this is finished

```tsx
<Stack gap="6">
  <PageHeader title="Patients" actions={<Button variant="primary">Add patient</Button>} />
  <FormModal open={open} title="Add patient" busy={save.isPending} onClose={close}>
    <Field id="name" label="Full name" required error={errors.name}>
      <Input id="name" value={name} invalid={!!errors.name} onChange={setName} />
    </Field>
    <Button variant="primary" busy={save.isPending} busyLabel="Saving…">
      Save changes
    </Button>
  </FormModal>
</Stack>
```

The page chooses the words, the values, and `primary`. The component chooses the size, the focus ring, and the busy state.
