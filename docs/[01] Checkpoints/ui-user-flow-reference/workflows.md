# Cross-feature workflows

These sequences span more than one page. Each step is what the code does today. Places the scan could not finish are marked **Unverified**.

## 1. Admin provisions a therapist, the therapist activates, then subscribes

1. Admin → People → Therapists → **Add therapist**. `CreateTherapistAction`. If password is left blank, success copy says an activation link goes out by WhatsApp.
2. Therapist opens `/activate/{token}` and sets a password (`ActivateAccountAction`). Success returns to `/login`.
3. Login lands on `/physio-dashboard`, or on `/physio-dashboard/subscription` when the guard says the account is locked out.
4. If plan purchase is enabled (`AdminSettingService::isPlansPurchaseEnabled`), the therapist confirms a plan and duration. `TherapistSelfSubscriptionService::subscribe` may redirect to a Whish `collectUrl`. Whish browser return hits `/whish/redirect/success|failure`. The subscription page reads `session('whish_flash')`. Who writes that flash was not re-read in this pass (**Unverified writer**).
5. Admin can also assign a plan, extra days, or a referral gift from therapist details without the therapist checking out. A gift the therapist has not acknowledged opens `PhysioReferralGiftModal` on the next physio page.

Permissions: admin `create` on `TherapistProfile`; therapist `subscribe` on `Subscription` is false while `SubscriptionRenewalGate::isLocked` (a paid plan is still running).

## 2. Therapist adds a patient, opens a case, logs a session

1. Clinical → Patients → **Add patient**. Search runs first (`PatientSearchService`). **Add** on an existing user calls `CreatePatientAction` with link authorization. **Create new patient** is only offered after a not-found search (or via direct-create / “none of these”).
2. Success redirects to `/physio-dashboard/patients/profile?patient_id={encrypted}`.
3. Profile → **New case** → `CreateCaseAction`. Status is forced to active. The list edit and the case page can later set on hold or closed.
4. Case detail → **Add session** → `SessionService::createForCase`. Closed cases refuse this.
5. On the session panel the therapist can edit the session, write treatment, add exercises, assign a session template, and record a USD session fee (`RecordSessionPaymentAction`). The fee is stored as a finance transaction and shows up in My Income and on the patient portal as a paid/unpaid flag (display only for the patient).
6. **Download PDF** on the exercise program calls `ExportExerciseProgramAction`. If a dose is missing, a confirm modal runs first.

Tenant: `patients.therapist_id` must be the acting therapist, and the injury must belong to that patient and therapist.

## 3. Clinical record the patient can later see

1. Creating the patient does not by itself open the portal. Portal access is a reports-access status on the patient relationship.
2. Admin patient detail can **send activation** (`ManagesPatientPortalActivation`). The therapist subjective overview can resend a reports-access request (button label **Unverified**).
3. Patient sets a password via `/activate/{token}` or is already able to log in with phone.
4. First patient login claims the portal account and promotes “not applicable” reports access (`LoginResponse`). Errors there are swallowed.
5. Patient home lists relationships that are not `Declined`. **Pending** rows offer **Approve** and **Decline** for 7 days (`AutoDeclineStalePendingReportsAccessAction::STALE_AFTER_DAYS`). Approve reveals the therapist card and case links. Decline removes the row from this home list, so the patient cannot undo it here.
6. Approved therapist → case. Session **View report** / **Download PDF** require approved access. **Download case report** is rendered only when the injury status is not `active`. An inline case-PDF route exists and is not linked from the Blade.

## 4. Closing a case

1. Case menu → **Close Case** → end date required, on or after the injury date → `InjuryService::updateCase` with status `closed`.
2. While closed, the UI blocks: new sessions, session edits, exercise add/edit/remove, case document upload/delete, pain map edits, case-field edits, template assign/remove, and case delete. Default message: “This case is closed. Reopen the case to make changes.”
3. **Reopen Case** sets status back to active and clears the end date. It does not use the closed-case write guard.
4. Patient portal then shows the case under closed injuries and enables the case PDF download.

Patient-level medical history, subjective profile, and patient documents are not closed-case guarded. They stay editable after every case is closed.

## 5. Removing a patient

| Actor | Action | Blocked when |
|---|---|---|
| Physio, profile menu **Remove from list** | Type `DELETE` → `UnlinkPatientFromTherapistAction` | Clinical data exists, or the portal account is claimed. A blocked modal explains why. No hard delete in the physio UI. |
| Admin, patients list **Unlink** | Type `DELETE` → `AdminPatientService::unlinkPatientRelationship` | Same clinical-data or claimed-account block. |
| Admin, **Delete permanently** | Type `DELETE`, plus a guardian acknowledgement when required → `hardDeletePatient` | Failures toast **Cannot delete patient**. |

Unlink does not delete the user. The patient can still be found by another therapist’s add-patient search and linked again (`authorize('link')`).

## 6. Exercise from library to session to public share page

1. Physio creates a custom exercise (`CreateExerciseAction`) or uses a default library row (viewable when active; not deletable).
2. Session → **Add Exercise** picks an assignable exercise (`GuardsAssignableExercise`) and stores sets, reps, and the other dose fields.
3. Program PDF can include a public “play animation” URL. That URL is `/e/{token}` with no login (`ShowSharedExerciseAction`). The token is the credential.

Admin can create exercises attributed to “me” (forced default) or to a therapist (forced not default), import the external catalog, or delete an exercise that is not linked to a workout session (`ExerciseCannotBeDeleted`).

## 7. Template from design to filled answer

1. Admin can create a system or therapist-owned template (SurveyJS body, Pattern A chrome) on `/admin-dashboard/templates`.
2. Physio designs a custom template at `/physio-dashboard/templates/create`. System templates are read-only for the therapist (“Shared templates are managed by the clinic…”). The therapist can hide or unhide a system template for themselves.
3. On an open case, **Assign template** calls `FormEntryService::assignToCase` or `assignToSession`. **Fill** saves through `FormEntryAnswerSaveQueue` (per field, not one rules bag). Answered questions can be deactivated, not deleted, and their wording/type locks.
4. Therapist responses are readable on the designer’s Responses tab.

Physio template list has no duplicate action and no assign action. Assignment only exists on the case or session.

## 8. Money

1. Session fee (workflow 2) and My Income → **add transaction** both create `Transaction` rows for that therapist.
2. Display currency (USD or LBP) is a profile preference (`UpdateTherapistCurrencyAction`). Session fees are still entered and stored in USD.
3. Income PDF export queues `PhysioExportType::IncomeStatementPdf` when document exports are enabled for the plan.
4. Admin Billing lists payments. The only write found is **Save amount** (`UpdatePaymentAmountAction`). No refund or status change on that page.
5. Company expenses are a separate admin ledger (categories, payee, amount, paid date). They do not post into a therapist’s income statement.

## 9. AI case brief

1. Admin grants a therapist a request limit at AI Brief Limits (`CreateCaseAgentBriefLimitAction`, max 500, not below 1, and not below usage already consumed).
2. On the case, `CaseAgentBriefSheet::start()` queues `QueueCaseAgentBriefAction` when the case is open, the feature is enabled, and the limit is not exhausted. Closed cases toast “This case is closed.”
3. The sheet can show English and Arabic, history, and a diff (`CompareCaseAgentBriefAction`).
4. Admin AI Usage is read-only reporting of those requests.

## 10. Exports and notifications

Physio and admin exports are HTTP POSTs that queue a file, then notify the user. The notification inbox’s export-ready rows expose a download URL (`ExportReadyDownloadGate`) instead of the detail modal. A second export of the same kind while one is `pending` or `generating` warns and does not start another (`PhysioExportAlreadyInProgressException`; therapist data export shows **Export in progress…**).

Admin **Broadcast** queues `BroadcastNotificationAction` to all users, all therapists, therapists on a plan, all patients, or specific users. Patients and therapists only have the inbox, not the broadcast composer.

## 11. Daily briefing (physio)

After the referral gift and expiry notice are out of the way, `PhysioDailyBriefing` auto-opens once per day on desktop (`DailyBriefingSeenStore`). It links to today’s appointments, follow-up cases, patients, notifications, analytics, and income. It is not in the lockout allowlist, so a locked therapist does not get it on the subscription page.
