# Twilio 21656 — ContentVariables diagnosis (Phase 1)

**Date:** 2026-09-03  
**Status:** Diagnosis only — no code changes, no Twilio Console edits, no live sends  
**Incident:** three Failed Outbound API WhatsApp messages at **12:48:03, 12:49:02, 12:50:04 GMT+3**; working send earlier the same day at **12:00:01**  
**Error:** Twilio **21656** — *The ContentVariables Parameter is invalid*  
**Stop gate:** Review required before Phase 2 fix

---

## Executive summary

**Offending key:** `'4'` (clinic location line, Twilio `{{4}}`).

**PHP type:** `string` (not null, not non-scalar). All five clinic keys reconstruct as PHP strings.

**Actual invalid value shape:** a **multi-line string** produced by today's `TherapistLocation::formattedReminderLocationLine()` when `maps_url` is set:

```
{address}\n{maps_url}
```

Example reconstructed `contentVariables` JSON (isolation run, no send):

```json
{"1":"Rana Saleh","2":"2:30 PM","3":"Maya Haddad","4":"Hamra Street\nhttps:\/\/maps.google.com\/?q=Hamra+Street","5":"+96181995013"}
```

WhatsApp Content Template variables **must be single-line**. Newlines (and tabs / >4 consecutive spaces) are rejected. Twilio surfaces that as **21656** at the REST `ContentVariables` parameter — matching this incident exactly.

**{{3}} (`reminderDisplayName()`) is not the 21656 cause.** Every branch returns a non-empty PHP `string`. Missing `therapistProfile` / unloaded `user` still yields `'Therapist'`.

**{{1}}, {{2}}, {{5}}** were not changed this session and reconstruct as plain single-line strings.

**Timeline fit:** working send **12:00:01** is **before** `dev` was merged to `main` (~12:30). Failures start **after** that deploy, when clinic `{{4}}` first gained the `\n` + `maps_url` join.

This environment cannot see Twilio Debugger request bodies or production `appointment_schedules` rows. Reconstruction is from the deployed code path plus an isolated model dump. The condition does **not** require a one-off bad row: **any clinic reminder whose resolved location has a non-empty `maps_url`** produces a newline in `'4'`.

---

## 1. What was (and was not) pulled from Twilio

| Source | Result |
|---|---|
| Twilio Debugger / raw request for the three Failed SIDs | **Not available here** (no Console session; no extra API calls to production) |
| Live re-send / tinker `send()` | **Not run** (explicit: no test messages to `+96181995013` or other real numbers) |
| Isolated reconstruction of `formattedReminderLocationLine()` + JSON encode | **Done** (Docker PHP, no Twilio client) |

`+96181995013` is also `CONTACT_PHONE_E164` / default contact number in this repo. In Twilio UI that number may be **To**, **From**, or clinic **{{5}}**. It does not change the ContentVariables diagnosis.

Three timestamps ~60s apart match **attempt 1 → retry 60s** (`SendAppointmentReminderJob::backoff()` = `[60, 300]`). The third Failed SID at **12:50:04** is **too soon** for the 300s third attempt — treat as either a **second clinic appointment** firing the same bug, or Twilio listing an extra Failed record. Not required to explain 21656.

---

## 2. Variable assembly (current production code)

`AppointmentReminderService::buildReminderVariables()`:

```315:335:app/Domains/Appointments/Services/AppointmentReminderService.php
        $therapistName = $appointment->therapist?->therapistProfile?->reminderDisplayName()
            ?? (trim((string) $appointment->therapist?->fullName()) ?: 'Therapist');

        $variables = [
            '1' => $recipientName,
            '2' => Carbon::parse((string) $appointment->time)->format('g:i A'),
            '3' => $therapistName,
        ];

        if ($appointment->location_type !== AppointmentLocationType::Clinic) {
            return $variables;
        }

        $location = $this->resolveClinicLocation($appointment);

        $variables['4'] = $this->formatClinicLocationVariable($location);
        $variables['5'] = $this->formatClinicContactPhoneVariable($location, $appointment);
```

Serialized in `WhatsAppChannel::send()` as:

```php
'contentVariables' => json_encode($variables, JSON_THROW_ON_ERROR),
```

`json_encode` succeeds (valid JSON). Twilio then rejects the **decoded values**.

---

## 3. Per-key type dump (isolation)

### 3.1 Clinic reminder with `maps_url` set (post-deploy)

| Key | PHP type | Empty? | Contains `\n`? | Notes |
|---|---|---|---|---|
| `'1'` | string | no | no | Recipient name; session-untouched |
| `'2'` | string | no | no | `g:i A`; session-untouched |
| `'3'` | string | no | no | Display name / `'Therapist'` |
| `'4'` | string | no | **yes** | **`address` + LF + `maps_url`** |
| `'5'` | string | no | no | Location or therapist phone; session-untouched |

### 3.2 Clinic location with no address and no `maps_url`

`formattedReminderLocationLine()` returns **`string` `'Main Clinic'`** (name), never `null`, never `""`.

### 3.3 `reminderDisplayName()` with no `user` relation loaded

Returns **`string` `'Therapist'`**.

`User::fullName()` always returns `string` (`collect()->implode(' ')`). Empty names become `''`, then the helper substitutes `'Therapist'`.

---

## 4. Exact code path for `'4'`

```
formatClinicLocationVariable($location)
  → $location->formattedReminderLocationLine()
```

```43:56:app/Domains/Therapists/Models/TherapistLocation.php
    public function formattedReminderLocationLine(): string
    {
        $address = trim((string) ($this->address ?? ''));
        $name = trim((string) $this->name);
        $mapsUrl = trim((string) ($this->maps_url ?? ''));

        $primary = $address !== '' ? $address : $name;

        if ($mapsUrl !== '') {
            return $primary !== '' ? $primary."\n".$mapsUrl : $mapsUrl;
        }

        return $primary !== '' ? $primary : 'Clinic location';
    }
```

**Trigger condition:** `$mapsUrl !== ''`. Then PHP concatenates a **literal newline** (`"\n"`) between the address/name and the URL.

That was **intentional product copy** (recon: “address line, then the URL on a new line”) but **WhatsApp Content Variables cannot contain that newline**.

Empty/null address + empty/null `maps_url` is **not** the 21656 path: fallback is a single-line name or `'Clinic location'`.

---

## 5. {{3}} path (ruled out for 21656)

```
$appointment->therapist?->therapistProfile?->reminderDisplayName()
  ?? (trim((string) $appointment->therapist?->fullName()) ?: 'Therapist')
```

| Situation | Result |
|---|---|
| Profile + override | trimmed `reminder_display_name` (string) |
| Profile, no override, `user` loaded | `User::fullName()` (string) or `'Therapist'` |
| Profile loaded, `user` not loaded | `'Therapist'` |
| No profile (`therapistProfile` null) | `fullName()` / `'Therapist'` via `??` |
| No therapist | `'Therapist'` (`'' ?: 'Therapist'`) |

`findForExecution()` eager-loads `therapist.therapistProfile`. Even without the profile, `'3'` is still a string. **No null leak into `'3'`.**

---

## 6. {{1}} / {{2}} / {{5}}

| Key | Source | Touched this session? | Can be non-string? |
|---|---|---|---|
| `'1'` | `AppointmentReminderRecipientResolver` — `fullName()` or `'Patient'`/`'Guardian'` | No | No |
| `'2'` | `Carbon::format('g:i A')` | No | No |
| `'5'` | location phone → therapist phone → `'Contact your clinic'` | No | No |

If those were broken, private reminders (keys `'1'`–`'3'` only) would also 21656. The working **12:00** send and the clinic-only maps change point at **`'4'`**.

Private templates never receive `'4'`. A **private** reminder after deploy would still succeed; a **clinic** reminder with `maps_url` would fail. That matches “some sends work, these Failed.”

---

## 7. Why this is formatting logic, not a one-off row

The newline is **unconditional** whenever `maps_url` is non-empty. Unusual rows (missing profile, missing address) still produce **strings**. They do **not** produce 21656 by themselves.

The three Failed SIDs are therefore explained by **clinic reminders whose resolved `TherapistLocation` has `maps_url` set** (the feature just shipped), not by a missing eager-load.

---

## 8. Phase 2 recommendation (do not implement until reviewed)

1. **Root cause in the helper:** stop inserting `"\n"` into the Twilio payload. Join address and URL with a **single-line separator** WhatsApp accepts (e.g. `" — "` or `", "`), or put the URL on the same line after a space. Keep one string in `'4'`; do not add `'6'`.
2. **Call-site defense in `buildReminderVariables()`:** coerce `'3'` / `'4'` with explicit `(string)` + non-empty fallback as specified (does not replace stripping newlines).
3. **Strip CR/LF/tabs** from every ContentVariable value before `json_encode` if still needed as belt-and-suspenders — optional; helper + call-site is enough for this bug.
4. **Tests:** clinic location with `maps_url` → `'4'` is a non-empty string **without** `"\n"`; still contains address and URL; null `maps_url` regression unchanged; missing profile still string `'3'`.
5. **No live send** to `+96181995013`.

**Preview UI** currently uses `\n` in Alpine `formattedLocation()` to mimic the helper. After the helper change, keep preview consistent (same separator).

---

**STOP — Phase 1 complete. Awaiting review before any fix.**
