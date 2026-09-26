# Phone display/spacing implementation — verification (read-only)

**Date:** 2026-09-12  
**Scope:** Working-tree changes vs approved Phase 2 in `docs/najdi/audits/phone-display-spacing-recon.md` (§5–§9).  
**Mode:** Diff review only. No code fixes, no Pest full suite, no commit recommendation until hard-stop items are resolved.

**Baseline for this review:** recon stop gate (§9) locks:
- International: `+CC` then 3-3-3 on NSN remainder.
- Lebanese 7-digit NSN: **xx xxx xx** (2+3+2).
- Bare local (no `+`): national grouping only — **no invented `+961`**.
- Hidden E.164 / Twilio `to` / `tel:` hrefs stay compact.

---

## 1. Diff inventory (30 modified tracked files + 3 untracked audit docs)

| File | Classification | Notes |
|------|----------------|-------|
| `PhoneDisplayFormatter.php` | **In scope, correctness fail** | Extended display logic, but invents `+961` on bare 7/8-digit locals (contradicts §9). |
| `AppointmentReminderService.php` | **In scope** | Formats clinic/private template phone variables only; `to: $recipient->phone` unchanged. |
| `Settings.php` (`reminderPhoneLineForUi`) | **In scope** | Preview / “Phone in reminder” uses formatter. |
| `PatientSearchService.php` | **In scope (display feed)** | Adds `phone_display`; raw `phone` preserved. |
| `Appointments.php` | **In scope (display feed)** | Adds `phone_display` for toolbar/picker. |
| `flag-searchable-select.js` | **In scope** | Live grouping + blur pad preserved; compact E.164 for hidden sync. |
| `phone-country-input*.blade.php` | **In scope** | maxlength for spaced local display. |
| Admin/physio add-patient modals, patient-detail, admins, broadcast, activation section, settings location card | **In scope** | Wire `@phoneDisplay` / formatter. |
| Admin settings + create-admin modal | **In scope (§4 I10/I11)** | Plain `tel` → `<x-phone-country-input>`. |
| Admin edit Alpine + location form Alpine | **In scope (§4 I11/I12)** | Shared `theralinkFormatTelInputDisplay` / compact store. |
| Patient profile `blur` | **In scope** | Sync timing only. |
| Contact presenter + CSV exports + AdminPatientsExport | **In scope (A14/A18/E4)** | Display/export formatting. |
| Reminder/feature tests + FlagCdn + PatientProfile blur test | **In scope** | Expect spaced WhatsApp vars; encode invent-`+961` for bare locals (locks wrong behavior). |
| Untracked recon/production/rebuild audit md | **Docs only** | Not application code. |

**Hard-stop scan:** No diffs in `PhoneE164Normalizer`, `PhoneNumberRules`, `UserCredentialGuard`, WhatsApp channel/`to` routing, dedup, or unique-index migrations.

**Unclear then resolved:** Admin add-patient modal ~199 `row.phone` is therapist combobox **search haystack**, not patient phone display. Leaving it raw is correct; not a leftover passthrough gap.

---

## 2. Coverage table (recon inventory vs diff)

### §2 Display surfaces

| ID | Surface | Diff status |
|----|---------|-------------|
| A1–A2 | Admin patient list | **Not touched** (already `@phoneDisplay`; inherits formatter behavior, including invent bug) |
| A3 | Admin patient detail view | **Fixed in diff** |
| A4 | Admin patient detail edit | **Not touched** (shared widget inherits live mask JS) |
| A5–A6 | Admin add-patient search + summary | **Fixed in diff** |
| A7 | Admin Alpine `row.phone` | **Not applicable** (therapist search haystack, not display) |
| A8–A9 | Therapist list/detail | **Not touched** (already formatter) |
| A10 | Admins list | **Fixed in diff** |
| A11–A13 | Admin profile / create / edit tel | **Fixed in diff** (country input or shared JS mask) |
| A14 | Contact detail modal | **Fixed via presenter** (modal still echoes presenter `phone`) |
| A15 | Contact table | **N/A** (no phone column) |
| A16 | Broadcast suggestions | **Fixed in diff** |
| A17 | Whish payer | **Not touched** (exempt) |
| A18 | Admin patients CSV | **Fixed in diff** |
| P1 | Physio patient list | **Not touched** (already `@phoneDisplay`; inherits invent bug) |
| P2 | Physio add-patient | **Fixed in diff** |
| P3–P5, P8 | Summary / readonly / guardian | **Not touched** (already `@phoneDisplay`) |
| P6–P7, P10 | Profile/settings inputs | **Not touched** (shared JS mask) |
| P9 | Activation guardian phone | **Fixed in diff** |
| P11 | “Phone in reminder” | **Fixed** via `reminderPhoneLineForUi()` |
| P12 | Location card Phone | **Fixed in diff** |
| P13 | Reminder preview bubble | **Fixed** (same UI helper / entangle) |
| P14–P15 | Appointment detail / day print | **Not touched** (already formatter) |
| P16–P17 | Appointments toolbar / form picker | **Fixed** (`phone_display`) |
| R1–R4 | Patient portal | R1 blur only; R2–R4 already formatter |
| S1–S2 | Public contact / waiting list | **Not touched** (shared static JS mask) |
| E1–E3 | PDF / mail | **Not touched** (already `@phoneDisplay`) |
| E4 | Contact CSV | **Fixed in diff** (formats presenter string again — redundant) |

### §3 WhatsApp message content

| Item | Diff status |
|------|-------------|
| Reminder vars `5`/`6` via `formatClinicContactPhoneVariable` | **Fixed** (formatter applied) |
| Twilio `to` / recipient address | **Untouched** (`to: $recipient->phone` still compact) |
| Preview matches send | **Aligned** (same formatter path as card/preview) |
| Activation / OTP / lockout / login-ready / therapist activation / expiry | **N/A** (no phone in readable template vars) |

### §4 Live inputs

| ID | Surface | Diff status |
|----|---------|-------------|
| I1–I9 | Shared country / static inputs | **Fixed** in `flag-searchable-select.js` (live group + blur pad) |
| I10 | Admin system settings | **Converted** to `<x-phone-country-input>` |
| I11 | Admin create | **Converted** to country input; edit stays plain `tel` + shared format helpers |
| I12 | Physio location modal | **Plain tel + shared format helpers** (not full country picker) |

---

## 3. Correctness findings (Phase 2 checklist)

### 3.1 `PhoneDisplayFormatter` — HARD STOP

File: `app/Domains/Patients/Support/PhoneDisplayFormatter.php`

| Check | Result | Evidence |
|-------|--------|----------|
| Lebanon compact E.164 `+961 XX XXX XXX` | **Pass** (no regression for 8-digit NSN) | Lines 30–31, 70–82; tests still expect `+961 81 999 222` |
| Lebanon 8-digit **bare** local `xx xxx xxx` without inventing `+` | **Fail** | Lines 45–46 return `'+961 '.$this->formatNationalEightDigitLocal(...)` |
| Lebanon 7-digit NSN `xx xxx xx` | **Partial** | Bare non-`3` 7-digit: national 2+3+2 then **prefixed with invented `+961`** (lines 49–54). Stored `+961` + 7-digit starting with `3`: padded to `0`+NSN and shown as `+961 03 xxx xxx` (lines 62–63), not literal `+961` + `xx xxx xx` on the 7 NSN digits. Matches older landline tests (`+961 03 929 282`) but conflicts with a strict reading of §9 “7-digit NSN → xx xxx xx”. |
| International `+CC` + 3-3-3 | **Pass** | `formatInternationalCompact` / `groupDigitsInThrees` (lines 95–161); test `+14155552671` → `+1 415 555 2671` |
| Bare local, no invented `+` | **Fail — contradicts approved §9** | Docblock lines 14–17 and bare branches invent `+961`. Follow-up UI request (“each nb should show +961”) appears to have overridden the locked recon decision without updating the recon stop gate. |
| Malformed / free text | **Pass** | Falls through to trimmed passthrough (line 57) |

**Tests encode the fail:** `PatientProfileSectionSaveTest` now expects invent behavior (`81995013` → `+961 81 995 013`). That locks the wrong approved rule into CI.

### 3.2 WhatsApp message content

| Check | Result | Evidence |
|-------|--------|----------|
| Vars `5`/`6` formatted | **Pass (intent)** | `AppointmentReminderService.php` ~892–900 uses formatter |
| Delivery `to` compact | **Pass** | ~328 `to: $recipient->phone` unchanged |
| Preview matches send | **Pass** | `Settings::reminderPhoneLineForUi` ~1210–1218 uses same formatter; preview Alpine reads that line |
| Side effect of invent bug | **Risk** | If reminder contact phone is stored as bare 8-digit local, message text would show invented `+961 …` while storage remains bare — display-only, but violates “no invented plus” lock |

### 3.3 Live input mask

| Check | Result | Evidence |
|-------|--------|----------|
| Live grouping while typing | **Pass** | `onLocalInput` / static `input` call `formatLocalGrouped` |
| Hidden E.164 compact | **Pass** | `e164` getter still strips non-digits / LB trunk for `+dial+nsn`; `sync` writes compact to hidden |
| Blur LB leading-zero pad | **Pass** | Still calls `padLebanonLocalDisplay` then regroups |
| Plain tel upgrades I10–I12 | **Mostly pass** | I10/create → country input; edit admin + location → `formatTelInputDisplay` / `normalizeTelCompact` (JS **does not** invent `+961` on bare 7/8 — consistent with §9, **inconsistent with PHP formatter**) |
| Static maxlength for spaces | **Pass** | LB maxlength 10 (`81 995 013`) |

**Note:** Patient portal profile gained `blur` only; live grouping still comes from shared JS.

### 3.4 `tel:` hrefs

| Check | Result |
|-------|--------|
| Compact dial links | **Pass where inspected** — appointment detail still binds `tel:` to raw `detail.phone`; summary uses stripped `phoneTel`. Diff did not switch hrefs to spaced strings. |

### 3.5 Non-display files

| File | Why changed | Out-of-scope risk |
|------|-------------|-------------------|
| `PatientSearchService` | Add `phone_display` for UI | Low — raw `phone` kept |
| `Appointments.php` | Same | Low |
| `AppointmentReminderService` | Format **content** vars only | Low for routing; content invent issue if bare local |
| Presenters/exports | Display/CSV spacing | Low — no DB writes. Contact CSV formats an already-presented phone (double format; usually idempotent) |

No normalization/validation/storage write changes found in the diff.

---

## 4. Gap list (prioritized)

### P0 — Must fix or re-approve before commit

1. **Invented `+961` on bare locals in `PhoneDisplayFormatter`**  
   Contradicts recon §9 and the verification task’s “no invented + prefix” rule. Also contradicts live JS (`formatTelInputDisplay`), which still national-groups bare 7/8 without inventing a country code.  
   **Decision needed:** revert invent behavior to national-only (`xx xxx xxx` / `xx xxx xx`), **or** formally revise §9 if product now wants every list row to show `+961` for bare Lebanese storage (and update recon + tests accordingly).  
   Until decided, **not safe to treat this tree as matching approved Phase 2.**

2. **Tests locking invent behavior**  
   Bare-local cases in `PatientProfileSectionSaveTest` assert `+961 …` for bare digits. Must be rewritten to match whichever decision wins in (1).

### P1 — Patient-facing WhatsApp

3. Reminder content path is wired correctly; remaining risk is only via P0 if bare local location/therapist phones exist in data. Compact E.164 reminder phones format correctly to spaced `+961 …`.

### P2 — Live masks

4. Shared country/static inputs: live grouping present.  
5. Admin edit + location plain tel: shared format helpers present.  
6. No remaining §4 plain-tel gap for I10–I12.

### P3 — Remaining passthrough / polish

7. Surfaces already on `@phoneDisplay` were not re-touched; they inherit P0.  
8. Contact CSV double-formats presenter output (harmless redundancy).  
9. Whish left raw (exempt).  
10. Strict 7-digit NSN grouping vs landline `03` padding for `+9613…` — confirm product preference; current code favors `+961 03 xxx xxx` for `3xxxxxxx` NSN.

---

## 5. Safe to Pest / commit?

| Question | Answer |
|----------|--------|
| Safe to run full Pest suite for information? | **Yes** — read-only verification does not block running tests. Expect invent-related tests to pass as currently written; that does **not** prove §9 compliance. |
| Safe to commit as matching approved Phase 2? | **No.** Hard stop: bare-local `+961` invention in `PhoneDisplayFormatter` (+ tests that lock it) until Najdi either reverts to national-only display or explicitly re-approves inventing `+961` and updates the recon stop gate. |
| Revert required? | Not necessarily wholesale. Prefer fixing formatter (+ tests) to match the chosen rule. No evidence that normalization/validation/routing needs revert. |

---

## 6. Recommended next step (outside this pass)

1. Najdi chooses: **A)** bare local stays national-only (recon §9), or **B)** bare Lebanese local displays as `+961 …` (screenshot follow-up).  
2. Align `PhoneDisplayFormatter`, JS `formatTelInputDisplay` (if B), and tests to that single rule.  
3. Re-run two identical Pest suite counts, then commit.

---

*End of verification. No application files were modified in this pass.*
