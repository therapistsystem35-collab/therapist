# Subjective Info save audit (Physio patient page)

Date: 2026-11-04 · Branch audited: `dev` (`ead2b22e5` and the working tree on top of it) · Local dev only.

Scope: every editable field on Physio → Patient → Subjective Info. That is the **Overview** tab ("Identity & Contact" card: identity, emergency contact, insurance) and the **Demographic** tab (Social & Background + Clinical note). No other card on this page has a save bar.

Method:
- Code read of every partial and Livewire component on the page.
- A Playwright matrix in headless Chromium against `http://localhost:8080`:
  - therapist Ali (user 22)
  - a throwaway patient (id 69 / user 91, created through `CreatePatientAction`, deleted afterwards)
  - DB checked after every save, both decrypted through the models and as raw column values
- A parallel run by a sub-agent for bugs 7 and 8, on its own throwaway patient (id 70 / user 92, also deleted).
- No code changes, no git operations, no production access.

Concurrent edits during the run: another session changed `_portal-identity-fields.blade.php` / `_portal-identity-locked-value.blade.php` (locked-value styling, 14:15). The working tree was committed and pushed as `ead2b22e5` at 14:17. Another session then moved the `modal-draft-js` include into `PhysioPanelProvider` (14:51). None of these touched the bindings, the phone component or the save path tested here.

---

## 1. Root cause, with evidence

### RC1 — A blank phone in a card drops every other edit in that card (silent data loss) · **primary**

**Mechanism.** Livewire **3.8.2** `mergeQueuedUpdates()` (`vendor/livewire/livewire/dist/livewire.esm.js:9105-9116`, same code in `dist/livewire.js:4713`):

```js
Object.entries(this.queuedUpdates).forEach(([updateKey, updateValue]) => {
  Object.entries(diff2).forEach(([diffKey, diffValue]) => {
    if (diffKey.startsWith(updateValue)) {   // ← compares the key with the VALUE
      delete diff2[diffKey];
```

- A queued `$set(prop, '')` matches every key (`'x'.startsWith('')` is true).
- So it deletes **all** pending `wire:model` (deferred) changes from the request that carries the save call.
- Those changes go out in a second request afterwards, with no call, so they reach the component but are never saved.

**Why it fires on this page.** The shared phone component (`public/js/shared/flag-searchable-select.js`) registers a capture-phase `submit` listener on the form (`:420-432`). It calls `sync(true)`, which:
- calls `wire.set(model, e164)` as a **live** `$set` (`syncWire`, `:140-152`, called from `sync`, `:495-511`);
- dispatches `input` on the hidden `wire:model.live` input.

For a blank phone `e164` is `''`. So every Save on a card with at least one blank phone hits the bug. Blank phones are normal (Insurance tel., Family tel. and Work phone are blank for all 54 local patients).

**Evidence (request log, Overview, Insurance tel. blank, typed "Charlie" into Middle name, clicked Save):**

```
+278ms  REQ  updates={"profileForm_insurance_phone":""}                       calls=["saveOverviewDetails"]
+1174ms REQ  updates={"profileForm_middle_name":"Charlie","profileForm_phone":"","profileForm_family_tel":""} calls=[]
+1203ms RESP dispatches=["overview-form-saved", …, "notificationsSent"]   ← success toast, bar resets
DB users.middle_name = NULL
```

The same split was observed for:
- Relationship, Email, Insurance provider and Contact name (Overview), with both **Save click and Enter**;
- Profession (Demographic: `{"profileForm_work_phone":""}` + `saveClinicalIntakeDetails`, then `{"profileForm_profession":"Teacher"}`).

**Natural control in the matrix.** In the filled states every phone starts filled, so the bug cannot fire until a phone is cleared:
- Contact name, Relationship and Family tel. all saved.
- The Family tel. "clear" check then left Family tel. blank, and **every later deferred field in the Overview card failed** (Insurance provider, Holder name).
- On Demographic, everything saved until Work phone was cleared; then Clinical note failed.
- Conversely, with all phones filled, the sub-agent's "AXA2" provider edit persisted.

**Upstream fix.**
- **Livewire v3.8.11** (2026-10-21) has `if (diffKey === updateKey || diffKey.startsWith(updateKey + "."))`.
- The changelog line is "Preserve queued `$set` updates to properties that share a prefix" (livewire/livewire#10742).
- v3.8.3 – v3.8.10 still have the bug (checked in each tag's `dist/livewire.esm.js`).
- `main` and `dev` both pin 3.8.2.

**What the user sees.**
- The success toast "Identity, contact, and insurance saved successfully." / "Clinical intake saved successfully."
- The bar resets to "No unsaved changes", and the input still shows the typed text.
- Reload shows the old value.
- An *invalid* value in a deferred field never reaches the server either, so it is never rejected: matrix column f, "no error, success toast".

### RC1b — Work phone syncs on every keystroke (intermittent loss)

Work phone (`clinical-body.blade.php:101`) has no `blur`, so every keystroke sends a live `$set`; 3–6 requests per edit were observed. In 1 of 3 matrix states the typed number was not saved. The captured requests carried partial values (`+9613777`), and the DB kept the old number. **On `main` all four phones are like this** (`main:_portal-identity-fields.blade.php:181,236,261`); the `blur` attribute was added on dev today.

### RC2 — The phone picker blanks or truncates stored numbers it can't parse (data loss)

- `PhoneCountryHelper::split()` (`app/Domains/Patients/Support/PhoneCountryHelper.php:41-90`) returns `defaultSplit()`, i.e. **empty**, for:
  - an unknown dial code (`:89`);
  - a local value that isn't 7–8 digits (`splitLocalLebanon`, `:106-107`).
- The JS clamps the local part to 8 digits for LB (`flag-searchable-select.js:397-400, 475-478`).
- On the next save the component sends what it shows. Observed by the sub-agent:

| stored value (synthetic) | picker shows | saved after editing a *different* field |
|---|---|---|
| insurance_phone `0096170123457` | blank | **NULL** (number wiped; the provider edit was also dropped by RC1) |
| work_phone `12345` | blank | **NULL** (profession dropped, success toast) |
| work_phone `+961701234569` (9 digits after 961) | `70 123 456` | **`+96170123456`**: truncated, and for Work phone already pushed to the server on tab load |

### RC3 — One stored phone that fails the rule blocks the whole card

- `executeOverviewSave` validates `patientContactRules() + insuranceRules()` for **all six** emergency/insurance fields on every save, changed or not (`ManagesSubjectiveOverview.php:310-316`; `main` `:310-311`).
- `saveClinicalIntakeDetails` validates `work_phone` on every save (`ManagesSubjectiveClinicalIntake.php:171-174`).

Observed:
- Family tel. stored `+96112345`; edit only Insurance provider → `profileForm.family_tel: "Lebanese phone numbers must have 7 or 8 digits after +961."`, nothing saved.
- Same for stored `+9617012345`, although the picker shows "07 012 345", which looks valid.
- Same on Demographic with Work phone `+96112345`.

### RC4 — Errors are hard to see

- `.si-field-error` text renders under the field, but:
  - no red border: the phone's `is-invalid` is bound only to the client-side `localError` (`phone-country-input.blade.php:38`), and plain inputs never get it;
  - no toast;
  - no scroll or focus.
- On the leave-modal "Save" path the error landed off-screen (top 1006 in a 1000 px viewport) under a phone that *displays empty* (RC2).
- Messages show internal keys: "The profile form.emergency contact name field must not be greater than 255 characters." No attribute names are passed to `validate()`.
- Locked identity fields render via `_portal-identity-locked-value.blade.php`, which has no `@error` output.
- Inferred, not observed: the prod "red borders" on First name and Tel. are most likely the locked styling (`si-locked-input`, red left border, `#fff7f7` background), not validation errors. A dev-tools screenshot from prod would settle it.
- `type=email`, `max=` on dates and `min=0` on No. of children trigger **native browser validation**. Save does nothing visible beyond the browser's own bubble, because the form has no `novalidate`. Matrix column f shows these as "BROWSER-BLOCK".

### RC5 — False "Unsaved changes" (bug 7)

1. **The dirty compare reads an empty string.**
   - `formSnapshot()` does `this.$el?.querySelector('form')` (`folders/subjective-info.blade.php:92-95`).
   - `markDirty()` is called from the form's own `x-on:input` / `x-on:change` (`overview-body.blade.php:129-130`, `clinical-body.blade.php:36-37`). There `$el` **is** the `<form>`, so `querySelector('form')` is null and the snapshot is `''`.
   - Line 85 sets `dirty = ('' !== initialSnapshot)`, which is always true.
   - Consequence: any input or change event makes the card dirty for good. Reverting an edit can never clear it; this failed for every field type tested.
   - The baseline itself is correct (it is taken from `init()`, where `$el` is the card).
2. **Something fires an event right after load.**
   - `phoneInput.init()` → `sync()` dispatches a synthetic `input` on the hidden field (`flag-searchable-select.js:405, 495-511`) whenever `blurSync` is false. It also sends a live `$set`.
   - On dev only Work phone lacks `blur`, so **Demographic is dirty on every open** (all 5 data shapes). The leave modal then fires on tab switch, and `beforeunload` fires on reload.
   - Logged: card init at t=1900 ms, `markDirty` from `input` on `so-work-phone` at t=1903 ms, baseline at t=2352 ms.
   - On `main` **all four** phones lack `blur`. So on production Overview should be dirty on load as well. This is inferred from code; `main` was not run locally.
3. Value drift is **not** a cause: in every shape `initialSnapshot` equalled the settled DOM field by field. null vs '' vs 0, dates and selects all matched.
4. The pickers (nationality, country code) change no input value, so on their own they cannot change the snapshot. The flag pickers' search boxes *are* in the snapshot. In the matrix, nationality only went dirty because the harness typed into the search box.
5. `livewire:morph.updated` (listened to at `flag-searchable-select.js:411-419`) is never dispatched by Livewire 3.8.2, so that listener is dead code.

### RC6 — Smaller findings
- The nationality picker has no "clear" option, so a set nationality can't be cleared (state c, e = n/a).
- `PersistsSubjectiveProfileSection::updated()` (`:116`) rewrites phone props server-side on every live phone update. This is part of the per-keystroke round-trips.
- Locked-field tampering is rejected correctly. A `$wire.set(locked, …)` + save returns **403** and the DB is unchanged, for all 10 identity fields in both switch-OFF states. A 403 aborts the whole save, by design (`assertNoLockedPortalIdentitySubmission`).
- Encrypted columns: every cleared field that reached the DB stored a real `NULL` (`users.address`, `emergency_contact_*`, `family_tel`, `insurance_phone`), and every read decrypted cleanly. **No DecryptException in any state.**

---

## 2. Field-by-state matrix

Checks: **a** bar goes dirty + Save enabled · **b** the save request carries the value · **c** DB value correct, decrypts · **d** reload shows it · **e** clear + save stores NULL · **f** invalid value shows the right error and blocks the save.
Extra columns: **dol** dirty on load (from the sub-agent run, 5 data shapes) · per card, **blocked by another field's validation**.

Legend:
- ✅ pass · ❌ fail · 🔒 locked (plain text, no input)
- `RC1`: lost because a phone in the card was blank at save time
- `BR`: native browser validation blocked the submit; no server message
- `req`: clearing a required field is rejected with "field is required", which is correct (wording aside, RC4)
- `—`: not applicable

When **c** fails because of RC1, **e** and **f** for that row are moot: the value never reached the server, and the invalid value was "saved" silently with a success toast.

### Blocked by another field's validation (per card)

| Card | Blocked? | Trigger |
|---|---|---|
| Overview: Identity & Contact | **Yes** | Any stored Family tel. / Insurance tel. failing `PhoneNumberRules` (e.g. `+961` + ≤6 digits, `+961` + 7 digits not starting with 3) blocks every save of the card. Identity fields are validated only when changed. Tel. with the switch ON may count as "changed" when stored non-canonically (inferred, `SupportsSubjectivePortalIdentity::portalFieldWouldChange`). |
| Demographic | **Yes** | A stored Work phone failing the rule blocks every save. |

### State A — portal not activated · switch OFF · all fields empty (every phone blank)

| Field | dol | a | b | c | d | e | f |
|---|---|---|---|---|---|---|---|
| First name | no | ✅ | ✅ | ❌ RC1 | ❌ | moot | ❌ RC1 |
| Last name | no | ✅ | ✅ | ❌ RC1 | ❌ | moot | ❌ RC1 |
| Middle name | no | ✅ | ✅ | ❌ RC1 | ❌ | moot | ❌ RC1 |
| Nationality (live `$set`) | no | ✅¹ | ✅ | ✅ | 🔒 after save | — | — |
| Gender | no | ✅ | ✅ | ❌ RC1 | ❌ | moot | — |
| Blood type | no | ✅ | ✅ | ❌ RC1 | ❌ | moot | — |
| Date of birth | no | ✅ | ✅ | ❌ RC1 | ❌ | moot | BR (future date) |
| Email | no | ✅ | ✅ | ❌ RC1 | ❌ | moot | BR (`type=email`) |
| Tel. (live `$set`) | no | ✅ | ✅ | ✅ | 🔒 after save | — | ✅ visible |
| Address (enc) | no | ✅ | ✅ | ❌ RC1 | ❌ | moot | ❌ RC1 |
| Contact name (enc) | no | ✅ | ✅ | ❌ RC1 | ❌ | moot | ❌ RC1 |
| Relationship (enc) | no | ✅ | ✅ | ❌ RC1 | ❌ | moot | ❌ RC1 |
| Family tel. (enc) | no | ✅ | ✅ | ✅ | ✅ | ✅ NULL | ✅ visible |
| Insurance provider (enc) | no | ✅ | ✅ | ❌ RC1 | ❌ | moot | ❌ RC1 |
| Holder name (enc) | no | ✅ | ✅ | ❌ RC1 | ❌ | moot | ❌ RC1 |
| Insurance tel. (enc) | no | ✅ | ✅ | ✅ | ✅ | ✅ NULL | ✅ visible |
| Profession | **yes** | ✅ | ✅ | ❌ RC1 | ❌ | moot | ❌ RC1 |
| Education level | **yes** | ✅ | ✅ | ❌ RC1 | ❌ | moot | — |
| Social status | **yes** | ✅ | ✅ | ❌ RC1 | ❌ | moot | — |
| No. of children | **yes** | ✅ | ✅ | ❌ RC1 | ❌ | moot | ❌ RC1 |
| Mother name | **yes** | ✅ | ✅ | ❌ RC1 | ❌ | moot | ❌ RC1 |
| Father name | **yes** | ✅ | ✅ | ❌ RC1 | ❌ | moot | ❌ RC1 |
| Date of 1st visit | **yes** | ✅ | ✅ | ❌ RC1 | ❌ | moot | BR (future date) |
| Workplace | **yes** | ✅ | ✅ | ❌ RC1 | ❌ | moot | ❌ RC1 |
| Work phone (per keystroke) | **yes** (trigger) | ✅ | ⚠️ 5 requests, partials | ✅ | ✅ | ✅ NULL | ✅ visible |
| Clinical note (enc) | **yes** | ✅ | ✅ | ❌ RC1 | ❌ | moot | ❌ RC1 |

¹ Dirty only because the harness typed into the picker's search box (RC5.4). Picking without searching does not mark the card dirty; see section 3.

### State B — portal not activated · switch OFF · all fields filled (identity locked)

| Field | dol | a–f |
|---|---|---|
| First name, Last name, Middle name, Nationality, Gender, Blood type, Date of birth, Email, Tel., Address | no | 🔒 No input rendered. Server tamper (`$wire.set` + `saveOverviewDetails`) → **HTTP 403**, DB unchanged ✅ (all 10). Locked display text: see state E. |

| Field | dol | a | b | c | d | e | f |
|---|---|---|---|---|---|---|---|
| Contact name (enc) | no | ✅ | ✅ | ✅ | ✅ | ✅ NULL | ✅ visible² |
| Relationship (enc) | no | ✅ | ✅ | ✅ | ✅ | ✅ NULL | ✅ visible² |
| Family tel. (enc) | no | ✅ | ✅ | ✅ | ✅ | ✅ NULL → now blank | ✅ visible |
| Insurance provider (enc) | no | ✅ | ✅ | ❌ RC1 (Family tel. now blank) | ❌ | moot | ❌ RC1 |
| Holder name (enc) | no | ✅ | ✅ | ❌ RC1 | ❌ | moot | ❌ RC1 |
| Insurance tel. (enc) | no | ✅ | ✅ | ✅ | ✅ | ✅ NULL | ✅ visible |
| Profession, Education, Social status, No. of children, Mother, Father, Workplace | yes | ✅ | ✅ | ✅ | ✅ | ✅ NULL | ✅ visible² (selects —) |
| Date of 1st visit | yes | ✅ | ✅ | ✅ | ✅ | ✅ NULL | BR |
| Work phone | yes | ✅ | ✅ | ✅ | ✅ | ✅ NULL → now blank | ✅ visible |
| Clinical note (enc) | yes | ✅ | ✅ | ❌ RC1 (Work phone now blank) | ❌ | moot | ❌ RC1 |

² Message uses the raw key ("The profile form.… field …"), RC4.

### State C — portal not activated · switch ON · all fields filled (identity editable)

| Field | dol | a | b | c | d | e | f |
|---|---|---|---|---|---|---|---|
| First name | no | ✅ | ✅ | ✅ | ✅ | req | ✅ visible |
| Last name | no | ✅ | ✅ | ✅ | ✅ | req | ✅ visible |
| Middle name | no | ✅ | ✅ | ✅ | ✅ | ✅ NULL | ✅ visible |
| Nationality | no | ✅¹ | ✅ | ✅ | ✅³ | — no clear option (RC6) | — |
| Gender | no | ✅ | ✅ | ✅ | ✅ | req | — |
| Blood type | no | ✅ | ✅ | ✅ | ✅ | ✅ NULL | — |
| Date of birth | no | ✅ | ✅ | ✅ | ✅ | req | BR |
| Email | no | ✅ | ✅ | ✅ | ✅ | ✅ NULL | BR |
| Tel. | no | ✅ | ✅ | ✅ | ✅ | req | ✅ visible |
| Address (enc) | no | ✅ | ✅ | ✅ | ✅ | ✅ NULL | ✅ visible² |
| Contact name, Relationship (enc) | no | ✅ | ✅ | ✅ | ✅ | ✅ NULL | ✅ visible² |
| Family tel. (enc) | no | ✅ | ✅ | ✅ | ✅ | ✅ NULL → now blank | ✅ visible |
| Insurance provider, Holder name (enc) | no | ✅ | ✅ | ❌ RC1 | ❌ | moot | ❌ RC1 |
| Insurance tel. (enc) | no | ✅ | ✅ | ✅ | ✅ | ✅ NULL | ✅ visible |
| Profession … Workplace | yes | ✅ | ✅ | ✅ | ✅ | ✅ NULL | ✅ visible² / BR for date |
| Work phone | yes | ✅ | ⚠️ 6 requests, last `+9613777` | ❌ kept old number (RC1b) | ❌ | ✅ NULL → now blank | ✅ visible |
| Clinical note (enc) | yes | ✅ | ✅ | ❌ RC1 | ❌ | moot | ❌ RC1 |

³ The harness read the trigger's hidden dial span ("+undefined"). Checked separately: the picker shows the stored name ("Lebanese").

### State D — portal active (`account_claimed_at` set): quick pass

The matrix was stopped here on request once RC1 was confirmed. Portal state is not an input to the lock rule (`PatientIdentityService::therapistAccess`), and none of the outcomes below differ from states A–C.

| Sub-state | Fields run | Result |
|---|---|---|
| switch OFF · empty | First, Last, Middle name (then stopped) | Same as state A: a ✅ b ✅ **c ❌ RC1** (all phones blank) |
| switch OFF · filled | all 10 identity fields | 🔒 Each shows the stored value as locked text (`Zzaudit`, `Throwaway`, `Mid`, `Lebanese`, `Male`, `A+`, `May 05, 1990 · 36 yrs`, the email, `+961 70 999 001`, the address). Tamper → **HTTP 403**, DB unchanged ✅ |
| switch ON · filled | Middle name, Tel., Address | Same as state C: all ✅; clearing Tel. → `req` |
| switch ON · filled | phone edge cases + leave warning | Section 3 |

Not run with the portal active: the remaining emergency, insurance and Demographic rows. They don't depend on the portal or the switch (no lock logic on `patients` columns).

---

## 3. Phone fields and the unsaved-changes warning

Run with portal active, switch ON, all fields filled (every phone editable). dev config: the three Overview phones have `blur`; Work phone has none, which is how **all four** are wired on `main`.

| Test | Tel. / Family tel. / Insurance tel. (`blur`) | Work phone (per keystroke, like `main`) |
|---|---|---|
| Fast typing (`71234567`, no delay) then click Save | ✅ saved `+96171234567`, one save request carries it | ❌ **13 requests**; the save request carried `+9617`, DB kept the old number (RC1b) |
| Type then **Enter** (no blur) | ✅ saved: the submit-capture sync covers it | ✅ saved (10 requests) |
| Change country (France) then type `612345678` | ✅ by hand: `612 345 678` → `+33612345678`. Picking the country alone re-dials the old digits (`+3371999002`). | Same component |
| Edit a middle digit | ⚠️ In a full number `maxlength` blocks inserting a digit. After a Delete in the middle the caret jumps to the end (observed caret = 10), so the retyped digit lands at the end and is clamped. Editing in place isn't possible; the user has to retype the number. Likely cause (inferred): `onLocalInput` reassigns `local`, and the `x-model` rewrite resets the caret. | Same |
| Clear this phone + edit Insurance provider, Save | ❌ provider not saved for every phone (RC1). Clearing Tel. is also `req`. | — |
| Country change alone marks the card dirty? | Only through the search box text (RC5.4) | — |
| Stale-value race gone with the `blur` change? | **Partly.** The per-keystroke race (RC1b) is gone for these three. The empty-`$set` race (RC1) is not: it fires on submit regardless of `blur`. | Still present |

**Unsaved-changes warning** (tab switch → `requestAction` modal; `wire:navigate` link → leave modal; hard reload → `beforeunload`):

| Edit | Dirty on load | Bar after edit | Tab switch | wire:navigate link | Reload |
|---|---|---|---|---|---|
| Overview text (Contact name) | no | dirty | modal ✅ | modal ✅ | beforeunload ✅ |
| Overview select (Blood type) | no | dirty | modal ✅ | modal ✅ | beforeunload ✅ |
| Overview phone (Family tel.) | no | dirty | modal ✅ | modal ✅ | beforeunload ✅ |
| Overview nationality (pick, no search) | no | **not dirty** ❌ (RC5.4) | **no modal**, tab switched ❌ | modal only because Demographic was open and falsely dirty | beforeunload (same reason) |
| Demographic text (Profession) | **yes** ❌ (RC5.2) | dirty | modal | modal | beforeunload |
| Demographic select (Education) | **yes** ❌ | dirty | modal | modal | beforeunload |

The warning fires after real edits. But it fires just as well with **no** edit on Demographic, and it misses a nationality pick. Because of RC5.1, once it fires, reverting the edit never silences it.

---

## 4. Stored phone formats

**Local dev (read-only, excluding the throwaway patients):**

| Column | Shape | Count | Rejected by the current rule |
|---|---|---|---|
| `users.phone` (patients) | `+961 XXXXXXXX` | 53 | 0 |
| `users.phone` (patients) | blank | 1 | — |
| `users.phone` (others) | `+961 XXXXXXXX` | 21 | 0 |
| `users.phone` (others) | `+961 0 XXXXXXX` | 1 | 0 (valid, non-canonical) |
| `patients.family_tel` / `insurance_phone` / `work_phone` | blank | 54 each | — |

No local value is rejected, so the failing prod shapes must come from prod. Synthetic shapes run through rule → mount normalisation → picker → submitted value:

| Stored shape | Rule | Picker shows → sends | Effect today |
|---|---|---|---|
| `XXXXXXXX`, `0XXXXXXX`, `03-XXXXXX`, `(03) XXXXXX`, `+961 X XXX XXX`, `961XXXXXXXX`, `+9610XXXXXXX`, foreign `+33…` | ok | same number | fine |
| bare `XXXXXXX` (7 digits) | **reject** raw, ok after normalisation | same number | fine |
| `+961` + 9 digits, `961` + 9 digits | **reject** | clamped to 8 digits | **silently truncated** (RC2) |
| `+961` + ≤6 digits | **reject** | same | **blocks the card** (RC3) |
| `+961` + 7 digits not starting with 3 | **reject** | "07 012 345" | **blocks the card**; misleading display |
| bare ≤6 digits, `00961…` | **reject** | blank → `''` | **wiped on save** (RC2) + triggers RC1 |

**For you to run on prod (read-only, prints only masked shapes and counts, writes nothing):**

`users.phone` (plain) — your SQL:

```sql
SELECT regexp_replace(phone, '\d', '9', 'g') AS shape, count(*)
FROM users WHERE phone IS NOT NULL AND phone <> ''
GROUP BY 1 ORDER BY 2 DESC;
```

`patients.work_phone` is plain too, so the same query works there:

```sql
SELECT regexp_replace(work_phone, '\d', '9', 'g') AS shape, count(*)
FROM patients WHERE work_phone IS NOT NULL AND work_phone <> ''
GROUP BY 1 ORDER BY 2 DESC;
```

`family_tel` / `insurance_phone` are encrypted. Run this in the prod app container with `php artisan tinker`. It only reads, prints masked shapes with counts and a "rule" column, and never prints a number:

```php
$shape = fn (?string $v) => preg_replace('/\d/', '9', (string) $v);
foreach (['family_tel', 'insurance_phone'] as $col) {
    $counts = [];
    App\Domains\Patients\Models\Patient::query()->withTrashed()->select(['id', $col])
        ->whereNotNull($col)->chunkById(500, function ($rows) use ($col, $shape, &$counts) {
            foreach ($rows as $row) {
                try { $v = $row->{$col}; } catch (Throwable) { $counts['<decrypt error>|-'] = ($counts['<decrypt error>|-'] ?? 0) + 1; continue; }
                if ($v === null || trim($v) === '') { continue; }
                $ok = App\Domains\Users\Support\PhoneNumberRules::isValid($v) ? 'ok' : 'REJECT';
                $k = $shape($v).'|'.$ok;
                $counts[$k] = ($counts[$k] ?? 0) + 1;
            }
        });
    arsort($counts);
    echo "== {$col}\n";
    foreach ($counts as $k => $n) { [$s, $ok] = explode('|', $k); echo str_pad($s, 22)." {$ok}  {$n}\n"; }
}
```

(`Patient` uses `SoftDeletes`, so `withTrashed()` includes unlinked rows. They can be re-linked and then block a save too.)

---

## 5. Hotfix plan (against `main`)

Branch: `hotfix/phone-save`, cut from `origin/main` in a second worktree (`~/hotfix-main`, section 8). PR into `main`; after the merge, port to `dev` (section 6).

**Must-have vs can-wait:**

| # | Item | Hotfix? |
|---|---|---|
| a | Blank phone never drops other fields | **must** |
| b | Picker never blanks or truncates a stored number | **must** |
| c | A stored phone that fails the rule doesn't block the card | **must** |
| d | Visible errors: red border, scroll to field, toast, readable names | **must** (cheap and server-driven; therapists are stuck now) |
| e | False "Unsaved changes" | **must**, but only the two-line snapshot fix + no init sync. The full "normalised `$wire` snapshot" rewrite can wait. |
| — | Native browser validation (`novalidate`), nationality clear option, dead per-section save methods, `updated()` hook removal | **can wait** (dev follow-up) |

### (a) Blank phone never drops other fields

1. **Upgrade Livewire 3.8.2 → 3.8.11** (`composer update livewire/livewire`; Filament needs `^3.5`, so nothing else moves). This is the actual fix for RC1. Changelog between the two (from the v3.8.3 – v3.8.11 release notes) and what it could touch:
   - 3.8.11 (#10832 backport), relevant:
     - "Preserve queued `$set` updates to properties that share a prefix" (#10742): **the fix**.
     - "Handle nested updates to uninitialized typed properties" (#10753).
     - "Prevent wildcard `validateOnly()` from validating untargeted sibling keys" (#10736).
     - "Preserve unrelated validation errors when using `validateOnly()`" (#10751).
     - "`Form::resetErrorBag()` scoped to the form" (#10747).
     - "Avoid resolving inherited `Object.prototype` keys on `$wire`" (#10780).
     - "Only report locked-property violations in debug mode" (#10754): our `#[Locked] $patientId` still throws; only the report changes.
     - "Clean up component render state when rendering throws" (#10642).
     - Pagination, navigation progress bar, upload MIME and temp-upload lifecycle fixes.
   - 3.8.3 – 3.8.10: the release notes still need to be pulled into the PR description (`gh release view v3.8.N -R livewire/livewire`, read-only). I only checked them for this bug.
   - Risk: low to medium. Anything using `validateOnly()` or `resetErrorBag()` on Form objects changes behaviour slightly. `git grep -n "validateOnly\|resetErrorBag" app` before merging, and the full Pest suite plus a staging smoke of Add Patient, Settings and Admin edit therapist.
2. **Component fix, so we are safe even without the upgrade** (`public/js/shared/flag-searchable-select.js`, `phoneInput`):
   - push with `wire.set(model, value, false)` (deferred: the value rides in the normal diff of the next request, so `queuedUpdates` stays empty and `mergeQueuedUpdates` has nothing to merge);
   - push only when the value differs from the last pushed / server value;
   - never push on `init()`;
   - blank → `null`, never `''`.
   - Remove the capture-phase `submit` listener: a deferred push already happened on input.
   - Keep `live` as an explicit opt-in prop for consumers whose server hook needs it (section 7).
   - `phone-country-input.blade.php`: hidden input `wire:model.live` → no `wire:model` (the component pushes). Drop `data-wire-model-blur` and the `blur` prop; add `live`.

### (b) Picker never blanks or truncates

- `PhoneCountryHelper::split()`: when the value can't be represented (unknown dial, local not 7–8 digits, > 8 LB digits), return `['iso' => null, 'local' => <raw stored value>, 'raw' => true]` instead of `defaultSplit()`.
- JS `phoneInput`: keep the stored value verbatim while the user hasn't touched the field (`e164` returns the stored string, no clamp, no padding). Clamp and format only what the user types. Show a hint ("Check this number's format") on raw values.
- Result: an untouched phone is sent back exactly as stored, or not sent at all after (a).

### (c) A stored phone that fails the rule doesn't block the card

- `ManagesSubjectiveOverview::executeOverviewSave` (`main` `:295-401`) and `ManagesSubjectiveClinicalIntake::saveClinicalIntakeDetails` (`:158-196`):
  - build phone rules only for phone fields whose submitted value differs from the stored one (compare through `PhoneE164Normalizer`);
  - an unchanged phone is not validated and **not written**: drop it from the attribute array so the stored string stays byte-identical;
  - blank → `null` stays as today (`emptyToNullString`).
- Writes already go through Eloquent: `PatientRepository::updateProfileDetails` → `$patient->update()`, and identity → `forceFill()->save()`. Encrypted casts apply; no query-builder writes to change.
- The success toast already runs only after the write returns. Keep that, and add a test that a validation or 403 failure shows no success toast.

### (d) Visible errors

- Pass readable attribute names to every `validate()` on these cards (`UpdatePhysioPatientProfileRules::attributes()`: `'profileForm.emergency_contact_name' => 'contact name'`, …).
- Add `@error(...) is-invalid @enderror` to every input in `_portal-identity-fields.blade.php` and `clinical-body.blade.php`. For the phone, pass `error-wire-key` (already supported) and bind `is-invalid` to it in `phone-country-input.blade.php`.
- On a failed save, both save methods `dispatch('subjective-save-failed')` and send a warning toast. The Alpine card listens, scrolls to the first `.si-field-error`, and focuses its input.

### (e) False "Unsaved changes" (hotfix scope)

- `formSnapshot()`: use the card root captured in `init()` (`this._root = this.$el`) instead of `this.$el.querySelector('form')`, and skip `input[type=search]` / `[data-unsaved-ignore]`.
- (a) removes the init `input` event.
- The sub-agent proved this at runtime for 9 fields covering every type: clean on load, dirty after an edit, clean again after a revert.
- **Can wait (dev):** the target model from the Phase 2 direction. Snapshot normalised `$wire` values (''/empty select/blank date → `null`, numbers as numbers) after mount and after save, compare reactively, drop the DOM snapshot and the `x-on:input/change` hooks.

### What gets deleted in the hotfix
- `phoneInput`: `blurSync`, the capture `submit` listener and its `destroy()` pair, the dead `livewire:morph.updated` listener, the `sync(force)` branching.
- `phone-country-input.blade.php`: `wire:model.live`, `data-wire-model-blur`, the `blur` prop. Every `blur` attribute on consumers goes too: on `main`, `EditTherapist`, Physio guardian phone, Physio settings profile, admin create-admin, lead form, admin settings, admin guardian phone, patient profile.
- `PersistsSubjectiveProfileSection::updated()`: it only existed to normalise live phone round-trips, which no longer happen. Hotfix or dev: either is fine, since it is a no-op once phones are deferred.

---

## 6. Files touched, `main` vs `dev`, and port steps

`main` = `origin/main` `98faac40d`; `dev` = `ead2b22e5`.

| File | Change | Differs on dev? | Port to dev |
|---|---|---|---|
| `composer.json` / `composer.lock` | Livewire 3.8.11 | same | `composer update livewire/livewire` on dev (don't cherry-pick the lock hunk: dev's lock may have moved) |
| `public/js/shared/flag-searchable-select.js` | (a)(b) | same | cherry-pick applies cleanly |
| `resources/views/components/phone-country-input.blade.php` | (a)(d) | same | cherry-pick |
| `app/Domains/Patients/Support/PhoneCountryHelper.php` | (b) | same | cherry-pick |
| `app/Domains/Patients/Requests/UpdatePhysioPatientProfileRules.php` | (d) `attributes()` | same | cherry-pick |
| `resources/views/filament/physio/patients/folders/subjective-info.blade.php` | (e) | **dev working tree differs**: uncommitted removal of the `modal-draft-js` include by another session | cherry-pick; if that change is committed first the hunk is still disjoint (line 5 vs lines 92-95) |
| `resources/views/filament/physio/patients/partials/subjective/clinical-body.blade.php` | (d) `is-invalid` | same | cherry-pick |
| `app/Filament/Physio/Patients/Concerns/ManagesSubjectiveClinicalIntake.php` | (c)(d) | same | cherry-pick |
| `app/Filament/Physio/Patients/Concerns/PersistsSubjectiveProfileSection.php` | remove `updated()` | same | cherry-pick |
| `app/Filament/Physio/Patients/Concerns/ManagesSubjectiveOverview.php` | (c)(d) | **differs** (+7/−1: `forgetPortalIdentityAccess()` and the lock assert moved out of the `hasEditable…` branch) | Cherry-pick, expect a conflict around `executeOverviewSave`. Keep dev's lock order (assert → build identity → validate) and apply the hotfix's changes on top: phone rules filtered to changed phones, the attribute array without unchanged phones, the failure dispatch and toast. |
| `resources/views/filament/physio/patients/_portal-identity-fields.blade.php` | (d) `is-invalid`, remove `blur` | **differs** (+52/−72: dev uses `_portal-identity-locked-value`, adds `blur` to the three phones) | Don't cherry-pick this file. On dev, by hand: (1) delete ` blur` from `#pi-phone`, `#pi-fam-tel`, `#ins-phone`; (2) add `@error('profileForm.X') is-invalid @enderror` to each editable input's `class`, the same list as in the hotfix diff; (3) add `error-wire-key="profileForm.phone"`, `"profileForm.family_tel"`, `"profileForm.insurance_phone"` to the three phone components. |
| `resources/views/filament/physio/patients/partials/subjective/overview-body.blade.php` | (e) only if `data-unsaved-ignore` is needed there | **differs** (lock notice markup) | Apply by hand. The hunks don't overlap the lock-notice block (`:63-70`). |
| Other `x-phone-country-input` consumers with `blur` | remove the attribute (or `live` where section 7 says so) | same on both | cherry-pick |
| `app/Filament/Physio/Patients/Concerns/SupportsSubjectivePortalIdentity.php` | **not touched by the hotfix** (differs a lot on dev) | — | — |

Identity-lock files (not part of the hotfix; already on dev in `ead2b22e5`): `PatientIdentityService.php`, `SupportsSubjectivePortalIdentity.php`, `SavePatientPortalIdentityWithHandoffAction.php`, `UpdatePatientProfileDetailsAction.php`, `PatientIdentityAccess*`, `_portal-identity-locked-value.blade.php`, the `TherapistIdentityPermission*` files and their tests.

---

## 7. The 15 `x-phone-country-input` consumers on `main` and the risk to each

| # | Where (`main`) | model | blur today | Server reacts to updates? | Risk after the change |
|---|---|---|---|---|---|
| 1 | Physio Add Patient, `physio/pages/partials/add-patient-modal.blade.php:46` | `addForm_phone` | no | **yes**: `updatedAddFormPhone()` clears the "contact required" error; search reads the phone via `theralinkReadPhoneE164()` (`physio/pages/patients.blade.php:154-177`) | **High.** Mark it `live`, or move the error-clearing into the submit. Keep `theralinkReadPhoneE164` working without its `sync(true)` side effect. Test duplicate search + create. |
| 2 | Physio Add Patient guardian phone, `:271` | `addForm_guardianPhone` | yes | rules only | Low |
| 3 | Admin Add Patient, `admin/pages/partials/add-patient-modal.blade.php:17` | `addForm_phone` | no | **yes**: search (`ManagesAdminPatientSearch`, min:4) | **High**, same as #1 |
| 4 | Admin Add Patient guardian, `:469` | `addForm_guardianPhone` | yes | rules only | Low |
| 5 | Admin Add Therapist, `admin/TherapistPage/AddTherapist.blade.php:93` | `createData.phone` | no | create-form JS reads `theralinkReadPhoneE164` (`therapist-create-form.js:16-22`) | Medium: the JS read must still return the typed value |
| 6 | Admin Edit Therapist, `EditTherapist.blade.php:116` | `editData.phone` | yes | `AdminTherapistProfileTab::updated()` (generic) | Medium: check `updated()` doesn't rely on the phone round-trip |
| 7 | Admin Create Admin, `create-admin-modal.blade.php:109` | `createData.phone` | yes | `Admins::updated()` (generic) | Low–medium |
| 8 | Admin Leads form, `lead-form-fields.blade.php:30` | `createData.phone` | yes | `Leads::updated()` (generic) | Low–medium |
| 9 | Admin patient detail, `admin/pages/patient-detail.blade.php:162` | `editPhone` | no | save only | Low |
| 10 | Admin patient detail guardian, `:510` | `editGuardianPhone` | no | save only | Low |
| 11 | Admin System Settings, `admin/pages/settings.blade.php:198` | `formProfile.phone` | yes | `SystemSettings` save | Low |
| 12 | Physio Settings profile, `physio/pages/settings/partials/profile-panel.blade.php:116` | `formProfile.phone` | yes | `ManagesPhysioSettingsProfile` save | Low |
| 13 | Patient portal profile, `patient/pages/profile.blade.php:205` | `phone` | yes | portal identity save (OTP / handoff paths) | Medium: test a phone change from the portal |
| 14 | Portal activation send, `shared/patient-portal-activation-section.blade.php:66` | `activationSendPhone` | no | `ManagesPatientPortalActivation` send action | Medium: the send must see the typed number |
| 15 | Subjective Info: Tel., Family tel., Insurance tel. (`_portal-identity-fields`), Work phone (`clinical-body`) | `profileForm_*` | no on `main` | `PersistsSubjectiveProfileSection::updated()` | The fix target |

`x-phone-country-input-static` (public contact page, waiting list) uses `initStaticPhoneInput`, not `phoneInput`, so it is unaffected. Keep it out of the diff.

---

## 8. Tests to add

**Pest (`Livewire::test`), per card:**

Overview (`SubjectiveOverviewSection`):
1. Insurance tel. and Family tel. blank: set every emergency/insurance prop (and every editable identity prop with the switch ON), `call('saveOverviewDetails')` → every column saved. Encrypted columns decrypt.
2. Clear each emergency/insurance field (and Address, Middle name, Email, Blood type with the switch ON) → raw column `NULL`, model read doesn't throw.
3. Stored `family_tel = '+96112345'` (legacy-invalid), change only `insurance_provider` → saved, `family_tel` raw value unchanged, no error.
4. Stored `insurance_phone = '0096170123457'` untouched → unchanged after the save.
5. Switch OFF, filled identity: `set('profileForm_first_name', 'X')` + save → 403, DB unchanged; one dataset row per identity field.
6. Validation failure → no "saved successfully" notification and `subjective-save-failed` dispatched; the error key carries the readable attribute name.

Demographic (`SubjectiveClinicalIntakeSection`):
7. Work phone blank: every field set + save → all saved; clinical note encrypted and decrypts.
8. Clear each field → `NULL`; No. of children `''` → `NULL`, `0` stays `0`.
9. Stored `work_phone = '+961701234569'` untouched, change profession → profession saved, work_phone byte-identical.

Unit:

10. `PhoneCountryHelper::split()` dataset over the shape table in section 4: it never returns fewer digits than the input; unparseable values come back `raw`.

Browser-level (Pest can't run Alpine; use the jsdom harness from memory, or Playwright on the hotfix stack):

11. Phone component: no `$wire.set` on init; blank → `null`; unchanged value → no push; deferred push. A form submit with a blank phone still carries the other deferred edits in the **same** request.
12. Subjective cards: clean after init (both cards, with and without a Work phone); dirty after an edit; clean after reverting it.

Rerun this audit's Playwright matrix (every field, every state) on the hotfix stack, then on staging.

---

## 9. Hotfix worktree setup (you run these; nothing here was executed)

No compose **file** needs editing:
- Every host port is already an env variable: `APP_PORT` (nginx, default 8080), `REVERB_HOST_PORT` (default 6001), `VITE_PORT` (5173, `vite` profile only).
- Postgres and Redis publish no host ports.
- No service sets `container_name`, so `COMPOSE_PROJECT_NAME` prefixes every container, network and volume: `therapist-hotfix-app-1`, `therapist-hotfix_postgres_data`, ….

Two shared names to avoid:
- **The `therapist-system-app:latest` image tag** is hard-coded (`docker-compose.yml:8,70,90,107`). Don't pass `--build` in the worktree, so the existing image is reused; the code is bind-mounted. If you must rebuild, set `image:` in a git-ignored `docker-compose.override.yml`.
- **The session cookie**: browsers share cookies across ports on `localhost`, so both stacks would fight over `theralink-session`. Give the hotfix its own `SESSION_COOKIE`.

```bash
# 1. Worktree (your git operation)
git -C ~/myproject fetch origin
git -C ~/myproject worktree add -b hotfix/phone-save ~/hotfix-main origin/main
cd ~/hotfix-main

# 2. Env: copy the dev .env, then neutralise everything external.
#    Do NOT copy .env.production: the base compose loads it into app/queue/scheduler/reverb.
#    Create an empty one so compose doesn't fail on the missing env_file.
cp ~/myproject/.env .env
: > .env.production
# Replace keys instead of appending: Laravel's dotenv keeps the FIRST occurrence of a key.
cat > /tmp/hotfix-env <<'ENV'
COMPOSE_PROJECT_NAME=therapist-hotfix
APP_PORT=8081
APP_URL=http://localhost:8081
REVERB_HOST_PORT=6002
REVERB_PORT=6002
VITE_PORT=5174
DB_DATABASE=therapist_hotfix
SESSION_COOKIE=theralink-hotfix-session
MAIL_MAILER=log
WHATSAPP_PROVIDER=twilio
TWILIO_AUTH_TOKEN=
TWILIO_ACCOUNT_SID=
META_WA_ACCESS_TOKEN=
META_APP_SECRET=
CLOUDFLARE_R2_ACCESS_KEY_ID=
CLOUDFLARE_R2_SECRET_ACCESS_KEY=
CLOUDFLARE_R2_BUCKET=
OPENAI_API_KEY=
TYPESAFE_API_KEY=
ENV
while IFS== read -r k _; do sed -i "/^${k}=/d" .env; done < /tmp/hotfix-env
cat /tmp/hotfix-env >> .env && rm /tmp/hotfix-env
# Check: each key appears once, and compose resolves the new ports/DB
grep -cE '^(APP_PORT|DB_DATABASE|SESSION_COOKIE)=' .env        # → 3
docker compose -f docker-compose.yml -f docker-compose.local.yml config | grep -E '8081|6002|therapist_hotfix'

# 3. Start only what's needed: no queue/scheduler, so nothing is sent or scheduled.
docker compose -f docker-compose.yml -f docker-compose.local.yml up -d postgres redis app nginx

# 4. Dependencies, DB and assets inside the hotfix stack (its own DB: therapist_hotfix)
docker compose -f docker-compose.yml -f docker-compose.local.yml exec app composer install
docker compose -f docker-compose.yml -f docker-compose.local.yml exec app php artisan migrate --seed
docker compose -f docker-compose.yml -f docker-compose.local.yml --profile assets run --rm vite-build
docker compose -f docker-compose.yml -f docker-compose.local.yml exec postgres \
  psql -U therapist -d therapist_hotfix -c "CREATE DATABASE therapist_testing;"   # for Pest in this stack

# 5. Check: http://localhost:8081 loads; the dev stack on 8080 is untouched
docker ps --format '{{.Names}} {{.Ports}}' | sort
```

Notes:
- **Before step 3:** confirm `DatabaseSeeder` creates the therapist account used for testing (`ali@example.com` comes from `DemoAdminSeeder`). User ids will differ from dev, so the Playwright scripts take the base URL, container name (`therapist-hotfix-app-1`) and ids as parameters.
- **WhatsApp:** with the Meta and Twilio tokens blank and no queue worker, nothing can be sent. If a code path sends synchronously it fails loudly instead of messaging someone.
- **R2:** blank R2 credentials keep the hotfix stack away from the bucket that is shared with prod (see memory). Document uploads will fail there, which is expected.
- **Staging** is the final check before the PR to `main`.

---

## 10. Cleanup done

- **Throwaway patient deleted** in one transaction, guarded on its id and name: patient 69, user 91, the 31 `audit_logs` rows tied to them (1 × `patient.created`, 1 × `patient.reports_access_auto_approved`, 29 × `patient.identity_field_updated`), and notification 114 (Ali's "patient added" notice).
- **Verified:**
  - a scan of all 89 foreign keys into `patients` / `users` found no other referencing rows;
  - patient count back to 54;
  - no `outbound_messages` created during the run, so nothing was sent.
- **Therapist switch** `therapist_profiles.can_edit_patient_identity` for profile 2 (Ali) is back to **false**, its value before the audit.
- **Sessions destroyed (Redis):**
  - mine, `4lY3…` (749 bytes before, 0 after);
  - the sub-agent's, `hevg…` (destroyed by the sub-agent and verified by it).
- **Sub-agent's patient** 70 / user 92, its audit rows 573–574 and notification 115 were deleted by the sub-agent.
- **Files:** cookie files and all scripts and results in the session scratchpad deleted. The empty `scratchpad/pw/` folder is left because a safety check blocks removing it. No screenshots were taken. Nothing was written to the repo except this file.
- Dev data otherwise untouched: Sarah and every other existing patient were never opened for writing. No production or VPS access.

---

## Appendix A: field inventory (from code, `dev`)

Two Livewire islands render the editable fields; each has one save bar.

| Island | View | Save bar | Save method |
|---|---|---|---|
| `SubjectiveOverviewSection` | `partials/subjective/overview-body.blade.php` → `_portal-identity-fields.blade.php` | "Identity & Contact" card `#section-patient-info`, Alpine `theralinkSubjectiveDraftForm` (key `subjective-overview:{id}`) | `saveOverviewDetails()` → `executeOverviewSave()` (`ManagesSubjectiveOverview.php:292-411`) |
| `SubjectiveClinicalIntakeSection`, lazy-loaded on first Demographic click (`PatientSubjectiveInfo::loadTab`) | `partials/subjective/clinical-body.blade.php` | "Demographic" card `#section-social`, key `subjective-clinical-intake:{id}` | `saveClinicalIntakeDetails()` (`ManagesSubjectiveClinicalIntake.php:158-196`) |

The guardian details block inside the Overview form has no `wire:model` inputs.

### Overview: identity (`users`), editable only per `PatientIdentityService::editableFieldsFor()`; otherwise locked text with no input and no `@error`

| Label | Element | Binding | Property | Rule (only when changed) | Column | Enc |
|---|---|---|---|---|---|---|
| First name | `#pi-first-name` | `wire:model` deferred | `string` | `PersonNameRules::required()` | `users.first_name` (NOT NULL) | no |
| Last name | `#pi-last-name` | deferred | `string` | `PersonNameRules::required()` | `users.last_name` (NOT NULL) | no |
| Middle name | `#pi-middle-name` | deferred | `string` | `PersonNameRules::optional()` | `users.middle_name` | no |
| Nationality | `x-nationality-select #pi-nationality` | JS `wire.set` **live** on pick | `?string` | `nullable, NationalityHelper::validationRule()` | `users.nationality` | no |
| Gender | `#pi-gender` select | deferred | `?string` | `required, in:male,female` | `users.gender` | no |
| Blood type | `#pi-blood-type` select | deferred | `?string` | `nullable, in:BloodType` | `users.blood_type` | no |
| Date of birth | `#pi-dob` date, `max=today` | deferred | `?string` | `required, date, before:today, after:1900-01-01` | `users.date_of_birth` | no |
| Email | `#pi-email` `type=email` | deferred | `string` | `nullable, email:rfc, max:255, unique` | `users.email` | no |
| Tel. | `x-phone-country-input #pi-phone` (`blur` on dev, none on main) | hidden `wire:model.live` + JS `wire.set` | `?string` | `PhoneNumberRules::required()` (optional with a guardian) | `users.phone` | no |
| Address | `#pi-address` textarea | deferred | `?string` | `nullable, max:500` | `users.address` | **yes** |

### Overview: emergency contact + insurance (`patients`), always editable, validated on every save

| Label | Element | Binding | Property | Rule | Column | Enc |
|---|---|---|---|---|---|---|
| Contact name | `#pi-emer-name` | deferred | `?string` | `nullable, max:255` | `emergency_contact_name` | **yes** |
| Relationship | `#pi-emer-relation` | deferred | `?string` | `nullable, max:255` | `emergency_contact_relation` | **yes** |
| Family tel. | `x-phone-country-input #pi-fam-tel` | hidden `.live` + `wire.set` | `?string` | `PhoneNumberRules::optional()` | `family_tel` | **yes** |
| Insurance provider | `#pi-insurance-provider` | deferred | `?string` | `nullable, max:255` | `insurance_provider` | **yes** |
| Holder name | `#pi-insurance-holder` | deferred | `?string` | `nullable, max:255` | `insurance_holder_name` | **yes** |
| Insurance tel. | `x-phone-country-input #ins-phone` | hidden `.live` + `wire.set` | `?string` | `PhoneNumberRules::optional()` | `insurance_phone` | **yes** |

### Demographic (`patients`), always editable, validated on every save (`clinicalIntakeRules()`)

| Label | Element | Binding | Property | Rule | Column | Enc |
|---|---|---|---|---|---|---|
| Profession | `#so-prof` | deferred | `?string` | `nullable, max:255` | `profession` | no |
| Education level | `#so-edu` select | deferred | `?string` | `nullable, in:EDUCATIONAL_LEVELS` | `educational_level` | no |
| Social status | `#so-marital` select | deferred | `?string` | `nullable, in:single,married,divorced,widowed` | `marital_status` | no |
| No. of children | `#so-children` number `min=0` | deferred | `?int` | `nullable, integer, min:0, max:50` | `nb_children` | no |
| Mother name | `#so-mother` | deferred | `?string` | `nullable, max:255` | `mother_name` | no |
| Father name | `#so-father` | deferred | `?string` | `nullable, max:255` | `father_name` | no |
| Date of 1st visit | `#so-first-visit` date `max=today` | deferred | `?string` | `nullable, date, before_or_equal:today` | `first_visit_date` | no |
| Workplace / Employer | `#so-workplace` | deferred | `?string` | `nullable, max:255` | `workplace` | no |
| Work phone | `x-phone-country-input #so-work-phone` (no `blur`) | hidden `.live`; `wire.set` on init and every keystroke | `?string` | `PhoneNumberRules::optional()` | `work_phone` | no |
| Clinical note | `#clinical-note` textarea | deferred | `?string` | `nullable, max:5000` | `clinical_note` | **yes** |

## Appendix B: how saving works

- **Dirty tracking** (`folders/subjective-info.blade.php:23-163`):
  - Each card's `<form>` calls `markDirty()` on `input` / `change`.
  - `markDirty()` compares `formSnapshot()`, the value of every non-hidden `input/textarea/select` in the form including the picker search boxes, with `initialSnapshot`, taken in `$nextTick` after init. It doesn't use `$wire.$dirty` or Livewire state.
  - The `unsavedChanges` store (`physio/panel-scripts.blade.php:50-160`) receives `markDirty`/`markClean` and drives the tab-switch modal (`goToTab` → `requestAction`), the `wire:navigate` interception and `beforeunload`.
- **Overview write path** (`executeOverviewSave`):
  1. `authorize('update')`.
  2. Mirror the flat props into `profileForm[]` and normalise phones (`PhoneE164Normalizer::format`).
  3. Validate contact + insurance rules for all six patient fields.
  4. `assertNoLockedPortalIdentitySubmission()`: a changed locked field → `abort(403)` for the whole save.
  5. `buildPortalIdentitySaveData()` drops locked and unchanged identity fields; the remaining ones are validated with their own rules.
  6. `SavePatientPortalIdentityWithHandoffAction`, in one DB transaction:
     - patient fields: `UpdatePatientProfileDetailsAction::executeAttributes` (NameCasing) → `PatientService::updateProfileAttributes` (allow-list) → `PatientRepository::updateProfileDetails` → `$patient->update()`;
     - identity: `UpdateSharedPatientIdentityAction` → `PatientIdentityService::updateSharedIdentity` (re-checks `canEdit` per changed field → 403; uniqueness; `forceFill()->save()`; identity audit).
  7. `refreshPatientDisplayState()` refills every prop from the DB; `overview-form-saved` → Alpine `handleSaved()`.
- **Lock rule** (`PatientIdentityService::therapistAccess`):
  - not following the patient → nothing editable;
  - a blank field is always editable;
  - a filled field is editable only with the switch ON **and** no other therapist following the user.
  - Portal state is not an input.
- **Demographic write path:** validate `clinicalIntakeRules()` → `persistProfileSection` → the same `UpdatePatientProfileDetailsAction` → `PatientService` → `$patient->update()` path. It dispatches `clinical-intake-form-saved`.
- **Bindings that bypass the deferred model:**
  - the nationality picker (`wire.set` live);
  - every phone: a hidden `wire:model.live` + `syncWire` → `wire.set(model, value)` live, plus a capture-phase `submit` listener that force-syncs every phone before each save.
