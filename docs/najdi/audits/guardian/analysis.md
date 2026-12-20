# Guardian and independent patient flow: analysis before building

Date: 2026-12-12. Branch: `work/from-play` (React port). Read-only: nothing was built, nothing touched a DB, no tests were run. Produced by a read-only subagent; written to this file by the main session.

`path:line` refers to `work/from-play` unless it starts with `origin/main:` (Filament, 2026-11-16) or `origin/play:` (Filament + online booking, the source of the React booking port). **origin/main has no online booking** (only the generated i18n strings), so the Filament accept window is on `origin/play` / `origin/booking-appointment`.

"(verified)" means it was read in the code. "(unverified)" means inferred.

## 0. The model

1. **One user per person, one phone per user.** `users.phone` is unique (0001_01_01_000000_create_users_table.php:25). The booking phone owner is the oldest user with that `phone_normalized` (ReturningPatientMatcher.php:189-192).
2. **One `patients` row (file) per person per therapist.** Live rows are unique on `(user_id, therapist_id)` (2026_10_31_100001_...:66). Identity lives on the shared `users` row. File data (notes, pmh, clinical_note, file_no, reports access) lives on `patients` (2026_04_29_000002_create_patients_table.php:13-55).
3. **A guardian link points at one file, not at a person.** Table `guardian_patients(guardian_user_id, patient_id, relationship, revoked_at, revoked_by_user_id, revocation_reason)` (2026_06_18_000001:13-20; 2026_08_25_000002:41-57, with a partial unique index on active rows). Model: GuardianPatient.php:87-150. A child with files at two therapists needs two links. Several guardians per file are allowed.
4. **Clinical data is keyed three ways:**
   - Appointments by `patient_id` (create_appointment_schedules_table.php:17).
   - Cases (injuries) by `user_id + therapist_id` (create_injuries_table.php:15-16). Sessions hang off the case.
   - Documents by `user_id`, with each therapist's view filtered by `uploaded_by` (PatientDocumentRepository.php:56-61).

Access and messaging rules:

| Rule | Today |
|---|---|
| Portal: may a viewer open a file? | Viewer is the file's user, or has an active link to that file, AND reports_access_status is approved (PatientRecordAccessGuard.php:77-84; PatientPortalRepository.php:120-137) |
| Portal: which files are listed? | Own files + files with an active link (PatientPortalRepository.php:144-158; BookingPortalRepository.php:21-33) |
| Reports access on a new file | First file: approved. Later file: pending if the person has claimed their account, else not_applicable (PatientService.php:194,746-757) |
| Portal: who may edit identity? | Self, or a guardian with an active link to ANY file of that user. Identity is shared across all therapists (PatientIdentityService.php:220-231,283-291) |
| Therapist: may edit identity? | Blank fields only. All fields only with the unlock switch AND no other therapist follows the person (PatientIdentityService.php:236-266) |
| Who gets reminders? | The patient's own valid phone, else the OLDEST active guardian. One recipient only (AppointmentReminderRecipientResolver.php:21-52; AppointmentReminderRepository.php:287-296) |
| Booking limits | Per phone hash: 1 pending, `max_upcoming_per_phone` (default 2) (BookingPhoneLimits.php:13,30; create_booking_settings_table.php:36) |
| Online appointment moved to another file | Limits and strikes follow the new holder's phone (SyncBookingHolderAction.php:17-27; BookingHolderPhone.php:30-60) |

## Part 1. What exists today

### 1.1 Tables

- guardian_patients: see section 0.
- booking_requests: has `patient_id`, `phone_owner_user_id` (a hint only), and `patient_type` new/returning (create_booking_requests_table.php:52-59,127-131). There is no "for whom" or relationship column. `holder_phone_hash` and `holder_changed_at` were added in 2026_10_31_300001:23-27.
- Relationships are a code list: mother, father, legal guardian, grandparent, sibling, other (StorePhysioPatientRules.php:25-32). There is no child or spouse.

### 1.2 Services and actions

- **GuardianService.php:22-58** reuses any user found by phone. It uses PatientSearchService.php:155-173, which has no role filter and no oldest-first order. Typed guardian names are ignored when a user already exists. `existingFullName` is never shown.
- **PatientService.php:64-297** links the guardian only when a new file is created with all four guardian fields set (:203-205, :759-787). `resolveActivationPhoneForCreation` (:789) appears to be unused.
- **UnlinkPatientFromTherapistAction.php:60-63** hard-deletes the file's guardian links. Restore leaves them removed.
- **RevokeGuardianAccessAction.php:27-53**, called from LoginResponse.php:272,281-296. When the dependent first signs in, every active link to every file of that user is revoked, across all therapists, and the guardian's sessions are killed.
- **TransferGuardianPortalAccessAction.php:27-99** runs from the portal for a patient-role guardian. It sets the child's phone, revokes only this file's link and sends activation.
- **SavePatientPortalIdentityWithHandoffAction.php:41-138** handles the therapist adding a phone to a guardian-managed patient. There is a confirm. Links stay until the child claims the account.
- **Admin edit guardian** (AdminPatientRepository.php:130-160) rewrites the guardian's own user row (name and phone). It cannot swap to another person.
- **Admin remove guardian** (RemoveGuardianRelationshipAction.php:20-52) hard-deletes the link. It finds the link by id only and does not check that it belongs to the patient in the URL (AdminPatientController.php:373-383). Low risk because it is admin only.
- **Accept options** come from BookingPatientResolver.php:46-145. **Sheet rows and dialog** come from BookingRequestSheetService.php:168-310 and include needsName, needsRelationship, hints and owner fields. **Endpoint:** PhysioCalendarController.php:213-244. **Rules:** BookingRequestDecisionRules.php:17-25.
- **Changing an appointment's patient** is complete in AppointmentService.php:179-192 (case drop at :318-350, event at :281-297, then SyncBookingHolderAction). Nothing on this branch passes `updatePatient: true`.

### 1.3 Accept options (BookingPatientResolver.php:87-145)

| Situation | Choices |
|---|---|
| Returning file still reachable | Auto |
| Returning file removed | Restore old file / Create new file |
| No phone owner | Auto. Creates a new person with the typed name and **the request phone as their own phone** (:72-74,111-114) |
| Owner is staff | Create new file without a phone (:117-120) |
| Owner reaches files here | Book for <file> / Create as dependent (:126-135). **No Link to existing, even when the owner has no file of their own here** |
| Owner's or a linked dependent's file was removed | Restore / Create new |
| Owner is a patient with no file here | Link to existing / Create as dependent (:144) |

### 1.4 Screens

- **Public booking details:** DetailsScreen.tsx:354-377. Name + phone, or file number + phone. The only related text is the hint "Booking for a child? Enter the child's name." (lang/en/booking.php:118). The Filament page (origin/play:resources/views/booking/details.blade.php:39-41) is identical, so nothing was lost.
- **Accept window:** AppointmentsPage.tsx:179-183,481-489,504-522 and appointments.ts:80,98,317-325. Filament: origin/play:resources/views/filament/physio/livewire/booking-requests-sheet.blade.php:139-150,249-300, with relationship options at origin/play:app/Filament/Physio/Livewire/BookingRequestsSheet.php:417-418.
- **Physio Add patient:** Patients.tsx:56-60,486,561-605 and PhysioPatientsController.php:202-268, with link-existing at :113-150. Ported.
- **Physio patient file:** SubjectiveInfoPage.tsx:126-161,452-468 has only the handoff confirm. Main also shows a read-only "Linked guardian" card (origin/main:.../subjective/overview-body.blade.php:141-145; shared/patient-guardian-details-section.blade.php).
- **Admin:** Patients.tsx:573-576 (guardian block) and PatientDetail.tsx:141-160,219-222 (edit/remove); routes/api.php:181-182. Ported.
- **Patient portal:** HomePage.tsx, IdentitySelector.tsx, GuardianBanner.tsx, GuardianDangerZone.tsx, PhoneTransferModal.tsx; routes/api.php:481-484. Ported (patient-panel-parity-status.md:42,50).

### 1.5 What React lost

1. **The accept dialog is buttons only** (AppointmentsPage.tsx:512-521). It has no hint text, no name field (it always sends `row.accept.name`, :181), no relationship select and no note. It has no "Add :name as a patient" title and no Reject inside the dialog. `needsName` and `needsRelationship` are typed (appointments.ts:80) but never used. (verified)
2. **The sheet hints are not shown.** These are owner file / patient / account, removed and unreachable. The server sends them (BookingRequestSheetService.php:227-233), and `grep ownerPatientName resources/js/spa` finds nothing. These hints are the main protection against duplicate files. (verified)
3. **Changing an appointment's patient.** Filament passed `updatePatient: true` (origin/play:.../ManagesAppointmentBooking.php:692-706; origin/main:...:642). React only has move (PhysioCalendarController.php:160-188) and no edit modal. (verified)
4. **The read-only guardian card on the physio file**, including the warning "No phone on file for the patient or guardian". PatientProfileResource.php:62-88 sends no guardian data. (verified)

The public booking page lost nothing; it never asked who the appointment is for.

### 1.6 Why the accept window sends no relationship (HUS-169)

HUS-169 is not found anywhere: repo, docs, branches or git log (all refs). The same bug is recorded as UX-02 (online-booking-full-recon.md:47,62,1060) and as bug 2 / D2 (booking-test/report.md:62,83). The server answers 422 "Pick how the account holder is related to the patient."; the dialog shows nothing and stays open.

Cause:
- The hook type is `{ id: string; choice: string; full_name: string }` (appointments.ts:319-320).
- The modal maps to `{ id, choice, full_name: row.accept.name }` (AppointmentsPage.tsx:179-183).
- The server requires a relationship from the list (BookingPatientResolver.php:201-205) and returns the error on key `request` (PhysioCalendarController.php:239-241). No field shows that key.
- The test locks the payload `{ choice: '', full_name: 'Rima Khoury' }` (AppointmentsPage.test.tsx:417-425).

It came in with commit e808b5f10 (2026-11-01, "Move the physio appointments calendar onto the React preview.", Cursor co-author). No comment or decision drops the fields on purpose. The cause is verified; that it was an accidental omission is an inference. Side effect: CreateNew with `createNewNeedsName` cannot correct the name either.

## Part 2. Scenarios

For each: today / should / screen / who sees the file / which phone gets messages / what happens to appointments, sessions and notes / effect on another therapist.

**S1. Adult books for themselves.**
- Today: no account: Auto, own phone. Account with no file here: Link to existing works in React. Has a file: OTP on gives direct confirm; otherwise pending → Auto.
- Should: the same.
- Screen: public booking + accept.
- File and messages: the adult sees their own file (a second therapist's file is pending until they approve, if they have claimed their account). Messages go to their own phone.
- Other therapist: shares the identity only.

**S2. Parent books for a child with the parent's phone.**
- Parent has no account (the common case): the page says to type the child's name, and the accept is automatic. **The child becomes the user who owns the parent's phone** (BookingPatientResolver.php:72-74,111-114). Activation goes to the parent's phone, so the parent signs in as the child. When the parent later books for themselves, the owner is the child. The choices are "Book for <child>" or "Create as dependent", which would make the parent a dependent of the child. A second child gets "Book for <first child>" or becomes a dependent of the first child.
- Parent has an account: Link to existing is wrong (it creates the parent's file). Create as dependent is right but broken in React.
- Should: ask who the appointment is for. The parent becomes a guardian-only owner of the phone; the child is a dependent with no phone.
- Screen: public details + accept.
- File and messages: should be the parent via the link. Messages go to the parent's phone either way.
- Other therapist: a wrongly owned phone follows the child everywhere.

**S3. Adult books for an elderly parent or spouse.**
- Today: the same mechanics as S2. The relationship list describes a guardian's role, so the booker must pick "other (son)" or "other (wife)" through the note (:207-227). Create as dependent is broken in React anyway.
- Should: the same "someone else" path, plus `child` and `spouse` in the list. The adult dependent must be able to take over their own access (S13).

**S4. Two adults share one phone, both independent.**
- Today: only one of them can own the phone. The second adult's choices are "Book for <first adult>" (wrong file) or Create as dependent. The dependent choice gives the first adult portal access to the second adult's medical file: a privacy breach. Physio Add patient refuses the duplicate phone unless the guardian switch is on (PhysioPatientsController.php:218-229). Only staff phones get a "create without phone" choice.
- Should: add a "Separate person, no phone" choice. The catch is that reminders need a users.phone or a guardian, so this person gets no WhatsApp (D3).
- Screen: accept, Add patient.

**S5. Two parents for one child.**
- Today: the schema allows it, but no screen adds a second guardian. Add patient takes one guardian; admin can only edit or remove. If the second parent books with their own phone, they get their own file or a duplicate child user. Reminders and booking-holder use only the oldest guardian (AppointmentReminderRepository.php:293-294; BookingHolderPhone.php:48-60).
- Should: an "Add guardian" action for the therapist and admin.
- Screen: physio guardian card, admin detail, accept.
- Other therapist: a link on A's file gives nothing at B.

**S6. Guardian who is also a patient, and guardian who is not.**
- Also a patient here: "Book for <parent>" or "Book for <child>" both work (dependent creation is broken in React). The identity selector shows both. Reminders for both go to one phone. Booking limits are shared by the family (1 pending, 2 upcoming).
- Guardian-only (GuardianService.php:40-51): when they book for themselves, the phone reaches only the child's file. **Link to existing is missing** (:126-135). Likely results: the parent's appointment in the child's file, or the parent created as a dependent of themselves. Workaround: physio Add patient → search → link (PhysioPatientsController.php:113-150), then accept.
- Should: offer Link to existing when `ownerIsPatientHere` is false.

**S7. Patient picks the wrong choice on the booking page.** The page only has new vs returning.
- Wrong file number: neutral no-match, then "Continue as new" (CreateBookingRequestAction.php:258-266).
- "New" when they already have a file: pending. The "already has a file" hint is hidden in React, so a duplicate is likely.
- The parent's file number used for a child (with the child's name typed): with OTP on, it books directly into the parent's file with no therapist review. It cannot be fixed in React (lost change-patient).
- Should: show the hints, restore change-patient, and add the for-whom question.

**S8. Therapist marks an independent person as dependent.**
- Today: impossible after creation, in React or Filament.
- Should: Add guardian, with a masked-name confirm when the phone already has an account. If the person has claimed their account, require their portal approval or an admin (D5).
- Effect: the guardian sees this file only, but can edit the shared identity that every therapist sees.

**S9. Therapist marks a dependent as independent.**
- Today: the therapist adds the dependent's own phone and confirms the handoff (SubjectiveInfoPage.tsx:452-468). The phone is saved and activation is sent (SavePatientPortalIdentityWithHandoffAction.php:58-96). Reminders switch to the new phone immediately. The guardian keeps access until the child signs in. Then all links at all therapists are revoked (LoginResponse.php:272). There is no therapist "Remove guardian" and no path without a phone.
- Should: keep this path, and add Remove guardian with a warning when no phone is left. Appointments, sessions and notes are unchanged.

**S10. Wrong guardian chosen.**
- In the accept window the guardian is always the phone owner.
- In Add patient, a mistyped phone that belongs to another user silently links that stranger. Typed names are ignored (GuardianService.php:27-35). There is no role filter (PatientSearchService.php:155-173), so a staff phone could become a guardian. Verified in code; what portal access a staff guardian gets is unverified.
- The current fix is admin "Edit guardian", which rewrites the wrong person's own name and login phone (AdminPatientRepository.php:140-147). The only safe fix is admin Remove + re-link. The therapist has no fix.
- Should: a masked-name confirm at creation, and a "Change guardian" action (soft revoke + new link) that never edits the old user.

**S11. "Link to existing" puts a child's appointment in the parent's file.**
- Today: the file is created for the owner and the typed name is ignored (:76). Cases opened from that appointment become the parent's.
- React workaround: delete the appointment (the request link becomes null), add the child, rebook by hand (the online source and manage link are lost), then unlink the wrong parent file (it counts toward the plan limit until then).
- Should: the choice text says the typed name is ignored, and change-patient is restored. Cases and sessions do not move with the appointment; block the move when there is a session (D7).

**S12. Two files for the same person.**
- Within one therapist it is impossible. Two user rows for one human happen easily (S2, S5, S15, Add patient without search). There is no merge tool; identity, file, cases, documents and login are all split.
- Should (v1): change-patient, unlink the duplicate, and an admin duplicate report. Real merge later (D8).

**S13. Dependent gets their own phone, or turns 18.**
- Own phone: the S9 path, or the guardian's portal Transfer. Transfer revokes only that one file's link at once; links at other therapists stay until the child signs in.
- Turns 18 with no phone: nothing happens. There is no DOB rule, and DOB is optional (PhysioPatientsController.php:207).
- Should: no automatic cut-off; at most a notice (D9).

**S14. Returning booking with phone + file number (no OTP) for a dependent.**
- Today: the guardian's phone + the child's file number match through the active link (ReturningPatientMatcher.php:43-52; spec edge 50, online-booking-spec.md:718). OTP off → pending → Auto. OTP on → direct (CreateBookingRequestAction.php:322-325). After the child claims, it is a no-match and a new request, which risks a duplicate.
- Should: fine as is. Note that the family shares the per-phone limits.
- `otp_enabled` defaults to true (config/booking.php:40), but the older recon says "off by default". The production value is unverified.

**S15. Same family with two therapists.**
- Today: the child is a dependent at A. At B the parent's phone reaches no file, so the choices are Link to existing (the parent's file at B) or Create as dependent (a second child user). The parent's portal then shows two children. Privacy rules forbid revealing A's child to B (online-booking-spec.md:558).
- Cross-therapist effects today: the identity is shared and editable by the guardian or patient for all therapists; the child claiming the account revokes the guardian at all therapists; unlink at A deletes only A's links; B's file starts as not_applicable or pending for portal reports.
- Should: in Create as dependent, reuse the guardian's existing dependent on an exact normalized name match (D4).

**Scenarios added:**
- **A1. Phone with no account, child booked:** the child owns the phone, with no therapist choice at all. This is the root cause of most bad states.
- **A2. Guardian-only parent booking for themselves:** Link to existing is missing.
- **A3. Family limits:** one pending and two upcoming per phone for everyone booked on it (D10).
- **A4. Unlink then restore:** unlink hard-deletes the links (UnlinkPatientFromTherapistAction.php:60-63), so a restored dependent has no phone and no guardian, and gets no reminders and no portal. The dependent branch of `removedFileForPhone` (ReturningPatientMatcher.php:131-160) can therefore never match. Verified by reading; the admin unlink path was not traced.
- **A5. Booking relationships cannot be edited by admin:** "other (aunt)" is stored (BookingPatientResolver.php:227), but admin edit validates against the fixed list (AdminPatientRules.php:132-139), so the note is lost on any edit.
- **A6. Last guardian removed:** reminders stop silently, and React physio shows no warning.
- **A7. Adult dependent without a phone** can never end the carer's access; only an admin can.
- **A8. Admin remove-guardian** does not check that the link id belongs to the patient in the URL.
- **A9. Portal booking by a guardian** lists own + dependent files and confirms directly. It works.

## Part 3. Proposal

**3.1 Public booking page.**
- New patients only: "Who is this appointment for? Me / Someone else".
- "Someone else" asks for their name, the booker's own name, and the relationship (parent, legal guardian, grandparent, sibling, child, spouse, other).
- Store on booking_requests as a hint, never as authorization: `booked_for`, `booker_name` (encrypted, purged with the rest), `booker_relationship`. All nullable. Old rows behave as today.

**3.2 Accept window.**
- First restore Filament parity: hint, name, relationship (map `legal guardian`), note, title, in-dialog Reject, sheet hints, and show the 422 message.
- Then:
  - No owner + "someone else": a new choice "Add as dependent of the caller". It creates the caller as a guardian-only owner of the phone and the patient as a dependent with no phone. Keep "patient's own number" as an alternative.
  - Owner reaches files here: add Link to existing when the owner has no file of their own here.
  - Every situation where the owner is a patient: add "Separate person, no phone".
  - Preselect from `booked_for` when it is set.
  - The Link to existing text says the typed name is ignored.

**3.3 Therapist fixes.** These act on the therapist's own file only.
1. Change patient on an appointment (backend ready).
2. Add guardian, with a masked-name confirm.
3. Change guardian: soft revoke the old link + a new link. Never edits the old user.
4. Remove guardian: soft revoke with a reason. Also move admin removal to soft revoke.
5. Make independent: the existing phone handoff, plus "without a phone", which revokes the links on this file (adult by DOB, or an explicit confirm).
6. A read-only guardian card on the physio file.

**3.4 Blocking rules.**
- R1. Guardians must be patient-role accounts; refuse therapist and admin accounts in GuardianService too.
- R2. Never link silently: confirm with the masked name.
- R3. No self-guardian and no cycles; one level only.
- R4. Adding a guardian to someone who has claimed their account needs their approval or an admin.
- R5. Block change-patient when the appointment has a session or is completed.
- R6. Confirm when removing the last contact ("no reminders and no portal").
- R7. A therapist's guardian action touches only their own file's link.
- R8. Re-check choices under the lock (already done).
- R9. Admin guardian routes check that the link belongs to the patient in the URL.

**3.5 Database changes.** All additive; no existing row is changed.
- booking_requests: `booked_for varchar(10) null` (check self/other), `booker_name text null` (encrypted), `booker_relationship varchar(30) null`.
- guardian_patients: the soft-revoke columns already exist. Optionally add `created_by_user_id` (D11).
- Relationships are code; existing "other (x)" values stay, and the admin edit must accept a stored value unchanged.
- `patients.contact_phone` only if D3 picks a contact phone (not recommended).

**3.6 Tests.**

Pest:
- Accept a dependent with relationship + note through the API; a missing relationship gives 422 on `request`.
- The resolver offers link_existing in the "files" situation only when the owner has no file of their own.
- No-owner + `booked_for=other` creates the guardian-only owner + a dependent; null behaves exactly as today.
- "Separate person, no phone".
- Change-patient: the case is dropped, the holder is synced, and it is refused with a session.
- Add / change / remove guardian: soft revoke, audit, 403 on another therapist's file, staff phone refused, claimed patient needs approval.
- Admin remove with a mismatched patient gives 404.

Vitest:
- The dialog fields and payload (extend AppointmentsPage.test.tsx:417-425).
- The sheet hints.
- The details-step "someone else" fields.
- The physio guardian card and its actions.

**3.7 Build order.**
1. Accept dialog parity: fixes HUS-169 / UX-02. Frontend only.
2. Sheet hints parity. Frontend only.
3. Physio guardian card: resource field + card.
4. Link to existing in the "files" situation.
5. Change patient on an appointment + R5.
6. Guardian add / change / remove with soft revoke; R1-R3, R6, R7, R9.
7. Masked-name guardian lookup and staff refusal in Add patient (physio + admin).
8. "Separate person, no phone".
9. Public "who is this for" (migration, form, sheet, preselect, new dependent choice).
10. Add child and spouse to the relationships (en/ar) and fix the admin edit.
11. Later: reuse an existing dependent across therapists, a duplicate report, an adult notice.

Steps 1-3 need no decisions.

## Decisions (with my recommendation)

- **D1.** Ask "Me / Someone else" on the public page? **Yes**, for new patients, stored as a hint.
- **D2.** Add child and spouse to the relationships? **Yes.**
- **D3.** Two independent adults on one phone? **"Separate person, no phone"**, with no WhatsApp; no contact phone in v1.
- **D4.** Reuse the guardian's existing dependent at a second therapist when the name matches exactly? **Yes, exact normalized match only.**
- **D5.** Add a guardian to someone who has claimed their account? **Needs the patient's portal approval, or an admin.**
- **D6.** Reminders with two guardians? **Keep one** (the oldest), and show who receives them.
- **D7.** Change patient on a completed appointment, or one with a session? **Block it.**
- **D8.** Merge duplicate people? **Not now.** Change-patient + unlink + an admin duplicate report.
- **D9.** Turning 18? **No automatic cut-off**; at most a notice.
- **D10.** Family booking limits? **Keep per phone**, but let the therapist raise `max_upcoming_per_phone`.
- **D11.** Who may change guardians? **Therapist on their own file, admin anywhere.** Record the actor and always soft revoke.
- **D12.** Should the child's claim revoke the guardian at every therapist? **Keep it**, and say so in the handoff text.
- **D13.** Is HUS-169 = UX-02 / booking-test bug 2? Please confirm; the ID is not in the repo.
