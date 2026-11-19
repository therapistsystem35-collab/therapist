# Physio patient profile: React vs production recon

Date: 2026-11-17. Branch `work/from-play` @ `32515235e`; production `origin/main` @ `7ed32dccd`.
Read-only. Nothing was changed.

## Scope and sources

- Page: physio patient profile, `/physio-dashboard/patients/profile?patient_id=…`.
- Production screenshot: `docs/najdi/audits/image.png`. It is the only screenshot in the repo. Images 1 (React) and 3 (production) were not attached to the chat, so the React side below comes from code. Where the brief described image 1, that description is checked against the code.
- Only the four visible parts are covered: (1) header and breadcrumb, (2) Patient information section, (3) cases table, (4) shell around the page. Menus, modals and other pages are out of scope.

Production files (`origin/main`):
- `app/Filament/Physio/Patients/Pages/PatientProfile.php` (page, mount, breadcrumbs)
- `resources/views/filament/physio/patients/profile.blade.php` (page view)
- `resources/views/filament/physio/patients/partials/patient-info-summary.blade.php` (info section)
- `resources/views/filament/physio/patients/partials/cases-list-section.blade.php` (cases table)
- `app/Filament/Physio/Patients/Concerns/ManagesPatientCasesList.php` (case query, search, paging)
- `public/css/filament/Physio/Patient/patientDetails.css`, `public/css/filament/Physio/Patient/patientCase.css` (styles)

React files (HEAD):
- [PatientProfilePage.tsx](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx) (whole page)
- [patientProfile.ts](../../../resources/js/spa/lib/api/physio/patientProfile.ts) (`usePatientProfile`, `useBookingStrikes`)
- [PatientRecordNav.tsx](../../../resources/js/spa/pages/physio/patients/PatientRecordNav.tsx), [BookingStrikesCard.tsx](../../../resources/js/spa/pages/physio/patients/BookingStrikesCard.tsx)

Backend feeding React:
- `GET api/physio/patients/{patient}/profile` → `PhysioPatientProfileController@show` ([PhysioPatientProfileController.php:81](../../../app/Http/Controllers/Api/Physio/PhysioPatientProfileController.php#L81)). Middleware: `api`, `auth:sanctum`, `throttle:api`, `EnsureUserIsPhysioTherapist`. Ownership goes through `PhysioRecords::patient()` (`findForTherapist` + policy `view`, 403 otherwise).
- Response: [PatientProfileResource.php](../../../app/Http/Resources/Physio/PatientProfile/PatientProfileResource.php), which spreads [PatientHeaderResource.php](../../../app/Http/Resources/Shared/Patients/PatientHeaderResource.php) and one [PatientProfileCaseResource.php](../../../app/Http/Resources/Physio/PatientProfile/PatientProfileCaseResource.php) per case.

---

## 1. Header and breadcrumb

| Element | Production (screenshot + code) | React (code) | Feeds React | Data correct and complete? |
|---|---|---|---|---|
| Breadcrumb | "**Patients** / Hsen Test Najdi" in the **page body**, under the top bar. Patients is a blue link and the name is plain text. Rendered by `<x-ui.breadcrumb>` (`profile.blade.php:308`). Items come from `BuildsPhysioPatientBreadcrumbs::patientProfilePageBreadcrumbItems`. The top bar shows only "Physio" (section 4). | **No breadcrumb in the page body.** The page sets the same two items with `usePageMeta({ breadcrumbs })` ([PatientProfilePage.tsx:81-87](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L81-L87)), and the shell draws them in the **top bar** in place of "Physio" ([AppShell.tsx:124,165](../../../resources/js/spa/shells/shared/AppShell.tsx#L124)). | `data.name` | Yes. The name is `User::fullName()` in both. The drift is placement only: production has "Physio" in the top bar and "Patients / name" in the body. |
| Avatar + name | Initials circle "HN" followed by the name as an `h1`, on the page background with no card (`profile.blade.php:312-319`). | Initials `Avatar` and the name as an `h2`, inside the header of the info `Card`, followed by "File P-0015" and a copy button ([:238-269](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L238-L269)). | `data.initials`, `data.name`, `data.file_no` | Yes. Layout differs: production has no card around the name, and file number and copy button are not in production's header (the file number sits in the Identity box). |
| Schedule button | Outlined button with a calendar icon at the top right of the header row (`:322-324`). | `Button variant="secondary"` with a calendar icon ([:233](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L233)). It sits in the tabs row above the card, not in the name row. | none | n/a |
| ⋮ button | Square outlined icon button (`:326-335`). | `Button variant="ghost" iconOnly` ([:197-198](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L197-L198)). Ghost style, so it has no outline. | none | n/a |
| Overview / History / Intake / Visits tabs | **Not visible on desktop.** Production has the same four links in `partials/mobile-record-nav.blade.php`, but `mobile-flow.css` (`display:none`, grid only at `max-width:1023px`) shows them only below 1024px. | `PatientRecordNav` is drawn at every width, on the first row of the page ([:231](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L231)). Added in `c12a8e06f` (2026-11-03, ali, "Share patient record tabs across the Physio nested pages"), which is only on `work/from-play`. | URLs built on the client; Visits uses `data.links.appointments` | Data is fine. The drift is the breakpoint: production shows these tabs on phone and tablet only. |
| "Online booking" card | **Not on production.** `origin/main` has no `app/Domains/Booking` and no booking-strikes code. | `BookingStrikesCard` is placed under the info card ([:294](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L294)). It is hidden when `available` is false. | `GET api/physio/patients/{patient}/booking-strikes` → `PhysioBookingStrikesController@show`, through `useBookingStrikes` | Booking came from the `booking-appointment` branch. The strikes work is commit `eca8cf246` "T11(booking): strikes and blocklist" (2026-10-04, Najdi), which was merged into `play` in `9e2c8182c` ("Merge booking-appointment into play: online booking Parts A to C and Meta WhatsApp"). `work/from-play` branches from `play`. The card was added to this page in `6749ff848` (2026-11-04, ali). |

## 2. Patient information section

Production: `patient-info-summary.blade.php`, included from `profile.blade.php:387-419`. React: one `Card` + `DescriptionList columns={5}` ([PatientProfilePage.tsx:238-292](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L238-L292)).

### 2a. Section frame

| Element | Production | React | Data correct and complete? |
|---|---|---|---|
| Eyebrow "PATIENT INFORMATION" | `h2.pp-section-label` (`:51`). Uppercase, 700 weight, .08em tracking (`patientDetails.css:309`). | **Missing.** The card header holds the avatar, name and file number. | n/a (static) |
| Subtitle "Demographics and contact" | `p.pp-section-sub` (`:52-55`). It changes to "Show details" when collapsed. | **Missing.** | n/a |
| "● Active" badge | Green pill with a dot (`:58-68`). Active means at least one case with status `active`. | `Badge tone="success"` **without `dot`** ([:272](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L272)). Same rule: `active_cases > 0`. | Yes, `active_cases` matches production's `$activeCasesCount`. |
| Collapse chevron | A toggle button that collapses the body (`:42-73`). Its state is saved in `theralinkPhysioUiPrefs` (`infoOpen`), and it starts collapsed on phones (`profile.blade.php:94,129`). | **Missing.** The card cannot be collapsed. | n/a |

### 2b. Identity box

| Row | Production | React | Feeds React | Data correct and complete? |
|---|---|---|---|---|
| Box title "IDENTITY" | `h3.pp-info-group__title` (`:85`) | **Missing.** There are no grouped boxes; everything is one row of 5 label/value pairs. | n/a | n/a |
| File number "P-0015" | `$patient->file_no` or "—" (`:88-89`) | Shown in the card header as "File P-0015" with a copy button, not in a box. | `file_no` (`PatientProfileResource.php:56`) | Yes. |
| Age "—" | "36 yrs", shown only when there is a date of birth and age > 0 (`profile.blade.php:281-282,296`) | Merged into one cell, "Gender / age" = `Female · 36 yrs` ([:280](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L280)) | `age` (`PatientHeaderResource.php:51`) | Mostly. The Resource returns "0 yrs" for a child under one, where production shows "—". |
| Gender "Female" | Male/Female, else "—" (`profile.blade.php:276-280`) | Merged with age as above. With no gender it renders "— · 36 yrs". | `gender` (`PatientHeaderResource.php:52`, `Gender::label()`) | Yes for the value. The merged cell is a layout drift. |
| Date of birth "—" | `date_of_birth` as "M d, Y" (`:100-103`) | **Missing.** | **Not in the Resource.** | **No.** `PatientProfileResource` / `PatientHeaderResource` do not return `date_of_birth`. |

### 2c. Contact box

| Row | Production | React | Feeds React | Data correct and complete? |
|---|---|---|---|---|
| Box title "CONTACT" | `:109` | **Missing** | n/a | n/a |
| Phone "+961 81 995 000" in blue | `<a href="tel:…" class="pp-info-link">@phoneDisplay(…)</a>` (`:112-118`). Blue comes from `--tl-panel-accent` (`patientDetails.css:103`). The `@phoneDisplay` directive is in `AppServiceProvider.php:134` on main. | Plain text `data.phone ?? '—'` ([:281](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L281)). Not a link, not blue, not grouped. | `phone` = raw `$account->phone` (`PatientProfileResource.php:65`) | **No.** The raw stored value (compact E.164, e.g. `+96181995000`) is sent without display formatting. `App\Domains\Patients\Support\PhoneDisplayFormatter` exists on HEAD but is not used here. React also needs a `tel:` href. |
| Email "—" | `mailto:` link, truncated with a title tooltip (`:121-129`) | Plain text `data.email ?? '—'` ([:282](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L282)) | `email` (`:66`) | Yes for the value. The link is missing in React. |

### 2d. Tiles on the right

| Tile | Production | React | Feeds React | Data correct and complete? |
|---|---|---|---|---|
| CASES "2 active" | A button that scrolls to the cases table (`:180-196`). Shows "N active", plus a muted "/ total" only when total ≠ active, and "None yet" when there are no cases. | A plain description item, "2 active of 2" ([:283](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L283), `active_of_total`). Not clickable, wording differs, and it is never "None yet". | `active_cases`, `total_cases` (`PatientHeaderResource.php:54-55`) | Yes, the counts are enough to render production's text. |
| NEXT VISIT "Book now" | With no appointment: a button that opens the booking modal (`:213-218`). With one: a link to the appointment chain showing "M d · time" (`:197-204`). | Text only: "No upcoming visit", or `YYYY-MM-DD time` ([:284-289](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L284-L289)). Not clickable. "Book now" does not exist. | `next_appointment.{date,time}` (`PatientHeaderResource.php:56-58`, date as `Y-m-d`) | The fields are enough, but **the query differs**. Production takes any status except Cancelled, dated today or later, with no time check (`profile.blade.php:284-289`). HEAD `AppointmentRepository::nextForPatient` → `scopeUpcoming` takes only `Scheduled`, and for today only times not yet past (`AppointmentSchedule.php:117-129`). So a patient whose only appointment is later today but already Completed shows "Book now" on React and "Nov 17 · …" on production. See Open questions. |
| Subjective Info "Intake forms" | Folder tile linking to `PatientSubjectiveInfo` (`profile.blade.php:398-406`). Static label "Intake forms". | **Missing.** The Intake tab in `PatientRecordNav` goes to the same page. | none needed. The SPA route `patients/subjective-info` exists (`router.tsx:153`). | n/a (static link) |
| Health Profile "Not filled" | Folder tile linking to `PatientMedicalHistory`. The label is "N record(s)" or "Not filled", from medical + surgical + rehab + documents counts (`profile.blade.php:291-295,407-417`). | **Missing.** The History tab goes to the same page but shows no count. | **Not in the Resource.** | **No.** No count of medical history, surgical history, previous rehabilitation or patient documents is returned, so React cannot show "N records" or "Not filled". The Resource docblock says so on purpose: "Intake and health profile live in the record tabs, not as cards here" (`PatientProfileResource.php:19-20`). |

## 3. Cases table

Production: `cases-list-section.blade.php` inside `div#section-cases.pp-card` (`profile.blade.php:422-426`); data from `ManagesPatientCasesList`. React: `Card` + `DataTable` ([PatientProfilePage.tsx:155-192, 296-345](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L155-L192)); data from the same `profile` payload (`cases[]`).

| Element | Production | React | Data correct and complete? |
|---|---|---|---|
| Card top row | Search input on the left, then "+ New case" and a collapse chevron on the right (`:9-40`). No title. | Three columns: an `h2` "Cases" title, the search box, then "New case" ([:298-317](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L298-L317)). **Extra title; no chevron.** | n/a |
| Collapse chevron | Collapses the table body. State is saved as `casesOpen` (`:28-38`, `profile.blade.php:130`). | **Missing.** | n/a |
| Search | `wire:model.live.debounce.300ms`, case-insensitive "title contains" (`ManagesPatientCasesList.php:86-101`). Resets to page 1. | Client-side "title contains", lowercase, resets to page 1 ([:132-137,305](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L132-L137)). | Same result. React gets every case in one payload, as production does. |
| Column headers | `# · Case title · Body area · Severity · Assessment · Status · Start date`. Rendered **uppercase, 600 weight, .05em tracking, grey #9CA3AF on #f9fafb** by CSS (`patientCase.css:266`). | Same labels, in **sentence case**, `text-foreground`, `font-medium`. The page passes no `headerTone`, and even `headerTone="muted"` is not uppercase (`DataTable.tsx:134`, `ui/table.tsx:70`). | n/a |
| Columns hidden on narrow screens | Full table from `md` up, and a card list below `md` (`:52,195-292`). | Body area, Severity and Start date are hidden below `lg`; Assessment is hidden below `xl` (`hideBelow`, [:171-180](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L171-L180)). So 768–1279px shows fewer columns than production. | n/a |
| Row order | Active, then on hold, then closed; within each, newest id first (`ManagesPatientCasesList.php:73-83`, repo `orderByDesc('id')`). | Same: `InjuryService::listForPatientProfile` uses the same status sort and `orderByDesc('id')` (`InjuryService.php:79-84`, `InjuryRepository.php:67-74`). | Yes. |
| # | Running index with page offset | Same ([:159](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L159)) | Yes. |
| Case title (+ cause underneath) | `:89-98` | Same ([:162-169](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L162-L169)) | Yes (`title`, `cause`). |
| Body area | Value or "—" | Same | Yes. |
| Severity "—" | Mild/Moderate/Severe, else "—" (`:104-114`) | Same ([:176](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L176)). Translated. | Yes (`CaseSeverity::tryFromLoose`, `PatientProfileCaseResource.php:41`). The brief's "React shows something else when empty" is **not confirmed**: React already shows "—". |
| Assessment "Pending" | Done/Pending from `PhysicalExamSystemTemplates::isCompleted` (`:116-122`) | Shows `row.assessment` as-is ([:178](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L178)) | The value is correct (same helper, `PatientProfileCaseResource.php:49`). But the Resource sends the English words "Done"/"Pending", and React does not pass them through `t()`, so Arabic users see English. |
| Status "● Active" | Text with a coloured dot and **no pill**: `pp-case-status--active` green, On Hold amber, Closed grey (`:124-140`) | `Badge tone=success/warning/neutral` with **no dot**: a tinted pill ([:55-59](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L55-L59)) | Yes (`status`). |
| Start date "Nov 10, 2026" | `injury_date->format('M d, Y')` (`:143-145`) | Raw `row.injury_date`, which is `YYYY-MM-DD` ([:180](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L180)) | The value is correct but sent as `Y-m-d` (`PatientProfileCaseResource.php:43`). The edit modal needs it in that format, so React has to format it for display. |
| Row actions: pencil + eye | Two outlined 32px square buttons. Pencil opens edit and is hidden when the case is closed. Eye links to case detail, with a blue border `#b5d4f4` and colour `#1a6b9e` (`:147-167`, `patientCase.css:322-350`). | **Pencil only**, through `RowActions primary` ([:185-190](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L185-L190)). **No eye.** Clicking the row still opens the case. `RowActions` allows at most one inline action by design ("at most one inline, the rest in a ⋯ menu", `RowActions.tsx` docblock), so the kit cannot draw production's two buttons. | `href` and `closed` are returned (`PatientProfileCaseResource.php:50-51`). Production hides the pencil when `status === 'closed'`; React uses `CaseMutationGuard::isClosed`. Same intent. |
| Row click | Whole row navigates to case detail (`:73-83`) | `onRowClick → navigate(row.href)` ([:323](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L323)) | Yes. |
| Footer "Showing 1–2 of 2 cases" | `<x-ui.pagination-numbered label="cases">` is **always** drawn (`:294-302`). It shows the summary even on one page, and page buttons only when there are more pages. | **No footer** while there is only one page. With more pages there is a pager but **no "Showing" summary**, because the page passes neither `total` nor `perPage` ([:341](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L341)). The kit already supports the summary (`DataTable.tsx:38-39`, `Pagination.tsx:87-92`). | Yes. The total is `filtered.length` on the client. |
| Page size | 10 (`ManagesPatientCasesList.php:64`) | 10 ([:138](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L138)) | Yes. |
| Empty states | "No cases yet" / "No cases match your search" | Same titles and descriptions ([:324-340](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx#L324-L340)) | Yes. |

## 4. Shell around the page

Production: `resources/views/filament/physio/laralcn/shell-open.blade.php` (below, `SO`), `public/css/filament/Physio/laralcn-sidebar.css` (`LS`), `public/css/filament/Physio/theme-tokens.css` (`TT`), `app/Providers/Filament/PhysioPanelProvider.php` (`PPP`), all on `origin/main`.
React: [AppShell.tsx](../../../resources/js/spa/shells/shared/AppShell.tsx), [PhysioShell.tsx](../../../resources/js/spa/shells/PhysioShell.tsx), [AccountMenu.tsx](../../../resources/js/spa/shells/shared/AccountMenu.tsx), [ThemeSelector.tsx](../../../resources/js/spa/shells/shared/ThemeSelector.tsx), [PanelPageSearch.tsx](../../../resources/js/spa/shells/shared/PanelPageSearch.tsx).
Backend: `GET api/physio/shell` → `Api\Shared\ShellController` → `ShellResource` (the `SpaShellBuilder` array: `panel_label`, `user{name,email,avatar_url}`, `navigation`, `search[]`, `badges`, `urls`, `brand`). `GET api/me` → `MeResource` (`name`, `initials`, `theme`, …). The theme is also sent in the SPA bootstrap JSON (`SpaController.php:51` → `PortalTheme::for()`).

| Element | Production | React | Feeds React | Data correct and complete? |
|---|---|---|---|---|
| Coloured frame + white card | Shell root `.physio-laralcn-shell[data-theme]` (`SO:98-102`). Colored gradient `to bottom left, #4eae92 → mix 52% → #2080be` (`TT:24-31`). Inset card: margin 0.5rem, radius 0.875rem (`LS:73-83`). The frame is dropped below 768px. | `SidebarProvider` with `data-theme` and `variant="inset"` (`PhysioShell.tsx:43`). Same gradient (`styles/panel-theme.css:30-35,66-76`). Card is `md:m-2 md:rounded-xl md:border md:shadow-sm` (`components/ui/sidebar.tsx:307-318`). | `therapist_profiles.panel_theme` via the bootstrap JSON and `MeResource.theme` | Yes, same column and same gradient. Small drift: radius 0.75rem vs 0.875rem, and React adds a 1px border and `shadow-sm`. |
| "Physio" top-left | **Not a fixed panel label.** It is the top-bar breadcrumb's fallback: the hook runs before the page mounts, finds no page title and uses `'Physio'` (`SO:41-86`, label at `SO:84`). The sidebar toggle and separator before it are hidden at ≥768px (`public/css/filament/shared/dashboard-brand-logo.css:69-72`). | The top bar draws the page's breadcrumbs, "Patients / Hsen Test Najdi", and falls back to `panel_label` only when a page sets none (`AppShell.tsx:124`, `lib/shell/pageMeta.tsx:37-42`). The sidebar toggle and separator are **visible on desktop** (`AppShell.tsx:163-164`). | `ShellResource.panel_label = 'Physio'` (`SpaShellBuilder.php:48`) | Yes, `panel_label` is there. The drift is client-side only (see section 1, Breadcrumb). |
| "Search pages…" | An input-style field with a magnifier and the placeholder "Search pages…", max 24rem (`SO:178-182` → `filament/shared/panel-page-search.blade.php`, `LS:629-642`). It searches the nav pages (`PanelNavigationSearchIndexBuilder`) plus a Physio "Recent patients" section from web route `physio.api.recent-patients`. | A secondary **button** labelled "Search pages" that opens a command palette. It is **hidden below 1024px** (`PanelPageSearch.tsx:14,44-46,60-64`). | `ShellResource.search[]` | Page list: yes. **Recent patients: no.** HEAD has no recent-patients endpoint, and nothing records recent patients (see "Noticed outside this scope"). |
| Sparkle button | `.physio-daily-briefing-trigger` with `heroicon-o-sparkles` (`SO:185-193`) | Ghost icon button with `SparklesIcon` (`PhysioShell.tsx:49-51`) | `POST api/physio/daily-briefing` | Yes. |
| "THEME" + "Colored" select | Shown in the top bar: an uppercase "Theme" label plus a dropdown with swatches (`SO:195` → `app/Livewire/PhysioThemeSelector.php`, view `livewire/physio-theme-selector.blade.php:38-77`). Options are `colored`/`white`/`dark` (`UpdateTherapistPanelThemeAction::ALLOWED_THEMES`), defaulting to colored. Saving writes `therapist_profiles.panel_theme` and audit log `therapist.panel_theme_updated`. | **Not in the top bar.** It is passed as `accountBefore` (`PhysioShell.tsx:52`), so it shows inside the **avatar dropdown** as a radio group (`AccountMenu.tsx:29-30`, `ThemeSelector.tsx:73-103`). Same three options. | Read from the bootstrap JSON / `MeResource.theme`. Write: `PUT api/physio/panel-theme` → `PanelThemeController` → same `TherapistUiPreferenceService::updatePanelTheme` | Yes: same column, options, action and audit log. The drift is placement and swatch colours (production colored swatch is a 135deg #2080be→#4eae92 gradient, `LS:1121-1131`). |
| Initials avatar "HN" | 32px circle with a light-blue ring (`LS:782-784`), dropdown menu with only "Sign out" (`SO:197-224`). Image from `TheraLinkUiAvatarsProvider` (ui-avatars, `color=FFFFFF&background=<primary>`). The screenshot shows **grey #DDDDDD with dark text**, which are ui-avatars' default colours. The shell agent's explanation is that Blade escapes the URL twice, so `color`/`background` never reach ui-avatars. That comes from reading the code and the pixels and **has not been run**. Main has no therapist photo feature. | `Avatar` with `src = shell.user.avatar_url` and fallback `name.slice(0,1)` (`AccountMenu.tsx:24-34`, `components/common/Avatar.tsx:26-60`). No ring. The menu has theme + Sign out. | `ShellResource.user.avatar_url` → HEAD `app/Core/Spa/TheraLinkUiAvatarsProvider.php:26-32` returns the **uploaded therapist photo first** (`TherapistPhotoService`, HEAD only), else ui-avatars white on `#1A6B9E` | **Not equivalent.** A therapist with a photo sees the photo, which production never shows. Without one, React shows white on blue where production shows dark on grey. `MeResource.initials` exists but is unused. |
| Sidebar | **None visible in the screenshot**, yet `origin/main` always renders `x-laralcn.sidebar collapsible="icon"` at ≥768px (`SO:106-143`), and no code hides it on this page. | Sidebar always rendered (`AppShell.tsx:128-139`). | `ShellResource.navigation` | n/a. The screenshot and production code disagree; see Q6. |

## Backend gaps for what the screenshot shows

| # | Gap | Where | Why it matters |
|---|---|---|---|
| B1 | `date_of_birth` is not returned | `PatientHeaderResource.php` / `PatientProfileResource.php` | The Identity box's "Date of birth" row cannot be drawn. |
| B2 | No Health Profile count | `PatientProfileResource.php` | The "Health Profile · N records / Not filled" tile cannot be drawn. Production sums medical + surgical + rehab + documents counts. |
| B3 | Phone sent raw, not formatted | `PatientProfileResource.php:65` | Production shows `+961 81 995 000`. Either use `PhoneDisplayFormatter` and add a `phone_display` field (as `PatientAppointmentsResource.php:85` already does), or format on the client. |
| B4 | Next-visit query differs | `AppointmentRepository::nextForPatient` → `scopeUpcoming` | It returns Scheduled appointments only, and ignores any already past today. Production returns any non-cancelled appointment dated today or later. See Q2. |
| B5 | Assessment sent as English words | `PatientProfileCaseResource.php:49` | "Done"/"Pending" are not translatable on the React side. |

## Translation note (visible strings only)

- `physio.patients_patient_profile_page.gender_age` is `'Gender / age'` in **both** `lang/en/physio.php:1155` and `lang/ar/physio.php:1156`; the Arabic value is untranslated.
- The Assessment values come from the backend in English (B5).

## Open questions

1. **Tabs breakpoint.** Production shows Overview / History / Intake / Visits only below 1024px. Should React do the same (hide on desktop), or keep them on desktop as an approved change?
2. **Next visit rule.** Production counts any non-cancelled appointment from today on, including one completed earlier today. React counts only Scheduled appointments still ahead. Should React match production's rule exactly, or keep the stricter rule?
3. **Online booking card.** It comes from the booking branch and production does not have it. Keep it on this page, hide it, or move it?
4. **File number copy button.** React's header has one; production has none. Drop it to match production?
5. **Screenshots.** Images 1 and 3 were not attached; only `docs/najdi/audits/image.png` (production, image 2) is in the repo. If image 3 shows anything beyond the table footer, send it and I will add it.
6. **Sidebar.** `origin/main` code renders a sidebar (16rem, or a 3rem icon rail) at ≥768px on this page, but the screenshot shows none. Was production built from a different commit, or was the screenshot taken mid-navigation? Should React match the screenshot (no sidebar) or the code (sidebar)?
7. **Top-bar "Physio".** On production this is a fallback that probably shows on every full page load, not something chosen for this page. Should React show `panel_label` in the top bar and move "Patients / name" into the page body, as production does?
8. **Avatar.** Copy production's grey/dark-text look, which is probably caused by the double-escape bug, or the intended white on blue? Should the uploaded therapist photo (HEAD only) appear at all? Production's initials use the first letter of every name word; `User::initials()` uses first + last name.
9. **Theme selector.** Move it from the avatar menu into the top bar as "THEME" + select, with production's swatches?
10. **Search.** Match production's input-style field, keep it visible below 1024px, and add "Recent patients"? The last one needs a new endpoint.

## Noticed outside this scope (not investigated)

- Production `PatientProfile::mount()` calls `RecordRecentPatientAction` (feeds the recent-patients list in the search bar). `PhysioPatientProfileController@show` does not, and HEAD has no recent-patients route. Listed only so it is not lost.
