# Behaviour records — Phase 0

Written for: whoever implements Phase 7 and has to show that a redesigned page still does what the old one did.

One record per page rated **High** complexity in the plan's inventory (20 pages). The fields follow the plan's template. Each file reference is `file:line` at audit time (2026-11-06).

## How to read these

- **Verified by a test** means a characterisation test pins the requests, payloads and rules listed under *Behaviour confirmed by the test*. Run it before and after the redesign; it must pass unchanged.
- **Extracted from code** means the lists were pulled from the source by script and have **not** been pinned by a test yet. They show what to look for, not that it was checked. For these pages, Phase 7 starts by reading the whole file and adding the tests (the plan's step 3).
- Reads and writes show the URL as written in the page (`:name` replaces `${encodeURIComponent(name)}`). Request params and payload keys are in the cited lines.
- *Conditional UI* lists the flags the page branches on, with counts. Every one of them must keep gating the same controls.

---

## Admin · Therapist details

**Route:** `/admin-dashboard/therapist-details` · **Source:** [TherapistDetails.tsx](../../../resources/js/spa/pages/admin/TherapistDetails.tsx) (+ `therapists.ts`)

**Status:** ✅ Verified by a test — [TherapistDetails.test.tsx](../../../resources/js/spa/pages/admin/TherapistDetails.test.tsx)

- **URL params and hash:** `therapist_id` (TherapistDetails.tsx:67)
- **Reads (endpoint):** `${BASE}/options` (therapists.ts:168), `${therapistUrl(id)}/subscriptions` (therapists.ts:188), `${therapistUrl(id)}/quota` (therapists.ts:195), `${therapistUrl(id)}/activity` (therapists.ts:202)
- **Writes (endpoint):** `PATCH ${therapistUrl(id)}/active` (therapists.ts:232), `POST ${therapistUrl(id)}/activation` (therapists.ts:250), `POST ${therapistUrl(id)}/export` (therapists.ts:259), `POST ${therapistUrl(id)}/subscriptions` (therapists.ts:269), `POST ${therapistUrl(id)}/subscription-days` (therapists.ts:278), `POST ${therapistUrl(id)}/referral-gift` (therapists.ts:287), `POST ${therapistUrl(id)}/quota` (therapists.ts:296), `DELETE ${therapistUrl(id)}/quota/:limitId` (therapists.ts:305)
- **Hooks from `lib/api`:** `useTherapist` (TherapistDetails.tsx:72), `useSetTherapistActive` (TherapistDetails.tsx:83), `useResendTherapistActivation` (TherapistDetails.tsx:85), `useStartTherapistExport` (TherapistDetails.tsx:87), `useTherapistSubscriptions` (TherapistDetails.tsx:214), `useTherapistQuota` (TherapistDetails.tsx:299), `useRemoveQuotaIncrease` (TherapistDetails.tsx:300), `useTherapistActivity` (TherapistDetails.tsx:376), `useTherapistFormOptions` (TherapistDetails.tsx:441), `useUpdateTherapist` (TherapistDetails.tsx:442) … and 7 more
- **Filters, sort, pagination:** previous/next footer
- **Modals and drawers:** `export-clinician-data (modal)` (TherapistDetails.tsx:165), `remove-quota-increase (ConfirmModal)` (TherapistDetails.tsx:354), `edit-clinician-modal (FormModal)` (TherapistDetails.tsx:452), `assign-tier-modal (FormModal)` (TherapistDetails.tsx:512), `add-sub-days (FormModal)` (TherapistDetails.tsx:551), `referral-gift (FormModal)` (TherapistDetails.tsx:568), `add-quota (FormModal)` (TherapistDetails.tsx:581)
- **Conditional UI:** `can_resend_activation`×2 (first TherapistDetails.tsx:112), `locked`×7 (first TherapistDetails.tsx:167)
- **DOM hooks (ids, data-*):** _none found_
- **Keyboard:** _none found_

**Behaviour confirmed by the test, and facts found while writing it:**

- Only the profile query runs on load; the subscription, quota and activity queries start when their tab opens.
- The active switch sends `PATCH /active` with the new state; export is blocked while its status is pending or generating.
- Plan durations in the assign dialog come from the chosen plan; the payload always adds `include_discount: '0'`.

---

## Admin · Patients

**Route:** `/admin-dashboard/patients` · **Source:** [Patients.tsx](../../../resources/js/spa/pages/admin/Patients.tsx)

**Status:** ⚠️ Extracted from code, not yet pinned by a test.

- **URL params and hash:** _none found_
- **Reads (endpoint):** `/admin/patients` (Patients.tsx:74), `/admin/patients/:id/deletion` (Patients.tsx:89), `/admin/patients/therapists` (Patients.tsx:358)
- **Writes (endpoint):** `POST /admin/patients/:id/unlink` (Patients.tsx:95), `DELETE /admin/patients/:id` (Patients.tsx:101), `POST /admin/patients/search` (Patients.tsx:362), `POST /admin/patients` (Patients.tsx:368)
- **Hooks from `lib/api`:** _none found_
- **Filters, sort, pagination:** previous/next footer
- **Modals and drawers:** `unlink-patient (modal)` (Patients.tsx:298), `hard-delete-patient (modal)` (Patients.tsx:316), `add-patient (modal)` (Patients.tsx:384)
- **Conditional UI:** `closed`×4 (first Patients.tsx:52), `requires_guardian_ack`×3 (first Patients.tsx:89), `can_log_in_to_the_portal`×1 (first Patients.tsx:211), `locked`×3 (first Patients.tsx:300), `canSubmit`×2 (first Patients.tsx:378)
- **DOM hooks (ids, data-*):** `#add-phone` (Patients.tsx:398), `#add-first` (Patients.tsx:399), `#add-last` (Patients.tsx:400), `#add-dob` (Patients.tsx:401), `#add-email` (Patients.tsx:402), `#add-gender` (Patients.tsx:403), `#add-therapist` (Patients.tsx:409)
- **Keyboard:** _none found_

---

## Admin · Analytics

**Route:** `/admin-dashboard/analytics` · **Source:** [Analytics.tsx](../../../resources/js/spa/pages/admin/Analytics.tsx)

**Status:** ✅ Verified by a test — [Analytics.test.tsx](../../../resources/js/spa/pages/admin/Analytics.test.tsx)

- **URL params and hash:** _none found_
- **Reads (endpoint):** `/admin/analytics` (Analytics.tsx:227), `/admin/analytics/sections/${key}` (Analytics.tsx:235), `/admin/analytics/therapists` (Analytics.tsx:258)
- **Writes (endpoint):** `POST /admin-dashboard/exports/analytics (queued export)` (Analytics.tsx:272)
- **Hooks from `lib/api`:** `useActiveSection` (Analytics.tsx:174)
- **Filters, sort, pagination:** _no server paging found_ (see page for filters and sort)
- **Modals and drawers:** _none found_
- **Conditional UI:** `canExpand`×2 (first Analytics.tsx:712)
- **DOM hooks (ids, data-*):** `#aa-overview` (Analytics.tsx:358), `#aa-overview-title` (Analytics.tsx:360), `data-card` (Analytics.tsx:391), `#aa-revenue` (Analytics.tsx:412), `#aa-revenue-title` (Analytics.tsx:415), `#aa-growth` (Analytics.tsx:533), `#aa-growth-title` (Analytics.tsx:535), `#aa-engagement` (Analytics.tsx:572), `#aa-engagement-title` (Analytics.tsx:574), `#aa-sessions` (Analytics.tsx:645), `#aa-sessions-title` (Analytics.tsx:647), `#aa-channels` (Analytics.tsx:671) … and 3 more
- **Keyboard:** _none found_

**Behaviour confirmed by the test, and facts found while writing it:**

- Metadata first (`GET /admin/analytics`), then each listed section (`/sections/:key`), up to four at a time, all aborted when the filters change.
- A preset period applies immediately; plan, therapist and compare wait for Apply. The export uses different key names (`plan_id`, `therapist_id`, compare as '1'/'0').
- The old `adminAnalyticsRuntime.js` lookups are gone from the page; `data-card` and section ids remain in the markup.

---

## Admin · Blog post form

**Route:** `/admin-dashboard/blog-posts/create · /blog-posts/:postId/edit` · **Source:** [BlogPostForm.tsx](../../../resources/js/spa/pages/admin/BlogPostForm.tsx)

**Status:** ⚠️ Extracted from code, not yet pinned by a test.

- **URL params and hash:** _none found_
- **Reads (endpoint):** `/admin/blog-posts/:postId` (BlogPostForm.tsx:109), `/admin/blog-posts` (BlogPostForm.tsx:114)
- **Writes (endpoint):** `POST /admin/blog-posts/:postId/unpublish` (BlogPostForm.tsx:206), `DELETE /admin/blog-posts/:postId` (BlogPostForm.tsx:215), `POST /admin/blog-posts/import` (BlogPostForm.tsx:223)
- **Hooks from `lib/api`:** _none found_
- **Filters, sort, pagination:** _no server paging found_ (see page for filters and sort)
- **Modals and drawers:** `post-confirm (ConfirmModal)` (BlogPostForm.tsx:460), `post-import (FormModal)` (BlogPostForm.tsx:471)
- **Conditional UI:** `arabic_enabled`×1 (first BlogPostForm.tsx:387), `locked`×2 (first BlogPostForm.tsx:460)
- **DOM hooks (ids, data-*):** `#post-checklist-title` (BlogPostForm.tsx:305), `#post-publish-hint` (BlogPostForm.tsx:324), `#post-title` (BlogPostForm.tsx:336), `#post-alt` (BlogPostForm.tsx:355), `#post-body` (BlogPostForm.tsx:362), `#post-slug` (BlogPostForm.tsx:383), `#post-locale` (BlogPostForm.tsx:388), `#post-excerpt` (BlogPostForm.tsx:395), `#post-summary` (BlogPostForm.tsx:398), `#post-meta-title` (BlogPostForm.tsx:429), `#post-meta-description` (BlogPostForm.tsx:432), `#post-noindex` (BlogPostForm.tsx:441) … and 3 more
- **Keyboard:** `form submit (Enter in a field submits)` (BlogPostForm.tsx:289)

---

## Physio · Patients

**Route:** `/physio-dashboard/patients` · **Source:** [Patients.tsx](../../../resources/js/spa/pages/physio/Patients.tsx)

**Status:** ✅ Verified by a test — [Patients.test.tsx](../../../resources/js/spa/pages/physio/Patients.test.tsx)

- **URL params and hash:** `q` (Patients.tsx:117), `case` (Patients.tsx:118), `account` (Patients.tsx:119), `practice` (Patients.tsx:120)
- **Reads (endpoint):** `/physio/patients` (Patients.tsx:133)
- **Writes (endpoint):** `POST /physio/patients/:id/pin` (Patients.tsx:158), `POST /physio/patients/pins` (Patients.tsx:164), `POST /physio/patients/search` (Patients.tsx:170)
- **Hooks from `lib/api`:** _none found_
- **Filters, sort, pagination:** cursor paging, previous/next footer
- **Modals and drawers:** `ap (modal)` (Patients.tsx:471)
- **Conditional UI:** `is_pinned`×10 (first Patients.tsx:46), `closed`×3 (first Patients.tsx:286), `locked`×1 (first Patients.tsx:473)
- **DOM hooks (ids, data-*):** _none found_
- **Keyboard:** `Enter/keyboard handler` (Patients.tsx:335)

**Behaviour confirmed by the test, and facts found while writing it:**

- Apply and Clear are disabled while the list is fetching (`disabled={list.isFetching}`), and Clear returns to a cached query key, so it makes no new request.
- The list renders twice (table for `md:`, row list for phones) and the Pin button in the phone list sits inside the row's own button: invalid nesting, one real defect found while testing.
- Filter state lives in the URL (`q`, `case`, `account`, `practice`); the cursor and page number live only in memory, so a reload returns to page 1.
- Pinning is blocked on the client when `pinned_count >= pin_limit` and the row is not pinned; the limit comes from the server (`stats.pin_limit`).

---

## Physio · Patient profile

**Route:** `/physio-dashboard/patients/profile` · **Source:** [PatientProfilePage.tsx](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.tsx)

**Status:** ✅ Verified by a test — [PatientProfilePage.test.tsx](../../../resources/js/spa/pages/physio/patients/PatientProfilePage.test.tsx)

- **URL params and hash:** `patient_id` (PatientProfilePage.tsx:113), `hash #section-cases` (PatientProfilePage.tsx:149)
- **Reads (endpoint):** `/physio/patients/:patientId/profile` (PatientProfilePage.tsx:117), `/physio/patients/:patientId/documents` (PatientProfilePage.tsx:562), `/physio/patients/:patientId/documents/${file.kind}/:id/url` (PatientProfilePage.tsx:636), `/physio/patients/:patientId/appointments` (PatientProfilePage.tsx:716)
- **Writes (endpoint):** `POST /physio/patients/:patientId/cases` (PatientProfilePage.tsx:160), `PUT /physio/patients/:patientId/cases/:id` (PatientProfilePage.tsx:162), `PUT /physio/patients/:patientId/reminders` (PatientProfilePage.tsx:179), `POST /physio/patients/:patientId/unlink` (PatientProfilePage.tsx:189), `POST /physio/patients/:patientId/activation` (PatientProfilePage.tsx:206), `POST /physio/patients/:patientId/documents` (PatientProfilePage.tsx:572), `DELETE /physio/patients/:patientId/documents/${file.kind}/:id` (PatientProfilePage.tsx:581), `POST /physio-dashboard/exports/patient-record (queued export)` (PatientProfilePage.tsx:693), `POST /physio/patients/:patientId/appointments` (PatientProfilePage.tsx:722)
- **Hooks from `lib/api`:** _none found_
- **Filters, sort, pagination:** DataTable pagination prop
- **Modals and drawers:** `reminders (FormModal)` (PatientProfilePage.tsx:455), `delete-patient (ConfirmModal)` (PatientProfilePage.tsx:459), `unlink-blocked (ConfirmModal)` (PatientProfilePage.tsx:464), `activation (ConfirmModal)` (PatientProfilePage.tsx:468), `global-documents (FormModal)` (PatientProfilePage.tsx:591), `global-documents-delete (ConfirmModal)` (PatientProfilePage.tsx:658), `export-record-modal (FormModal)` (PatientProfilePage.tsx:689), `booking (FormModal)` (PatientProfilePage.tsx:733)
- **Conditional UI:** `closed`×6 (first PatientProfilePage.tsx:58), `reminders_enabled`×5 (first PatientProfilePage.tsx:67), `reminders_locked_by`×3 (first PatientProfilePage.tsx:68), `can_remove`×2 (first PatientProfilePage.tsx:69), `can_send`×2 (first PatientProfilePage.tsx:70), `can_resend`×4 (first PatientProfilePage.tsx:70), `locked`×8 (first PatientProfilePage.tsx:455), `can_delete`×1 (first PatientProfilePage.tsx:644)
- **DOM hooks (ids, data-*):** `#section-cases` (PatientProfilePage.tsx:402)
- **Keyboard:** `form submit (Enter in a field submits)` (PatientProfilePage.tsx:495)

**Behaviour confirmed by the test, and facts found while writing it:**

- Case search is client-side only (no request) and pages in tens; the `#section-cases` hash scrolls to the cases card once the profile loads.
- Removing a patient needs the word DELETE typed (any case: `.toUpperCase()`), and a 422 with `reasons` swaps the dialog for a list of blockers. Success does a full page load (`window.location.assign`), not a router navigation.
- The case form posts as `{ caseForm: {...} }`, and 422 field errors come back keyed `caseForm.title` etc.
- `DetailHeader` wraps `meta` in a `<p>` and this page passes a `<div>`: invalid nesting (React warns in the console).

---

## Physio · Medical history

**Route:** `/physio-dashboard/patients/medical-history` · **Source:** [MedicalHistoryPage.tsx](../../../resources/js/spa/pages/physio/patients/MedicalHistoryPage.tsx)

**Status:** ⚠️ Extracted from code, not yet pinned by a test.

- **URL params and hash:** `patient_id` (MedicalHistoryPage.tsx:170)
- **Reads (endpoint):** `/physio/patients/:patientId/medical-history` (MedicalHistoryPage.tsx:175), `${base}/:id/url` (MedicalHistoryPage.tsx:427)
- **Writes (endpoint):** `PUT ${base}/:id` (MedicalHistoryPage.tsx:259), `DELETE ${base}/:id` (MedicalHistoryPage.tsx:268)
- **Hooks from `lib/api`:** _none found_
- **Filters, sort, pagination:** _no server paging found_ (see page for filters and sort)
- **Modals and drawers:** `history-documents-upload (FormModal)` (MedicalHistoryPage.tsx:503), `history-documents-edit (FormModal)` (MedicalHistoryPage.tsx:525), `history-documents-delete (ConfirmModal)` (MedicalHistoryPage.tsx:546)
- **Conditional UI:** _none found_
- **DOM hooks (ids, data-*):** _none found_
- **Keyboard:** _none found_

---

## Physio · Subjective info (intake)

**Route:** `/physio-dashboard/patients/subjective-info` · **Source:** [SubjectiveInfoPage.tsx](../../../resources/js/spa/pages/physio/patients/SubjectiveInfoPage.tsx)

**Status:** ⚠️ Extracted from code, not yet pinned by a test.

- **URL params and hash:** `patient_id` (SubjectiveInfoPage.tsx:96)
- **Reads (endpoint):** `/physio/patients/:patientId/subjective` (SubjectiveInfoPage.tsx:101)
- **Writes (endpoint):** `POST /physio/patients/:patientId/reports-access/resend` (SubjectiveInfoPage.tsx:104)
- **Hooks from `lib/api`:** _none found_
- **Filters, sort, pagination:** _no server paging found_ (see page for filters and sort)
- **Modals and drawers:** _none found_
- **Conditional UI:** `can_resend`×2 (first SubjectiveInfoPage.tsx:40), `lockedDob`×2 (first SubjectiveInfoPage.tsx:86), `requires_handoff_confirmation`×2 (first SubjectiveInfoPage.tsx:137), `locked`×1 (first SubjectiveInfoPage.tsx:391)
- **DOM hooks (ids, data-*):** `#pi-first-name` (SubjectiveInfoPage.tsx:254), `#pi-last-name` (SubjectiveInfoPage.tsx:255), `#pi-middle-name` (SubjectiveInfoPage.tsx:256), `#pi-nationality` (SubjectiveInfoPage.tsx:257), `#pi-gender` (SubjectiveInfoPage.tsx:264), `#pi-blood-type` (SubjectiveInfoPage.tsx:275), `#pi-dob` (SubjectiveInfoPage.tsx:297), `#pi-email` (SubjectiveInfoPage.tsx:304), `#pi-phone` (SubjectiveInfoPage.tsx:305), `#pi-address` (SubjectiveInfoPage.tsx:312), `#pi-emer-name` (SubjectiveInfoPage.tsx:324), `#pi-emer-relation` (SubjectiveInfoPage.tsx:325) … and 14 more
- **Keyboard:** `form submit (Enter in a field submits)` (SubjectiveInfoPage.tsx:247)

---

## Physio · Appointments chain (visits)

**Route:** `/physio-dashboard/patients/appointments` · **Source:** [AppointmentsChainPage.tsx](../../../resources/js/spa/pages/physio/patients/AppointmentsChainPage.tsx)

**Status:** ⚠️ Extracted from code, not yet pinned by a test.

- **URL params and hash:** `patient_id` (AppointmentsChainPage.tsx:147)
- **Reads (endpoint):** `/physio/patients/:patientId/appointments` (AppointmentsChainPage.tsx:160)
- **Writes (endpoint):** `POST /physio/patients/:patientId/appointments` (AppointmentsChainPage.tsx:172), `DELETE /physio/patients/:patientId/appointments/:id` (AppointmentsChainPage.tsx:184)
- **Hooks from `lib/api`:** _none found_
- **Filters, sort, pagination:** _no server paging found_ (see page for filters and sort)
- **Modals and drawers:** `patient-booking-appointment (modal)` (AppointmentsChainPage.tsx:394), `appointment-detail (modal)` (AppointmentsChainPage.tsx:493), `patient-chain-appointment-delete (modal)` (AppointmentsChainPage.tsx:533)
- **Conditional UI:** `reminders_enabled`×4 (first AppointmentsChainPage.tsx:55), `requires_clinic_location`×2 (first AppointmentsChainPage.tsx:89), `locked`×2 (first AppointmentsChainPage.tsx:396)
- **DOM hooks (ids, data-*):** `#chain-filter-calendar` (AppointmentsChainPage.tsx:271), `#chain-legend-panel` (AppointmentsChainPage.tsx:302)
- **Keyboard:** `form submit (Enter in a field submits)` (AppointmentsChainPage.tsx:400)

---

## Physio · Case

**Route:** `/physio-dashboard/patients/case` · **Source:** [CaseDetailPage.tsx](../../../resources/js/spa/pages/physio/patients/CaseDetailPage.tsx) (+ `CaseBriefExtras.tsx`)

**Status:** ✅ Verified by a test — [CaseDetailPage.test.tsx](../../../resources/js/spa/pages/physio/patients/CaseDetailPage.test.tsx)

- **URL params and hash:** `patient_id` (CaseDetailPage.tsx:108), `case_id` (CaseDetailPage.tsx:109), `session_id` (CaseDetailPage.tsx:110)
- **Reads (endpoint):** `/physio/patients/:patientId/cases/:caseId` (CaseDetailPage.tsx:137), `/physio/patients/:patientId/cases/:caseId/sessions/:sessionId` (CaseDetailPage.tsx:142), `/physio/patients/:patientId/cases/:caseId/brief` (CaseDetailPage.tsx:147), `/physio/exercises?active_status=active` (CaseDetailPage.tsx:152), `${basePath(patientId, caseId)}/diff` (CaseBriefExtras.tsx:44), `${base}/history/:openId` (CaseBriefExtras.tsx:89)
- **Writes (endpoint):** `POST /physio-dashboard/exports/case-report (queued export)` (CaseDetailPage.tsx:211), `POST /physio-dashboard/exports/exercise-program (queued export)` (CaseDetailPage.tsx:217), `POST <case>/reopen` (CaseDetailPage.tsx:371), `POST <case>/sessions` (CaseDetailPage.tsx:617), `PUT <case>/info` (CaseDetailPage.tsx:655), `PUT <case>/notes` (CaseDetailPage.tsx:660), `PUT <case>/referral` (CaseDetailPage.tsx:675), `PUT <case>/activities` (CaseDetailPage.tsx:696), `PUT <case>/discharge` (CaseDetailPage.tsx:700), `PUT <case>/pain-map` (CaseDetailPage.tsx:723), `PUT <case>/sessions/:sessionId/treatment` (CaseDetailPage.tsx:735), `POST <case>/sessions/:sessionId/exercises` (CaseDetailPage.tsx:751), `POST <case>/sessions/:sessionId/payment` (CaseDetailPage.tsx:767), `POST <case>/close` (CaseDetailPage.tsx:792) … and 3 more
- **Hooks from `lib/api`:** _none found_
- **Filters, sort, pagination:** _no server paging found_ (see page for filters and sort)
- **Modals and drawers:** `add-session (FormModal)` (CaseDetailPage.tsx:606), `edit-case (FormModal)` (CaseDetailPage.tsx:622), `referral (FormModal)` (CaseDetailPage.tsx:661), `activities (FormModal)` (CaseDetailPage.tsx:679), `pain-map (FormModal)` (CaseDetailPage.tsx:702), `treatment (FormModal)` (CaseDetailPage.tsx:729), `add-exercise (FormModal)` (CaseDetailPage.tsx:740), `session-payment (FormModal)` (CaseDetailPage.tsx:756), `assign-template (FormModal)` (CaseDetailPage.tsx:772), `close-case (FormModal)` (CaseDetailPage.tsx:786), `delete-case (FormModal)` (CaseDetailPage.tsx:797), `delete-session (ConfirmModal)` (CaseDetailPage.tsx:801), `case-brief (FormModal)` (CaseDetailPage.tsx:806), `program-pdf-confirm (ConfirmModal)` (CaseDetailPage.tsx:837), `case-brief-history-remove (ConfirmModal)` (CaseBriefExtras.tsx:145)
- **Conditional UI:** `closed`×22 (first CaseDetailPage.tsx:47), `brief_enabled`×2 (first CaseDetailPage.tsx:71), `can_generate`×2 (first CaseDetailPage.tsx:94), `locked`×16 (first CaseDetailPage.tsx:606), `not_enabled`×1 (first CaseDetailPage.tsx:806), `canDelete`×2 (first CaseBriefExtras.tsx:18), `can_delete`×1 (first CaseBriefExtras.tsx:108)
- **DOM hooks (ids, data-*):** `#session-date` (CaseDetailPage.tsx:609), `#session-duration` (CaseDetailPage.tsx:612), `#referral-by` (CaseDetailPage.tsx:664), `#referral-date` (CaseDetailPage.tsx:667), `#referral-note` (CaseDetailPage.tsx:670), `#act-personal` (CaseDetailPage.tsx:682), `#act-work` (CaseDetailPage.tsx:685), `#act-leisure` (CaseDetailPage.tsx:688), `#act-devices` (CaseDetailPage.tsx:691), `#session-treatment` (CaseDetailPage.tsx:731), `#select-exercise` (CaseDetailPage.tsx:743), `#payment-amount` (CaseDetailPage.tsx:759) … and 3 more
- **Keyboard:** _none found_

**Behaviour confirmed by the test, and facts found while writing it:**

- Every write goes through one mutation (`mutate.mutate({method, path, body})`); payload keys are prefixed per form (`sessionForm_*`, `caseEdit_*`, `closeCaseForm_end_date`, `paymentForm`, `exerciseForm_exercise_id`).
- Deleting a case or session sends `{ confirm: 'DELETE' }` and the button is enabled only for exactly `DELETE` (case-sensitive here, unlike the patient profile).
- A new session sets `?session_id=` and switches to the Sessions tab; clicking the selected session card clears it again.
- A closed case disables Add session and hides every edit; the only way back is Reopen case.

---

## Physio · Appointments (calendar)

**Route:** `/physio-dashboard/appointments` · **Source:** [AppointmentsPage.tsx](../../../resources/js/spa/pages/physio/AppointmentsPage.tsx)

**Status:** ✅ Verified by a test — [AppointmentsPage.test.tsx](../../../resources/js/spa/pages/physio/AppointmentsPage.test.tsx)

- **URL params and hash:** `date` (AppointmentsPage.tsx:151), `booking_requests` (AppointmentsPage.tsx:163)
- **Reads (endpoint):** `/physio/calendar/patients` (AppointmentsPage.tsx:176), `/physio/booking-requests` (AppointmentsPage.tsx:183), `/physio/calendar` (AppointmentsPage.tsx:445)
- **Writes (endpoint):** `POST /physio/calendar/appointments` (AppointmentsPage.tsx:231), `DELETE /physio/calendar/appointments/:id` (AppointmentsPage.tsx:254), `POST /physio/calendar/appointments/:id/status` (AppointmentsPage.tsx:265), `POST /physio/booking-requests/:id/reset-strikes` (AppointmentsPage.tsx:277), `POST /physio/booking-requests/:id/accept` (AppointmentsPage.tsx:286), `POST /physio/booking-requests/reject` (AppointmentsPage.tsx:300), `POST /physio/calendar/view` (AppointmentsPage.tsx:319)
- **Hooks from `lib/api`:** _none found_
- **Filters, sort, pagination:** _no server paging found_ (see page for filters and sort)
- **Modals and drawers:** `appointment-booking (FormModal)` (AppointmentsPage.tsx:483), `appointment-detail (modal)` (AppointmentsPage.tsx:541), `Drawer` (AppointmentsPage.tsx:579), `brs-accept (FormModal)` (AppointmentsPage.tsx:606), `brs-reject (FormModal)` (AppointmentsPage.tsx:619), `appointment-capacity (ConfirmModal)` (AppointmentsPage.tsx:627), `appointment-delete (ConfirmModal)` (AppointmentsPage.tsx:629)
- **Conditional UI:** `canRevertToScheduled`×2 (first AppointmentsPage.tsx:44), `remindersEnabled`×1 (first AppointmentsPage.tsx:48), `booking_enabled`×4 (first AppointmentsPage.tsx:64), `requires_clinic_location`×1 (first AppointmentsPage.tsx:67), `canAccept`×2 (first AppointmentsPage.tsx:88), `locked`×3 (first AppointmentsPage.tsx:483)
- **DOM hooks (ids, data-*):** `#appointment-status-filter` (AppointmentsPage.tsx:406), `#appointment-location-filter` (AppointmentsPage.tsx:414), `#appointment-source-filter` (AppointmentsPage.tsx:422), `#appointments-calendar` (AppointmentsPage.tsx:434), `#reject-reason` (AppointmentsPage.tsx:621)
- **Keyboard:** `form submit (Enter in a field submits)` (AppointmentsPage.tsx:485)

**Behaviour confirmed by the test, and facts found while writing it:**

- Month/Week/Day, AM/PM, location and appointment type are segmented controls (radio items with `aria-checked`) since Phase 1; before, the view tabs showed no selected state. Choosing the already-selected view or period sends nothing.
- The feed is requested by FullCalendar with `start`, `end` and the four filters; status changes call the status endpoint with `{status}` and reload the feed.
- A save or move over capacity returns `needs_confirm`; the page then asks 'Save this time?' and repeats the request with `confirm_capacity: true`.
- The booking-requests drawer opens from `?booking_requests=1` and only loads when booking is enabled.

---

## Physio · Exercises

**Route:** `/physio-dashboard/exercises` · **Source:** [Exercises.tsx](../../../resources/js/spa/pages/physio/Exercises.tsx) (+ `ExerciseForm.tsx`)

**Status:** ⚠️ Extracted from code, not yet pinned by a test.

- **URL params and hash:** _none found_
- **Reads (endpoint):** `/physio/exercises` (Exercises.tsx:118), `/physio/exercises/:editId` (Exercises.tsx:122)
- **Writes (endpoint):** `PUT /physio/exercises/:id` (Exercises.tsx:161), `POST /physio/exercises` (Exercises.tsx:165), `POST /physio/exercises/:id/pin` (Exercises.tsx:187), `POST /physio/exercises/:id/active` (Exercises.tsx:196), `POST /physio/exercises/active` (Exercises.tsx:197), `POST /physio/exercises/active/preview` (Exercises.tsx:215), `POST /physio/exercises/active/filter` (Exercises.tsx:222)
- **Hooks from `lib/api`:** _none found_
- **Filters, sort, pagination:** page state
- **Modals and drawers:** `library-bulk-confirm (ConfirmModal)` (Exercises.tsx:536), `create-library-form (modal)` (Exercises.tsx:571), `edit-library-settings (modal)` (Exercises.tsx:589)
- **Conditional UI:** `can_edit`×5 (first Exercises.tsx:35), `can_pin`×3 (first Exercises.tsx:36), `can_toggle_active`×6 (first Exercises.tsx:37), `is_pinned`×7 (first Exercises.tsx:38), `locked`×2 (first Exercises.tsx:538)
- **DOM hooks (ids, data-*):** _none found_
- **Keyboard:** `form submit (Enter in a field submits)` (ExerciseForm.tsx:53)

---

## Physio · Template editor

**Route:** `/physio-dashboard/templates/create` · **Source:** [TemplateEditorPage.tsx](../../../resources/js/spa/pages/physio/TemplateEditorPage.tsx) (+ `TemplateResponsesPanel.tsx`)

**Status:** ⚠️ Extracted from code, not yet pinned by a test.

- **URL params and hash:** `template_id` (TemplateEditorPage.tsx:62)
- **Reads (endpoint):** `/physio/templates/editor${query}` (TemplateEditorPage.tsx:68), `${base}/:entryId` (TemplateResponsesPanel.tsx:87)
- **Writes (endpoint):** `POST /physio/templates/editor` (TemplateEditorPage.tsx:95)
- **Hooks from `lib/api`:** _none found_
- **Filters, sort, pagination:** _no server paging found_ (see page for filters and sort)
- **Modals and drawers:** _none found_
- **Conditional UI:** `can_save_draft`×2 (first TemplateEditorPage.tsx:42), `locked_field_ids`×3 (first TemplateEditorPage.tsx:51), `locked`×2 (first TemplateEditorPage.tsx:121)
- **DOM hooks (ids, data-*):** `#tpl-name` (TemplateEditorPage.tsx:169), `#tpl-desc` (TemplateEditorPage.tsx:171)
- **Keyboard:** _none found_

---

## Physio · Subscription

**Route:** `/physio-dashboard/subscription` · **Source:** [Subscription.tsx](../../../resources/js/spa/pages/physio/Subscription.tsx)

**Status:** ⚠️ Extracted from code, not yet pinned by a test.

- **URL params and hash:** _none found_
- **Reads (endpoint):** `/physio/subscription` (Subscription.tsx:160), `/physio/subscription/history` (Subscription.tsx:164)
- **Writes (endpoint):** `POST /physio/subscription` (Subscription.tsx:170), `POST /physio/subscription/cancel` (Subscription.tsx:185)
- **Hooks from `lib/api`:** _none found_
- **Filters, sort, pagination:** numbered pages
- **Modals and drawers:** `change-plan (FormModal)` (Subscription.tsx:387), `subscribe (modal)` (Subscription.tsx:449), `cancel-subscription (modal)` (Subscription.tsx:488), `subscribe-thank-you (ConfirmModal)` (Subscription.tsx:508), `validity-note (ConfirmModal)` (Subscription.tsx:525)
- **Conditional UI:** `can_cancel_subscription`×2 (first Subscription.tsx:66), `plans_purchase_enabled`×4 (first Subscription.tsx:81), `subscribe_locked`×4 (first Subscription.tsx:82), `locked`×2 (first Subscription.tsx:451)
- **DOM hooks (ids, data-*):** _none found_
- **Keyboard:** _none found_

---

## Physio · Settings › Booking

**Route:** `/physio-dashboard/settings?section=booking` · **Source:** [BookingTab.tsx](../../../resources/js/spa/pages/physio/settings/BookingTab.tsx) (+ `Settings.tsx`)

**Status:** ⚠️ Extracted from code, not yet pinned by a test.

- **URL params and hash:** `section` (Settings.tsx:55)
- **Reads (endpoint):** `/physio/settings/booking` (BookingTab.tsx:47), `/physio/settings` (Settings.tsx:24)
- **Writes (endpoint):** `PUT /physio/settings/booking` (BookingTab.tsx:63), `POST /physio/settings/booking/link/reset` (BookingTab.tsx:71), `POST /physio/settings/booking/blocks` (BookingTab.tsx:84), `POST /physio/settings/booking/blocks/preview` (BookingTab.tsx:93), `POST /physio/settings/booking/blocks/reject-all` (BookingTab.tsx:104), `DELETE /physio/settings/booking/blocks/${id}` (BookingTab.tsx:114)
- **Hooks from `lib/api`:** _none found_
- **Filters, sort, pagination:** _no server paging found_ (see page for filters and sort)
- **Modals and drawers:** `booking-reset (ConfirmModal)` (BookingTab.tsx:219), `booking-block-remove (ConfirmModal)` (BookingTab.tsx:222), `booking-block (FormModal)` (BookingTab.tsx:234)
- **Conditional UI:** `locked`×2 (first BookingTab.tsx:224), `closed`×2 (first BookingTab.tsx:315), `reminders_enabled`×1 (first Settings.tsx:82), `booking_enabled`×1 (first Settings.tsx:85), `library_enabled`×1 (first Settings.tsx:87)
- **DOM hooks (ids, data-*):** `#block-kind` (BookingTab.tsx:242), `#block-location` (BookingTab.tsx:249), `#block-start` (BookingTab.tsx:255), `#block-from` (BookingTab.tsx:259), `#block-end` (BookingTab.tsx:264), `#block-until` (BookingTab.tsx:269), `#block-label` (BookingTab.tsx:273), `data-tab` (Settings.tsx:71)
- **Keyboard:** `form submit (Enter in a field submits)` (BookingTab.tsx:235)

---

## Patient · Case

**Route:** `/patient-dashboard/case/:encryptedInjuryId` · **Source:** [CaseDetailPage.tsx](../../../resources/js/spa/pages/patient/CaseDetailPage.tsx)

**Status:** ⚠️ Extracted from code, not yet pinned by a test.

- **URL params and hash:** _none found_
- **Reads (endpoint):** `/patient/cases/:encryptedInj` (CaseDetailPage.tsx:270)
- **Writes (endpoint):** _none found_
- **Hooks from `lib/api`:** `useLayoutEffect` (CaseDetailPage.tsx:304)
- **Filters, sort, pagination:** _no server paging found_ (see page for filters and sort)
- **Modals and drawers:** `patient-session-exercises (modal)` (CaseDetailPage.tsx:476)
- **Conditional UI:** `closed`×2 (first CaseDetailPage.tsx:58)
- **DOM hooks (ids, data-*):** _none found_
- **Keyboard:** _none found_

---

## Patient · Book appointment

**Route:** `/patient-dashboard/book-appointment` · **Source:** [BookAppointmentPage.tsx](../../../resources/js/spa/pages/patient/BookAppointmentPage.tsx)

**Status:** ⚠️ Extracted from code, not yet pinned by a test.

- **URL params and hash:** _none found_
- **Reads (endpoint):** `/patient/booking/options` (BookAppointmentPage.tsx:85), `/patient/booking/days` (BookAppointmentPage.tsx:125), `/patient/booking/slots` (BookAppointmentPage.tsx:137), `/patient/booking/mine` (BookAppointmentPage.tsx:146)
- **Writes (endpoint):** `POST /patient/booking` (BookAppointmentPage.tsx:165)
- **Hooks from `lib/api`:** _none found_
- **Filters, sort, pagination:** _no server paging found_ (see page for filters and sort)
- **Modals and drawers:** `patient-booking-cancel (ConfirmModal)` (BookAppointmentPage.tsx:404)
- **Conditional UI:** `canCancelRequest`×2 (first BookAppointmentPage.tsx:72), `canCancelAppointment`×2 (first BookAppointmentPage.tsx:73), `locked`×1 (first BookAppointmentPage.tsx:406)
- **DOM hooks (ids, data-*):** _none found_
- **Keyboard:** _none found_

---

## Patient · Profile

**Route:** `/patient-dashboard/profile` · **Source:** [ProfilePage.tsx](../../../resources/js/spa/pages/patient/ProfilePage.tsx)

**Status:** ⚠️ Extracted from code, not yet pinned by a test.

- **URL params and hash:** _none found_
- **Reads (endpoint):** `/patient/profile` (ProfilePage.tsx:140)
- **Writes (endpoint):** `PUT /patient/profile/:id` (ProfilePage.tsx:178), `PUT /me/password` (ProfilePage.tsx:214), `PUT /patient/profile/:id/reminders` (ProfilePage.tsx:243), `POST /patient/profile/:id/transfer-access` (ProfilePage.tsx:266)
- **Hooks from `lib/api`:** _none found_
- **Filters, sort, pagination:** _no server paging found_ (see page for filters and sort)
- **Modals and drawers:** `phone-transfer-modal (ConfirmModal)` (ProfilePage.tsx:497)
- **Conditional UI:** `remindersEnabled`×3 (first ProfilePage.tsx:66), `canEndGuardianAccess`×2 (first ProfilePage.tsx:91), `locked`×1 (first ProfilePage.tsx:499)
- **DOM hooks (ids, data-*):** `#profile-identity-body` (ProfilePage.tsx:351), `#profile-first-name` (ProfilePage.tsx:354), `#profile-last-name` (ProfilePage.tsx:364), `#profile-middle-name` (ProfilePage.tsx:374), `#profile-dob` (ProfilePage.tsx:384), `#profile-gender` (ProfilePage.tsx:387), `#profile-phone` (ProfilePage.tsx:394), `#profile-email` (ProfilePage.tsx:405), `#profile-nationality` (ProfilePage.tsx:408), `#profile-blood-type` (ProfilePage.tsx:411), `#profile-address` (ProfilePage.tsx:421), `#profile-password-body` (ProfilePage.tsx:442) … and 4 more
- **Keyboard:** `form submit (Enter in a field submits)` (ProfilePage.tsx:352)

---

## Shared · Notifications

**Route:** `/{admin,physio,patient}-dashboard/notifications` · **Source:** [NotificationsPage.tsx](../../../resources/js/spa/pages/shared/NotificationsPage.tsx) (+ `BroadcastModal.tsx`)

**Status:** ⚠️ Extracted from code, not yet pinned by a test.

- **URL params and hash:** _none found_
- **Reads (endpoint):** `/me/notifications` (NotificationsPage.tsx:132), `/admin/notifications/broadcast` (BroadcastModal.tsx:58), `/admin/notifications/broadcast/users` (BroadcastModal.tsx:81)
- **Writes (endpoint):** `POST /me/notifications/read` (NotificationsPage.tsx:181), `POST /me/notifications/read-all` (NotificationsPage.tsx:191), `DELETE /me/notifications` (NotificationsPage.tsx:202), `POST /admin/notifications/broadcast/preview` (BroadcastModal.tsx:68), `POST /admin/notifications/broadcast` (BroadcastModal.tsx:90)
- **Hooks from `lib/api`:** `useClickOutside` (NotificationsPage.tsx:113), `useEscapeKey` (NotificationsPage.tsx:114)
- **Filters, sort, pagination:** previous/next footer
- **Modals and drawers:** `notifications-mark-all-read (modal)` (NotificationsPage.tsx:406), `notifications-bulk-delete (modal)` (NotificationsPage.tsx:422), `notifications-detail (modal)` (NotificationsPage.tsx:440), `spa-broadcast (modal)` (BroadcastModal.tsx:179), `spa-broadcast-confirm (modal)` (BroadcastModal.tsx:301)
- **Conditional UI:** `locked`×7 (first NotificationsPage.tsx:408)
- **DOM hooks (ids, data-*):** `#notifications-filters-panel` (NotificationsPage.tsx:296), `#notifications-custom-from` (NotificationsPage.tsx:320), `#notifications-custom-to` (NotificationsPage.tsx:323), `#notifications-select-all` (NotificationsPage.tsx:370), `#spa-broadcast-plan` (BroadcastModal.tsx:202), `#spa-broadcast-user-search` (BroadcastModal.tsx:239), `#spa-broadcast-title` (BroadcastModal.tsx:273), `#spa-broadcast-message` (BroadcastModal.tsx:276)
- **Keyboard:** `Enter/keyboard handler` (NotificationsPage.tsx:492)

---

## Auth · Login

**Route:** `/login` · **Source:** [LoginPage.tsx](../../../resources/js/spa/pages/auth/LoginPage.tsx) (+ `login.ts`)

**Status:** ⚠️ Extracted from code, not yet pinned by a test.

- **URL params and hash:** _none found_
- **Reads (endpoint):** _none found_
- **Writes (endpoint):** _none found_
- **Hooks from `lib/api`:** _none found_
- **Filters, sort, pagination:** _no server paging found_ (see page for filters and sort)
- **Modals and drawers:** _none found_
- **Conditional UI:** `turnstileEnabled`×6 (first LoginPage.tsx:91)
- **DOM hooks (ids, data-*):** `data-turnstile-state` (LoginPage.tsx:305), `#loginForm` (LoginPage.tsx:305), `#email` (LoginPage.tsx:306), `#password` (LoginPage.tsx:322), `#passwordToggle` (LoginPage.tsx:342), `data-sitekey` (LoginPage.tsx:358), `#turnstile-status` (LoginPage.tsx:360), `#loginBtn` (LoginPage.tsx:367)
- **Keyboard:** `form submit (Enter in a field submits)` (LoginPage.tsx:305)
