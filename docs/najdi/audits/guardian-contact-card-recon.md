# Guardians into the Contact card: recon

Branch: `work/from-play`. Read only. No code changed.

## Where things are

| Piece | File |
|---|---|
| Patient profile page | `resources/js/spa/pages/physio/patients/PatientProfilePage.tsx` |
| Identity / Contact / tiles card (`PatientInfoCard`) | same file, around line 418 |
| Separate Guardians card (rendered under the info card) | `resources/js/spa/pages/physio/patients/GuardiansCard.tsx`, used at `PatientProfilePage.tsx:303` |
| Add form | inside `GuardiansCard.tsx` (a `FormModal`, `dialogId="guardian-add"`) |
| API hooks | `resources/js/spa/lib/api/physio/guardians.ts` |
| Backend controller | `app/Http/Controllers/Api/Physio/PhysioPatientGuardiansController.php` |
| Routes | `routes/api.php:379-381` |
| Validation | `app/Domains/Patients/Requests/PhysioPatientGuardianRules.php` |
| Response shape | `app/Http/Resources/Physio/PatientGuardiansResource.php` |
| Box and row layout | `resources/js/spa/components/common/InfoGroup.tsx` (`InfoGroups`, `InfoGroup`, `InfoActions`) |
| Strings | `resources/lang-parts/{en,ar}/physio/patients.php`, key `guardians.*` |

## 1. Which actions already work (therapist side)

| Action | Status | How |
|---|---|---|
| View list | Works | `GET /api/physio/patients/{patient}/guardians` → `usePatientGuardians` |
| Add | Works | `POST .../guardians` → `useAddGuardian`. Fields: first name, last name, phone, relationship. A `confirmed` tick shows only after the server says the number belongs to someone with another name. It also refuses the patient's own number. |
| Remove | Works | `DELETE .../guardians/{link}` → `useRemoveGuardian`. Revokes the link (keeps the row, writes an audit entry). Today it is a red "Remove" button on each row, with a `ConfirmModal` (danger). |
| Edit | **Does not exist for therapists** | There is no physio route, controller method or hook. An edit exists only in the **admin** panel (`PUT /api/admin/patients/{patient}/guardians/{guardian}`, `AdminPatientController::updateGuardian`, `useUpdateAdminGuardian`). As instructed, I will not build it. Phase 2 shows no Edit item. |

Write actions use the `writes` prop on `Button` / `ConfirmModal`, so read-only mode already hides or blocks them. The new menu items should keep `writes`.

## 2. Data returned for each guardian

```ts
type PatientGuardian = { id: string; name: string; phone: string; relationship: string };
```

- `id`: encrypted id of the **link** row (`guardian_patients.id`), not of the user. Remove uses it.
- `name`: guardian user's full name.
- `phone`: the **raw** stored phone (`users.phone`). There is no `phone_display`, unlike the patient's own phone (`data.phone_display`). So the guardian line will show the number as stored, e.g. `+96171111333`, not `+961 71 111 333` as in the mock-up. Formatting it would need a backend change, so I'm leaving it as is unless you say otherwise.
- `relationship`: the English value (`mother`, `father`, `son`, `daughter`, `legal guardian`, `grandparent`, `sibling`, `other`), sometimes with a note, e.g. `other (aunt)`. `GuardiansCard.relationshipText()` translates it.
- Order: oldest link first (`orderBy('id')`). Only active (not revoked) links.
- It is a **separate request** from the profile payload. The profile response has no guardian fields.

## 3. Limit on guardians per patient

None. There is no count check in the controller, rules or service. The only rule is a unique index on active `(guardian_user_id, patient_id)`: the same person can't be linked twice, and adding them again returns the existing link. So three or more guardians can be created locally through the UI with three different phone numbers.

## 4. Existing side panel, menu and confirm components

| Need | Existing component | Notes |
|---|---|---|
| Side panel | `components/common/Drawer.tsx` (Radix Sheet, `side="right"`, sizes md/lg/xl, `footer`, `locked`) | Physio pages already use it: `AppointmentsPage.tsx:549` (booking requests), `case/CaseBriefModal.tsx:43`. |
| Confirm dialog | `components/common/modal/ConfirmModal.tsx` | Already used for Remove, `variant="danger"`. |
| Form dialog | `components/common/modal/FormModal.tsx` (+ `useFormModal`) | **Today the Add form is a centred FormModal, not a side panel.** |
| Three dots menu | `components/common/DropdownMenu.tsx` (`DropdownMenu`, `DropdownMenuItem` with `tone="danger"`, `writes`, `icon`) | The profile page's own "more" menu already uses it. `RowActions.tsx` wraps the same menu with an `EllipsisVerticalIcon` trigger for table rows. |
| Phone left to right | `components/common/Ltr.tsx` | Already used on the guardian phone. |
| Inline link | `components/common/InlineLink.tsx` | Used for Phone/Email in the Contact box. |

**Decision for you:** the brief says "Add and Edit open the existing side panel component", but Add is a FormModal today. Options:
- (a) Keep Add in the existing FormModal (no form change), and use `Drawer` only for the "+N more" full list. **My recommendation:** least change, and the form logic stays exactly as it is.
- (b) Move the same form fields into a `Drawer` (right side) for Add. Validation and logic stay the same, but the container changes.

## 5. Other places that use the same component

- `GuardiansCard` is used **only** on the physio patient profile (`PatientProfilePage.tsx:303`).
- `usePatientGuardians` / `useAddGuardian` / `useRemoveGuardian` are used only by `GuardiansCard`.
- `InfoGroup` / `InfoGroups` are shared. Subjective Info also uses them (with `details`). Plan: pass the guardian rows as ordinary `InfoRow` values and **not** change `InfoGroup.tsx`, so Subjective Info is untouched.
- Unrelated guardian UIs that stay untouched: admin `PatientDetail.tsx` (its own card, with edit), patient portal `components/patient/profile/*` (GuardianBanner, GuardianDangerZone, IdentityCard), and the add-patient form in `Patients.tsx`.
- Tests: `PatientProfilePage.test.tsx` has no guardian assertions. The backend path is covered by `tests/Feature/Domains/Booking/BookingGuardianScenarioTest.php` (add and remove via the physio API). No frontend test targets `GuardiansCard`.

## Layout notes for Phase 2

- `InfoGroups` is `items-stretch`: Identity (4 rows), Contact (2 rows) and the tile column already share one height. With no guardian, Contact gets 3 rows: Phone, Email, Guardian + "+ Add guardian". With one guardian it gets 4 rows: the guardian line plus a small "+ Add another" link under it. Neither is taller than Identity, so the cards stay aligned.
- A row is `grid-cols-[minmax(5rem,6.875rem)_minmax(0,1fr)]` and the value has `wrap-anywhere`. For truncation, the guardian line needs its own `min-w-0 flex` with a `truncate` name span and `shrink-0` phone and menu.
- Under 381px of card width the row already stacks the label over the value. On phones the guardian line will wrap to name + relationship / phone + menu.
- Loading: the guardian query loads separately. While it loads the Guardian row shows nothing (no layout jump past one line). If the request fails, the row shows the existing compact `ErrorState`.
- New strings needed (en + ar): "Guardian" (row label), "+ Add another", "+:count more", "All guardians" (panel title), menu label. "Add guardian" and "Remove" already exist. The old `guardians.none` ("No guardian on this file.") will no longer be used.

## Waiting for

1. Approval to start Phase 2.
2. Option (a) or (b) for the Add form.
3. Confirmation that showing the raw guardian phone (no backend formatting) is fine.

## Phase 2 scope changes (added during Phase 2, at the user's request)

- `phone_display` added to the guardians list (same formatter as the patient's phone); raw `phone` kept.
- The guardians list now also returns `phone_countries`, so the add/edit form uses the country flag picker (`PhoneCountryInput`) like the other phone fields.
- Guardian phone validation now uses the shared `PhoneNumberRules` (Lebanon: 7 digits starting with 3, or 8 digits; other countries E.164 up to 15 digits), the same rule as the add-patient guardian phone. The picker also stops typing at 8 Lebanese digits.
- **Edit now exists for therapists**: `PUT /api/physio/patients/{patient}/guardians/{guardian}`. It reuses the admin's `UpdateGuardianContactAction` (name, phone, relationship; audit and pending-activation reset on a new phone; a number owned by another account is refused). Only an active guardian of the therapist's own patient can be edited. Note: it changes the guardian's own account, which may be linked to other patients.
- Add and Edit use the New appointment modal frame (physio `FormModal` + `PhysioModalForm`, patient card, two-column fields), not the old plain modal.
