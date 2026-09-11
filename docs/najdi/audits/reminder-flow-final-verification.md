# Reminder flow — final integration verification

**Date:** 2026-09-11  
**Environment:** Local Docker (`docker compose -f docker-compose.yml -f docker-compose.local.yml exec app …`). Host PHP 8.3.6 cannot run the app (Composer requires `>= 8.4.1`).  
**Constraints:** Read-only recon on production paths; no VPS; no real Twilio send (`RecordingAppointmentReminderChannel` / Pest fakes only).  
**Severity scale:** **data-loss**, **user-facing wrong notification**, **silent no-send**, **cosmetic** (same as prior Najdi reminder audits).

---

## 1. Full regression suite (single pass, two identical runs)

**Command (both runs):**

```bash
docker compose -f docker-compose.yml -f docker-compose.local.yml exec -T app php artisan test \
  tests/Feature/Domains/Appointments/AppointmentReminderTest.php \
  tests/Feature/Domains/Appointments/AppointmentReminderNajdiSpecTest.php \
  tests/Feature/Console/SendFixedTimeAppointmentRemindersCommandTest.php \
  tests/Unit/Domains/Appointments/Support \
  tests/Unit/Domains/Appointments/Services/AppointmentReminderTemplateResolverTest.php
```

| Run | Result | Count |
|-----|--------|-------|
| 1 | PASS | **123 tests**, **516 assertions**, 12.44s |
| 2 | PASS | **123 tests**, **516 assertions**, 16.00s |

**Files included:**

| File | Tests (approx.) | Role |
|------|-----------------|------|
| `AppointmentReminderTest.php` | 55 | Timing + variables + audit + retries + mode switch |
| `AppointmentReminderNajdiSpecTest.php` | 35 | Phase 2 Najdi matrix (create/reschedule/suppress/restore/batch) |
| `SendFixedTimeAppointmentRemindersCommandTest.php` | 6 | Daily batch command |
| `Support/AppointmentReminderSendInstantResolverTest.php` | 5 | Shared ladder |
| `Support/AppointmentReminderWindowTest.php` | 2 | Window suppression |
| `Support/AppointmentFieldGuardTypedNameTest.php` | 3 | Adjacent support (in Support suite) |
| `Support/AppointmentScheduleStatusResolverTest.php` | 6 | Adjacent support |
| `AppointmentReminderTemplateResolverTest.php` | 11 | SID resolution |

**Evidence:** Identical pass counts on consecutive runs; no flake observed. This is the first combined run after the template variable reindex landed on the same `AppointmentReminderService` as the Phase 2 timing fixes — no cross-round regression detected in automation.

**Ladder duplication check:** `AppointmentReminderSendInstantResolver::resolve()` is referenced only from `AppointmentReminderService.php` (relative arm, fixed catch-up, batch queue) plus its unit test. No third copy of the ladder in `app/`.

---

## 2. Interaction: timing resolver → variable builder at send time

### Code path (authoritative)

1. **Fixed-time same-day after batch (catch-up):** `AppointmentReminderService::armFixedTime()` → when `$now >= todaysCutoff` → `AppointmentReminderSendInstantResolver::resolve($startAt, FixedTime, $now)` → `dispatchDelayedReminder()` (`AppointmentReminderService.php` ~466–511).
2. **Send:** `send()` loads **`findForExecution($appointmentId)`** (eager-loads therapist, profile, patient, location) **before** `buildReminderVariables()` (`AppointmentReminderService.php` 268–311, `AppointmentReminderRepository.php` 17–25).
3. **Variables:** `buildReminderVariables()` reads **current** `$appointment->date`, `$appointment->time`, location, therapist — not anything stored on the job (`AppointmentReminderService.php` 615–639).

### Scenario A — same-day fixed catch-up (~now+10m)

| Step | Evidence |
|------|----------|
| Resolver arms ~now+10m | Najdi **C-03:** `Najdi spec — fixed-time mode create` → `arms at now plus 10 minutes when created same day after the batch time` (`AppointmentReminderNajdiSpecTest.php` ~93–104). |
| Six-key clinic payload at send | `never sends a truncated variable payload for clinic appointment reminders` — keys `1`–`6`, `'2' => 'Aug 1, 2026'`, `'3' => '2:30 PM'` (`AppointmentReminderTest.php` ~819–840). |
| Date format `M j, Y` | `formats appointment date as M j Y without zero-padded day in clinic reminder variable two` (~510–525). |

**Gap (test coverage, not production logic):** No single Pest example runs **create catch-up → dispatch `send()` → assert full WhatsApp payload** in one test. Timing tests stop at `Queue::assertPushed`; send tests arm with a pre-set `reminder_job_id`. Architecture still guarantees fresh row data at send because variables are built only inside `send()` after `findForExecution()`.

### Scenario B — reschedule then send (stale payload risk)

| Step | Evidence |
|------|----------|
| Reschedule catch-up timing | `re-arms with the immediate fixed-time fallback when a reschedule…` + Najdi `fixed-time mode catch-up at now plus 10 minutes when rescheduled from a far future day to today after batch` — assert `reminder.armed_immediate_fixed_time_fallback`, `appointment_start`, job delay (`AppointmentReminderTest.php` ~1221–1247; `AppointmentReminderNajdiSpecTest.php` ~331–360). |
| Variables reflect DB at send | **Code-only for post-reschedule send:** if start changes after the job is queued, the next `send()` still reloads the row; `'3'` comes from `(string) $appointment->time`, `'2'` from `$appointment->date->format('M j, Y')`. |
| Reschedule + channel assert | **Not automated:** no test calls `update()` then `send()` and asserts `$this->channel->messages[0]->variables` for the **new** time/date. |

**Assessment:** **PASS** on correctness (reload-at-send). **PARTIAL** on automated proof for reschedule→send variable freshness — **cosmetic** test-gap; recommended follow-up before treating staging as fully signed off on combined timing+content.

---

## 3. Calendar drag vs edit form (`persistCalendarReschedule`)

**Trace:**

```
Appointments::persistCalendarReschedule()
  → builds UpdateAppointmentData (preserves type, injury, notes, location_type, therapist_location_id)
  → RescheduleAppointmentAction::execute()
  → AppointmentService::update()
```

(`app/Filament/Physio/Pages/Appointments.php` 887–926; `RescheduleAppointmentAction.php` 30–32)

**Outcome equivalence:** Calendar drag and slideover edit share the **same** service mutation and reminder hooks (`resetAndReconcileAfterStartChange` → `arm()` / suppression). No parallel reminder branch in the Filament page.

**Automated coverage:**

| Path | Catch-up / suppress behavior tested? |
|------|--------------------------------------|
| `AppointmentService::update()` | **Yes** — Najdi + `AppointmentReminderTest` (including Friday→today catch-up, window suppression). |
| `persistCalendarReschedule()` | **No end-to-end** — no Pest hits `persistCalendarReschedule` by name. Filament tests **mock** `RescheduleAppointmentAction` (`AppointmentsPageTest.php` ~2052+) rather than asserting reminder side effects on drag. |

**Assessment:** **PASS** for runtime correctness (single delegation chain). **Maintenance risk flagged:** drag is untested for reminder timing; any future divergence in DTO assembly in `persistCalendarReschedule()` (e.g. dropping `therapist_location_id`) would **not** be caught by current reminder tests. Severity if that happened: **user-facing wrong notification** (wrong location/phone slots 5–6) or **silent no-send** — not observed today.

**Recommendation (non-blocking for staging):** One Filament or action-level test that calls `RescheduleAppointmentAction` with drag-equivalent DTO for the Friday→today catch-up case (same assertions as Najdi update test).

---

## 4. Audit trail (representative scenarios)

Audit assembly: `reminder.sent` stores `content_variable_2` from `$variables['2']` and full map via `auditReminderContentVariables()` — keys `'5'` and `'6'` (clinic phone/location) and private `'5'` (phone) redacted (`AppointmentReminderService.php` 329–345, 579–594).

| Scenario | Action(s) | Key fields verified in tests |
|----------|-----------|------------------------------|
| Relative create | `reminder.armed` | `AppointmentReminderTest` — delayed job + armed audit (~58–76) |
| Fixed catch-up | `reminder.armed_immediate_fixed_time_fallback` | `trigger`, `remind_at`, `appointment_start` (~1243–1247; Najdi ~357–360) |
| Post-send suppress (same window) | `reminder.resend_suppressed_same_window` | (~199–201; patient+time same window ~558–585 Najdi) |
| Post-send resend (cross window) | Re-arm + queue | Najdi `relative mode resends when crossing into the next calendar day window` (~474–499) |
| Restore after cancel | `reconcileAfterRestore` → arm / no resend | Najdi restore block (~590–640) |
| Send audit content | `reminder.sent` | **`content_variable_2` = date** `'Aug 1, 2026'`; `'3'` = time in `content_variables`; phone at **`6`** clinic / **`5`** private masked (`AppointmentReminderTest.php` ~448–481, ~866–870) |

**Assessment:** **PASS** — audit indices match the new Twilio order; no test expects `content_variable_2` to be a time string.

---

## 5. Sanitizer and fallback coverage

**Implementation:** `sanitizeReminderVariables()` defines fallbacks for keys `'1'`–`'6'` (`AppointmentReminderService.php` 661–677). Empty strings after trim/newline collapse map to fallbacks; unknown keys fall back to `'n/a'`.

| Condition | Test / behavior |
|-----------|-----------------|
| Clinic, no location, no therapist phone | `never sends a truncated variable payload…` — 6 keys, `'5' => 'Clinic location'`, `'6' => 'Contact your clinic'` (~819–840) |
| Private, no therapist phone | `'5' => 'Contact your clinic'` (~843–864) |
| Missing appointment date | Reflection test → `'2' => 'soon'` (~544–558) |
| All three “bad” at once (null date + no location + no phone) | **Not one combined test**; inferred from separate tests — would yield `'2'=>'soon'`, `'5'=>'Clinic location'`, `'6'=>'Contact your clinic'` without crash |

**Assessment:** **PASS** for production safety (no truncated payloads, no missing keys). Combined worst-case is **cosmetic** test gap only.

---

## 6. Physio Settings preview (explicitly out of sync)

**File:** `resources/views/components/appointment-reminder-preview.blade.php`

- Still hardcodes **“tomorrow at x”** prose (lines 28, 35, 43, 47) — not the real `{{2}}` date + `{{3}}` time contract.
- Therapist name still shown inline in copy (not aligned with variable index `4` in the live template).

**Side-effect check:** `git diff` on this file is **empty** in the current working tree (not modified by timing/variable work). Last commit touching preview predates this verification pass (`02208c3f` — display name / maps scope).

**Assessment:** **PASS** (correctly left untouched per scope). **cosmetic** / product debt — preview is **more** misleading now that send path sends explicit dates.

---

## 7. Env and documentation consistency

### Env examples vs code

| Source | Clinic/private variable comments | Match code? |
|--------|----------------------------------|-------------|
| `.env.example` | 6- and 5-var contract with `M j, Y` on `{{2}}` (lines 135–138) | **Yes** |
| `env/.env.example` | Same as root (lines 135–138) | **Yes** |
| `.env.production.example` | SIDs present, **no** variable-order comments (lines 121–122) | **Partial** — not wrong, incomplete |
| `AppointmentReminderService::buildReminderVariables()` | 6 clinic / 5 private | **Yes** |

### Project docs (cross-check)

| Document | Status |
|----------|--------|
| `docs/najdi/audits/reminder-template-variable-audit.md` | Pre-implementation recon; describes **old** 3/4/5 layout in places — superseded by code + tests |
| `docs/najdi/audits/reminder-flow-full-audit.md` | **Stale:** still claims clinic **5** vars, private **4**, “Variable `2` is time-only” (~118) |
| `docs/[12] najdi/audits/appointment-reminder-design.md` | **Historical Phase 1** — 3 variables, `<24h` skip; not updated for Phase 2 + reindex |
| `docs/najdi/audits/reminder-display-name-recon.md` | References therapist in slot **`{{3}}`** — outdated (now **`{{4}}`**) |
| `docs/najdi/audits/reminder-phase2-manual-qa-checklist.md` | Process doc; still valid as manual matrix |

**Assessment:** **PASS** for deploy-critical config (`.env.example` / `env/.env.example` aligned with code). **cosmetic** doc drift in older audits — does not block staging if operators rely on `.env.example` comments and Twilio Console templates, not legacy markdown.

---

## 8. Manual scenario walk (subset) — fake channel integration

Full UI manual pass was **not** run (no browser session in this verification). Equivalent **AUTO** coverage via Pest + `RecordingAppointmentReminderChannel` for the intersection of timing and variables:

| Manual checklist ID | Mode | Scenario | Automation |
|---------------------|------|----------|------------|
| **C-01** | Relative | Far advance → start−24h | Najdi create + `AppointmentReminderTest` 3-day create |
| **C-03** | Fixed | Same day after batch → now+10m | Najdi ~93–104 |
| **C-05** | Relative | 10m–24h → now+10m | Najdi ~50–58 |
| **C-06** | Both | &lt;10m → immediate | Najdi relative + fixed |
| **R-*** (before send)** | Both | Reschedule recomputes / catch-up | Najdi reschedule block + `AppointmentReminderTest` fixed catch-up reschedule |
| **R-*** (after send, same window)** | Both | Suppress | `reminder.resend_suppressed_same_window` tests |
| **R-*** (after send, cross window)** | Relative | Resend | Najdi ~474–499 |
| **X-01 / restore** | Both | Cancel / restore | Najdi regression guards + restore describe |
| **Send payload** | Clinic | 6 vars, date in `2`, time in `3` | `sends approved variables…`, `never sends a truncated…` |
| **Send payload** | Private | 5 vars | `sends the private template SID…` |

**Simultaneous timing + content at fire time:** Covered **separately** (timing via Queue/delay assertions; content via direct `send()` tests). **Not** one chained scenario (see §2 gap).

**Twilio:** All sends in tests go through `RecordingAppointmentReminderChannel` — no live API.

---

## Summary table

| # | Item | Verdict |
|---|------|---------|
| 1 | Combined regression suite | **PASS** (123×2) |
| 2 | Resolver → variables interaction | **PASS** (code + split tests); **PARTIAL** automated reschedule→send payload |
| 3 | Calendar drag vs update | **PASS** equivalence; **maintenance risk** (no drag reminder test) |
| 4 | Audit trail | **PASS** |
| 5 | Sanitizer / fallbacks | **PASS** |
| 6 | Settings preview untouched | **PASS** (still stale vs production) |
| 7 | Env + docs | **PASS** env examples; **cosmetic** stale markdown |
| 8 | Manual matrix subset | **AUTO** via Pest; full UI **NOT RUN** |

---

## Staging recommendation

### **GO** — with pre-deploy checklist

Deploy to staging is **reasonable** once:

1. **Twilio Content templates** in staging match the **6 / 5** variable contract (date in `{{2}}`, time in `{{3}}`, etc.) — application code and `.env.example` assume this; mismatch is **user-facing wrong notification** or provider reject, not fixable by app deploy alone.
2. **`TWILIO_WHATSAPP_APPOINTMENT_REMINDER_*_TEMPLATE_SID`** set for both clinic and private in staging secrets.
3. Smoke **one** fixed-time catch-up and **one** relative arm on staging (optional calendar drag) with WhatsApp disabled or test sender — compensates for §2/§3 test gaps.

### Not required for **GO** (follow-up)

| Item | Severity if ignored |
|------|---------------------|
| Add Pest: update/reschedule → `send()` → assert channel variables | **cosmetic** (test debt) |
| Add drag-equivalent test via `RescheduleAppointmentAction` | **cosmetic** now; prevents future **user-facing wrong notification** |
| Refresh stale audit markdown (`reminder-flow-full-audit.md`, design doc, display-name recon) | **cosmetic** |
| Align Settings preview with new template | **cosmetic** (known product debt) |
| Add variable comments to `.env.production.example` | **cosmetic** |

### **NO-GO** would apply if

- Combined suite failed or flaked (it did not).
- Audit still wrote time into `content_variable_2` (tests prove otherwise).
- A second ladder or drag-only reminder path existed (recon found neither).

---

**Stop point:** No staging deploy actions taken in this pass. Review this document before promoting builds or running staging manual QA from `reminder-phase2-manual-qa-checklist.md`.
