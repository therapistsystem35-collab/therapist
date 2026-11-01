# Patient · Therapist detail (cases with one therapist)

| | |
|---|---|
| Tracker id | P4 |
| URL | `/patient-dashboard/therapist/{encryptedPatientId}` |
| Page class | `app/Filament/Patient/Pages/TherapistDetail.php` |
| Main view | `resources/views/filament/patient/pages/therapist-detail.blade.php` |
| Spec status | ✅ reviewed |
| Inspected on | 2026-11-01, `play` @ 7ece837c |

`encryptedPatientId` = `EncryptedId::encode(patients.id)` — the relationship row (see domain note in `03-home-reports.md`).

---

## 1. Route and access

- **URL:** slug `therapist/{encryptedPatientId}`; hidden from nav. While on this page the Home nav item stays active (shell logic).
- **Reached from:** Home cards "View treatment" / "View past record".
- **Checks in `mount()` (in order):** patient role (403) → `EncryptedId::decode` → `PatientPortalService::findPatientById` (404 if missing) → `PatientPortalRepository::userOwnsPatient(me, id)` (owner or active guardian, else 403) → `reports_access_status === approved` (else 403). The id is stored `#[Locked]`.
- **Title:** therapist "First Last" (fallback "Therapist") → `<title>{name} - TheraLink · Patient Portal</title>`.
- **Breadcrumbs:** Home (`/patient-dashboard`) → {title}. Used by the shell breadcrumb and the in-page `x-ui.breadcrumb`.

## 2. Source files

| Kind | File | Role |
|---|---|---|
| Page class | `app/Filament/Patient/Pages/TherapistDetail.php` | access + one computed |
| Trait | `app/Filament/Concerns/ConvertsFilamentBreadcrumbsToPageItems.php` | `getPageBreadcrumbItems()` → `[{label, url}]` |
| View | `resources/views/filament/patient/pages/therapist-detail.blade.php` | read-only page |
| Components | `x-filament::page`, `x-ui.breadcrumb` (truncate), `x-ui.admin-page-header` (slot `meta`), `x-ui.empty-state` | |
| CSS | `css/filament/Patient/Pages/therapist-detail.css`, `css/filament/Patient/Pages/dark-overrides.css` | |

## 3. Layout structure

```
div.td-page
├ a.pt-back-link "← Back to your treatment"            → /patient-dashboard  (mobile back link)
├ x-ui.breadcrumb.pt-desktop-breadcrumb (truncate)      Home › {Therapist name}
├ x-ui.admin-page-header title={Therapist name (title case, fallback "Your therapist")} subtitle={therapist type, fallback "Therapist"}
│   slot meta: span.admin-page-header__badge(--success "Active" | --muted "Inactive")
│              span.admin-page-header__badge--muted "Access approved"
│              [file_no] span.admin-page-header__badge--muted.td-file-no[data-file-no] "File number <span dir=ltr>{file_no}</span>"
├ details.pt-contact-details.td-contact-details > summary "Contact therapist"
│   div.pt-contact-links > a.contact-link "Call {formatted phone}" (tel:) · a.contact-link "Email {email}" (mailto:)
└ section.td-cases-section
    p.td-section-label "Treatment cases"
    for group in [active "Active treatment", closed "Past treatment"] (skipped when empty):
      h2.pt-group-heading "{label} <span>{count}</span>"
      div.td-cases-list > article.td-case-card × n
        div.td-case-card-main
          div.td-case-title-row > h3.td-case-title (title, fallback "Untitled case") + span.td-status-badge(--active "Active" | --closed "Closed")
          p.td-case-meta  "Since {injury_date M d, Y}" | "Closed {end_date M d, Y}"  · span.td-case-meta-sep "·" ·  "No sessions" | "{n} session(s)"
          [latest] p.td-case-meta "Latest session: {M j, Y}"
        a.tm-btn.tm-btn--ghost.td-case-btn "View sessions & progress"  → /patient-dashboard/case/{EncryptedId(injury.id)}
    or x-ui.empty-state icon=folder "No cases yet" / "Cases opened by your therapist will appear here."
```
Header "Active" badge = relationship has ≥1 injury with status `active`. "Closed" group = any status other than `active`.
Phone formatted with `PhoneDisplayFormatter`.

## 4. Interactive elements

| # | Trigger | Type | What opens or changes | Alpine / Livewire |
|---|---|---|---|---|
| I1 | "← Back to your treatment" | link | → Home | — |
| I2 | breadcrumb "Home" | link | → Home | — |
| I3 | "Contact therapist" | accordion (native `<details>`) | call / email links | — |
| I4 | "Call …" / "Email …" | link | `tel:` / `mailto:` | — |
| I5 | "View sessions & progress" | link | → Case detail (P5) | — |

No Livewire actions, no modals.

## 5. Data loaded

| Block | Source | When |
|---|---|---|
| relationship + therapist + profile | `PatientPortalService::findPatientForTherapistDetail(id)` → `PatientPortalRepository::findPatientForPortalDetail()` | mount |
| cases | `injuries()` with `withCount('workoutSessions')`, `withMax('workoutSessions', 'session_date')`, ordered `created_at desc` | mount |

## 6. Actions and backend functions

None (read-only page).

## 7. Logic flows

Home → "View treatment" → this page → pick a case → Case detail.

## 8. States

| State | When | What is shown |
|---|---|---|
| No cases | relationship has 0 injuries | empty-state "No cases yet" |
| Only active / only past | | the other group heading is skipped |
| No access | not owner/guardian or access not approved | 403 page |
| Bad id | decode fails / not found | 404 |

## 9. Realtime and polling

None.

## 10. Rules and edge cases

- Access must be **approved**; pending/declined relationships can't open this page even by URL.
- File number shown because returning patients need it to book online.

## 11. React mapping

| Method | Path | Request | Response | Calls |
|---|---|---|---|---|
| GET | `/api/patient/relationships/{encryptedPatientId}` | — | `{ therapist: {name, type, phone, phoneDisplay, email}, fileNo, isActive, cases: [{encryptedId, title, status, injuryDate, endDate, sessionCount, latestSessionDate}] }` | §1 checks + §5 |

Components: `PageFrame`, `InPageBreadcrumb`, `AdminPageHeader` (with meta badges), `EmptyState`. New: `CaseCard`.
CSS imports: `Patient/Pages/therapist-detail.css`, `Patient/Pages/dark-overrides.css`.

## 12. Open questions

None.
