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

**Status:** ✅ Verified by [MedicalHistoryPage.test.tsx](../../../resources/js/spa/pages/physio/patients/MedicalHistoryPage.test.tsx) (11 tests). Redesigned in [Batch 7G](#batch-7g-detail--physio-patient-record).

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

**Status:** ✅ Verified by [SubjectiveInfoPage.test.tsx](../../../resources/js/spa/pages/physio/patients/SubjectiveInfoPage.test.tsx) (11 tests). Redesigned in [Batch 7G](#batch-7g-detail--physio-patient-record).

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

**Status:** ✅ Verified by [AppointmentsChainPage.test.tsx](../../../resources/js/spa/pages/physio/patients/AppointmentsChainPage.test.tsx) (11 tests). Redesigned in [Batch 7G](#batch-7g-detail--physio-patient-record).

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

---

# Phase 6 pilots

The five pages redesigned first, one per template. Each was pinned by a test **before** it was changed, then redesigned with the same tests; the lines under *Changed by the redesign* are the only differences, and each is intended. Phase 7 pages follow the same pattern.

## Pilot (List) · Admin · Leads

**Route:** `/admin-dashboard/leads` · **Source:** [Leads.tsx](../../../resources/js/spa/pages/admin/Leads.tsx) · **Status:** ✅ Verified by [Leads.test.tsx](../../../resources/js/spa/pages/admin/Leads.test.tsx) (12 tests)

- **Reads:** `GET /admin/leads` with `search`, `status`, `source`, `overdue` (0 or 1) and `page`.
- **Writes:** `POST /admin/leads`, `PUT /admin/leads/:id`, `DELETE /admin/leads/:id`. The body is `name`, `phone`, `status`, and `source`, `follow_up_date`, `notes` as `null` when empty.
- **Filters, sort, pagination:** search, status, source, overdue-only; page number with previous / next and a "showing x–y of z" summary. A new filter returns to page one.
- **Modals:** `create-lead-modal` and `edit-lead-modal` (`FormModal`), `delete-lead-modal` (`ConfirmModal`). Delete always asks first.
- **Conditional UI:** different empty copy for no leads and for no matches; "Add your first lead" only when nothing is filtered. The create form takes the phone through `PhoneCountryInput` (sent on blur); the edit form uses a plain tel box with an E.164 pattern.
- **DOM hooks:** `#leads-overdue`, the three dialog ids.
- **Keyboard:** Enter in the search box searches at once (covered by the `FilterBar` tests, not by a Leads test).
- **Changed by the redesign:**
  - Filters apply at once (decision 2): the Apply button is gone and search waits for a pause in typing. One Clear shows only when something is set, and it also drops unsent typed text.
  - Delete moved into the row's ⋯ menu; Edit is the one inline action. The confirmation is unchanged.
  - Rows stay on screen, dimmed, while a new filter or page loads (the hook keeps the previous data). Before, they vanished.
  - The totals are a one-line summary; the identity cell, a phone list layout and form sections were added.

## Pilot (Detail) · Admin · Patient detail

**Route:** `/admin-dashboard/patient-detail?patient=<id>` (`&edit=identity` opens the form) · **Source:** [PatientDetail.tsx](../../../resources/js/spa/pages/admin/PatientDetail.tsx) · **Status:** ✅ Verified by [PatientDetail.test.tsx](../../../resources/js/spa/pages/admin/PatientDetail.test.tsx) (17 tests)

- **Reads:** `GET /admin/patients/:id`.
- **Writes:** `PATCH …/active` `{is_active}`; `POST …/activation` `{phone}`; `PUT /admin/patients/:id` (identity, with `password` and `password_confirmation` empty unless typed); `PUT …/guardians/:id`; `DELETE …/guardians/:id`.
- **Modals:** `edit-guardian` (`FormModal`), `remove-guardian` (`ConfirmModal`, asks first).
- **Conditional UI:** the activation button only when `portal.can_send`; the therapist is a link only when it has an id; no id in the URL shows "Patient not found" and asks nothing.
- **DOM hooks:** **`#linked-clinicians`**: the patients list links to it ("+N more"), so it must stay.
- **Changed by the redesign:**
  - A back link to the patients list; a skeleton while loading instead of an empty page with a "?" avatar.
  - Guardians are a list; Edit is the inline action and Remove is in the ⋯ menu (still confirmed).
  - The identity form is grouped into Identity, Contact and Password; the password fields use `PasswordInput`.

## Pilot (Form page) · Admin · Blog category form

**Route:** `/admin-dashboard/blog-categories/create` and `/:categoryId/edit` · **Source:** `BlogCategoryFormPage` in [BlogCategories.tsx](../../../resources/js/spa/pages/admin/BlogCategories.tsx) · **Status:** ✅ Verified by [BlogCategoryForm.test.tsx](../../../resources/js/spa/pages/admin/BlogCategoryForm.test.tsx) (14 tests)

- **Reads:** create asks `GET /admin/blog-categories` (for whether the blog is bilingual); edit asks `GET /admin/blog-categories/:id`.
- **Writes:** `POST /admin/blog-categories` or `PUT …/:id` with `name_en`, `name_ar`, `description_en`, `description_ar`, `is_active`, `sort_order`. On success, back to the list.
- **Conditional UI:** the Arabic name is required only when the blog is bilingual. The browser's validity check stops a save while a required field is empty.
- **Keyboard:** Enter in a field submits the form (it is a real `<form>`; no test covers the key).
- **Changed by the redesign:**
  - A back link; three visible sections (Names, Descriptions, Settings) in place of fields hidden behind "More options".
  - Save and Cancel are one sticky bar tied to the form. Cancel is a button that navigates, not a link.
  - A form skeleton while the record loads.

## Pilot (Settings) · Admin · System settings

**Route:** `/admin-dashboard/settings` · **Source:** [SystemSettings.tsx](../../../resources/js/spa/pages/admin/SystemSettings.tsx) · **Status:** ✅ Verified by [SystemSettings.test.tsx](../../../resources/js/spa/pages/admin/SystemSettings.test.tsx) (15 tests)

- **Reads:** `GET /admin/settings`.
- **Writes (each behind its own confirmation):** `PUT …/general` `{formGeneral}`, `…/notifications` `{formNotifications}`, `…/profile` `{formProfile}`, `…/activation-limits` `{formActivationLimits}`, `…/password` `{formPassword}`, and `POST …/database-backup`. Each save answers the stored values, which replace the form.
- **Modals:** a shared "Save changes?" confirmation naming the section, "Change password?", and "Download database backup?".
- **Conditional UI:** payment reminders and verification updates are disabled ("Coming soon"); only expiry reminders can change. A form the browser rejects never reaches the confirmation. The password fields stay `required`, at least 8 characters, `new-password`.
- **Changed by the redesign:**
  - One column of sections instead of two columns of cramped three-column sections, each with a short description; the password form is its own section.
  - The password fields have real labels (they had none) and a show button each; the page's own copy of that control was deleted.
  - A form skeleton while the settings load.

## Pilot (Overview) · Physio · Dashboard

**Route:** `/physio-dashboard` · **Source:** [DashboardPage.tsx](../../../resources/js/spa/pages/physio/DashboardPage.tsx) · **Status:** ✅ Verified by [DashboardPage.test.tsx](../../../resources/js/spa/pages/physio/DashboardPage.test.tsx) (12 tests)

- **Reads:** `GET /physio/dashboard` (greeting, three stats, today's schedule, follow-ups, recent patients).
- **Conditional UI:** "View all" on the schedule and on recent patients only when the server says there are more; "done for today" and "no appointments today" are different messages; a follow-up with no session shows "Never"; each follow-up links to its case with both ids encoded.
- **Changed by the redesign:**
  - The captions under the numbers are muted hints, not coloured "changes".
  - "View all" sits beside the card title. Each recent patient has a named "View: <name>" action instead of a repeated "View".
  - The three cards show quiet placeholders while loading instead of staying blank.

## Batch 7A (List) · Admin simple lists

Nine lists moved onto the List template. Each was pinned by tests on the unchanged page first, and the same tests pass after. Writes, payloads, confirmations and routes did not change on any page. Sources are in `resources/js/spa/pages/admin/`. The test counts below are the tests added for that page.

| Page | Tests | What the page does (kept) | Changed by the redesign |
|---|---|---|---|
| **Storage** | 6 | Search, page, per-therapist usage, link to the therapist | Search applies after a pause, no Clear button before; usage is a real progress bar (it was a hand-drawn bar with inline styles); View is a named icon action; totals are one summary line, with the "above 80%" and "above 95%" notes in the labels |
| **System errors** | 10 | Search, paging, details dialog, delete with confirmation, "Clear all" with confirmation, the page follows the page the server says it is on | View is the inline action and Delete is in the ⋯ menu; the rows stay (dimmed) while a new page loads, and the "follow the server's page" rule ignores that old data |
| **Blog posts** | 10 | Status, language (only when Arabic is on) and category filters; Edit, View on site (not for a draft) and Preview links | Edit is the inline action, the two outside links are in the ⋯ menu and still open in a new tab; "View blog" is a real link styled as a button (it was a button inside a link); the Language and Category filters no longer vanish while the list reloads; a Clear button |
| **Blog categories (list)** | 8 | Search, active switch, Up / Down order buttons (hidden while searching), delete with the "used by N posts" warning | Edit inline, Delete in the ⋯ menu; no other change. The form page is unchanged (see the pilot record) |
| **AI brief limits** | 9 | Status and search filters, add access (default limit prefilled), edit limit (lowest = requests used), switch on / off with confirmation | **Filters apply at once** (there was an Apply button); one Clear; the count is a summary line; Edit inline, Activate / Deactivate in the ⋯ menu |
| **Billing** | 8 | Search, status, plan and order filters that return to page one, edit amount (sent as typed), link to the therapist only when there is one | Filters apply at once; the four stat cards and the count line are one summary line; the amount is plain text with "Edit amount" as the inline action; the invoice has its own column; the therapist name and email show in full (the server cut them) |
| **Contact submissions** | 9 | Search, enquiry type, date presets and custom range, details dialog (opening marks it viewed), delete with confirmation, CSV export with the current filters | Filters apply at once; the date range is the shared `DateRangeFilter`: a wrong range now keeps Apply off and says why, where it used to show an error toast after pressing Apply; View details is a named icon action |
| **Admins** | 10 | Page in the address, create (phone in international form, names capitalised on leaving the field), edit (empty password keeps the current one), delete always disabled | Edit inline, the disabled Delete sits in the ⋯ menu with its "not available yet" reason; the forms use `FormSection` and `PasswordInput` (labelled show / hide) |
| **Company expenses** | 16 | Category and date filters, record / edit / delete expense, inactive category stays selectable on an expense that uses it, category manager (add, rename, deactivate, reactivate) | **Filters apply at once**; the date range is `DateRangeFilter`; a custom range filters only once both dates are set; the expense form is a titled section with a full-width description; Edit inline, Delete in the ⋯ menu |

**Not covered by a test (stated, not hidden).** Picking a calendar date through the popover (the create expense form and a custom date range) is not driven in jsdom; `DateRangeFilter` has its own test for Apply and ordering, and edit starts from a saved date. Nobody has looked at these pages in a browser.

## Batch 7B (List) · Admin complex lists

All four lists are done. Admin Exercises is the shared page used by both the admin and physio panels, so it was migrated with physio Exercises in 7E (see Batch 7E). Tests were written on the unchanged pages first; writes, payloads, confirmations and routes did not change.

| Page | Tests | What the page does (kept) | Changed by the redesign |
|---|---|---|---|
| **Therapists** | 10 (1 already existed) | Search, account status, plan and ending filters; the active switch (PATCH `is_active`); copy email; delete with confirmation naming the therapist; add therapist dialog; links with the id encoded | **Filters apply at once** (there was an Apply button); the three filter selects now have names (they had none); the three stat cards are one summary line (the 30-day note stays in the label); "Add therapist" moved to the page header; View inline, Delete in the ⋯ menu; the name is a link inside the identity cell. The active switch and the copy button stay in their cells |
| **Patients** | 11 | Search plus therapist search, case and account status filters; patient, therapist and "+N more" links (the last one to `#linked-clinicians`); no actions for a person with no relationship left; unlink and permanent delete, each blocked until DELETE is typed, the delete listing what goes and asking a guardian to acknowledge; export with the current filters; add patient search step | **Filters apply at once**, the therapist box after a pause; four stat cards are one summary line; View inline, then Edit, Unlink and Delete account in the ⋯ menu (the two destructive ones last, each still behind its typed confirmation); the add-patient dialog is two titled sections |
| **System activity** | 10 | Search, panel, actor, action-type, entity and date filters; cursor paging with running row numbers ("Showing 101 to 200"); a stale cursor falls back to page one; per-page choice; details dialog with changes and developer details | **The filters stay on screen while a new answer loads** (the whole toolbar was replaced by a spinner, so typing in the search box lost focus after each pause); the table dims instead; the date range is `DateRangeFilter` (a wrong range keeps Apply off with a message, no error toast); View details is a named icon action; the actor is an identity cell |

**Deliberate limits (stated, not hidden).**
- System activity keeps all six filters inline, above the "up to three" guideline. The extra three are searchable pickers; putting them in the "More filters" popover would nest a picker's popup inside a popup, which I did not want to risk in a behaviour-preserving step.
- System activity keeps its own previous / next bar with the "Showing X to Y" text. The kit's pager needs a total, and this feed has none (it only knows whether there is more). **Kit gap:** a pager without a total.
- Picking a calendar date through the popover is not driven in jsdom, so a custom date range on System activity has no behavioural test (`DateRangeFilter` has its own).

## Batch 7C (Detail) · Admin details

All five pages are done. Admin Exercise details is the shared page used by both panels, so it was migrated with the physio side in 7E (see Batch 7E). Plan details and Therapist details already had full tests; Subscription plans and View mode got new ones first. Writes, payloads, confirmations and routes did not change.

| Page | Tests | What the page does (kept) | Changed by the redesign |
|---|---|---|---|
| **Plan details** | 11 (9 already existed) | Plan summary, subscriptions with paging, discounts with type and status filters, edit plan, add discount, activate / deactivate behind a confirmation that blocks a second active or an expired discount, delete only when no subscription uses it, "not found" for a 404 and a retryable error otherwise | A back link and an entity header with an Active / Inactive badge; a skeleton while loading (it showed a bare header); the two "view details" eyes are named actions; the discount filters apply at once with one Clear; the rows stay while a filter or page loads, and never another plan's rows; the edit and discount dialogs are titled sections |
| **Subscription plans** | 11 (3 already existed) | Plan cards with a link to the details, status and billing filters (shown only when some plan exists), add and edit plan payloads, add-on price edit, view-mode link | A skeleton while loading; one Clear button; the cards keep showing while a filter loads; the plan dialog is three titled sections |
| **View mode** | 4 (3 already existed) | The yearly / monthly price preview, discounts, plans not offered | A back link; a skeleton while loading |
| **Therapist details** | 17 (15 already existed) | Header rules, resend activation, the active switch, export with confirmation and progress, edit, and four tabs that each load their data only when opened | **Split by tab with no change first** (one file per tab under `therapistDetails/`, 15 tests unchanged), **then** redesigned: back link and entity header; a skeleton while loading; the two totals are one summary line; the history filters apply at once with one Clear and keep their rows while loading; the quota remove is a named action; the activity date range is the shared control; the edit dialog is three titled sections with show / hide password buttons |

**Not covered by a test (stated, not hidden).** Picking a custom date range on the activity tab goes through the calendar popover, which jsdom cannot drive.

## Batch 7D (Overview and form) · Admin overview and tools

Seven pages moved onto the Overview, Detail, Settings and Form page templates. Every page already had a test file; each was run on the unchanged page first and passes after. Writes, payloads, confirmations and routes did not change. Admin Templates is not here: it is one page shared with physio, so it moves with physio Templates in 7E. Sources are in `resources/js/spa/pages/admin/`. The test counts are the tests on the page now (added in brackets).

| Page | Tests | What the page does (kept) | Changed by the redesign |
|---|---|---|---|
| **Seeds** | 6 (+2) | The catalog list from the server, run with a confirmation that names what the seeder does, the confirmation closes even when the run fails, retry on a failed load | A list with one named run action per seeder (it was a card per seeder with a filled button); a skeleton while loading instead of a "Loading seeds…" overlay |
| **Whish Pay** | 7 (+2) | `?external_id` selects an intent, the newest is shown without it; the $1 test checkout goes to Whish's page, a failed one shows why and falls back to the newest intent; Check status on the selected intent, off when none is selected; flash and error alerts | "Pay $1 (test)" is the page's action in the header, Check status sits beside the follow-up detail; the intents and the detail come first and the configuration below them; Enabled and Credentials ready are badges; a skeleton while loading (it showed dashes), and a failed load keeps the header and the test checkout |
| **Library import** | 7 (+1) | Import all, import a range of Excel ids, attach missing images, delete one exercise by name, wipe all or wipe the filtered set after a preview count, every action held while a job runs | The running job has a real progress bar under its text; "Delete by name" has its own section, so the last section holds only the two wipe actions and their filters |
| **Dashboard** | 6 (+2) | Key metrics, live presence counts, the online accounts drawer (asks for the ids in presence), what needs attention, recent activity, quick links, the empty states | Every card shows a skeleton while loading (the page showed a "Loading dashboard…" overlay and nothing else); captions are muted hints and only the revenue change is a coloured change value; the four attention cards are stat cards with their urgency badge, and their copy is translated; quick actions are a list of links; the drawer's rows dim while it refreshes (they were replaced by "Loading…") and a failed load retries in place |
| **AI usage** | 9 (+2, 1 rewritten) | Period presets, custom range, request and status filters that return to page one, the summary, three charts, the request table with paging, fresh install vs filtered empty copy | The filter card is gone: the shared date range control and the two filters sit in one row with one Clear; a wrong or half range keeps Apply off and says why (there was an error toast); the cache age sits beside "Usage summary"; captions are hints; charts show a quiet placeholder (it was "Loading chart…"); the rows stay, dimmed, while a new page or filter loads; the pager is the table's own |
| **Blog post form** | 12 (+3) | The publish checklist and its "Still needed" hint, save draft, publish and unpublish behind a confirmation, delete behind a confirmation, cover replace and remove, alt text that follows the title until it is edited, inline images with Copy Markdown, FAQ entries, Markdown import that keeps the alt text, the `data.*` error keys, the slug lock | A back link (it was a "Back to posts" button); the article in a main column and publish, category and search in a side column; **nothing is hidden behind "More options"** (the "· N filled" count is gone); Save draft / Update in a bar pinned to the bottom that submits the form, like Enter; Publish is a secondary button in the publish card, so the page has one primary; the categories are radio cards (they were pressed buttons) and the category error shows under them; the image pickers have visible labels; a form skeleton while loading, with the header and back link |
| **Analytics** | 11 (+4, 1 rewritten) | Metadata first, then each section it lists (four at a time, aborted on a filter change), preset periods that apply at once, the export with its own key names, the 422 message in place of the error screen, the section nav and every `aa-*` id and `data-card` | **Plan, therapist and comparison apply at once** (there was an Apply button); one Clear back to the last 30 days; **Custom only opens the range** and asks for nothing until it is applied (it used to request a custom period with no dates); the summary and cache age are a caption and a load error is an alert (both were inside a filter card); section titles and notes have their own styles; the status legend uses the kit's toggle row, so the chosen slice is visibly pressed and a second press still clears it; captions are hints; the plan choices stay while the metadata reloads |

**Not covered by a test (stated, not hidden).** Picking dates in Analytics' custom range (the popover; AI usage drives the same control), picking an inline image file on the post form, and Copy Markdown (clipboard). Nobody has looked at these pages in a browser.

## Batch 7E · Physio lists and overview, with the shared Exercises, Notifications and Templates pages

Every page here already had tests (Notifications' came from another agent); the same tests pass after, with the lookups noted below changed. Writes, payloads and routes did not change.

Income statement and Analysis:; the same tests pass after, with two lookups changed (see below). Writes, payloads and routes did not change.

| Page | Tests | What the page does (kept) | Changed by the redesign |
|---|---|---|---|
| **Income statement** | 8 (all existed) | Sessions / Accounting / Analytics views, period presets remembered per user, a custom range that waits for Apply, currency change (PUT), PDF export with the period and currency, totals and margin, cursor paging, retryable error | The period and custom range use the shared `DateRangeFilter` (Apply stays off until both dates are set and in order, with a message); the currency choice is a switch that shows the current one (two buttons showed none); the margin note is a muted hint; rows keep showing while a period loads; a phone layout for the transactions |
| **Analysis** | 6 (all existed) | Period and custom range, remembered period, stat cards with trends, key insight, flagged patients table, locked insights per plan, PDF and Excel exports | The same date-range control; the export button of the flagged-patients card sits beside its title, and the patient is an identity cell with a link; the data stays while a period loads |

Test lookups that changed: the two date buttons are now named "Pick a date" until a date is chosen (they were named "From date" and "To date"), and the currency choice is a radio, not a button.

| Page | Tests | What the page does (kept) | Changed by the redesign |
|---|---|---|---|
| **Physio Patients** | 11 (all existed) | Filters live in the address (`?q=&case=&account=&practice=`); a row opens the profile with the encrypted id; pin without opening, blocked at the limit; drag a pinned row to reorder; cursor paging; add patient (search first, link an existing record or create) | **Filters apply at once** (there was Apply and Clear), search after a pause; the caseload numbers are one summary line; the name is an identity cell; the table has a skeleton, its own error and retry, a phone layout and a pager; the rows stay while a filter loads; the add-patient dialog is titled sections |
| **Notifications** (all three panels) | 10 (all existed) | Pinned security alerts, grouped by day, select rows or all, mark read, delete after confirming, mark all read after confirming, a two-character search rule that warns at once, type and date filters, paging, Broadcast for admins only | The filter panel is the shared "More filters" popover (it was hand-built with its own click-away and Escape code), with a count on the button and one Clear; a skeleton while the first load runs; the rows stay while a filter loads |
| **Exercises** (admin and physio) | 24 with details | Source tabs, body area, muscle, difficulty, status and sort filters, grid or table, load more, select mode with bulk activate / deactivate behind a counted confirmation, pins, create and edit | The six admin stat cards are one summary line; the search and filter row is the shared filter bar with one Clear; a skeleton replaces the loading overlay. **Left as it was:** the card grid, the per-card actions, and the per-card actions. The accumulated "load more" rows later became an infinite query (see the plan's leftovers) |
| **Exercise details** | (in the 24) | Classification, instructions, attachments, session usage filtered by therapist (admin) or patient, case and date (physio), edit and delete rules | A back link and an entity header; a skeleton while loading (it showed a blank page); the usage numbers are one summary line; the usage filters are the shared filter bar with one Clear; the usage rows stay while a filter loads, and never another exercise's |
| **Templates** (admin and physio) | 7 (all existed) | Card library, search, create and edit (admin), editor and menu action (physio) | The search row is the shared filter bar with one Clear; a skeleton while loading. The rest was already on kit pieces |

Test lookups that changed: Clear is now one button named "Clear" (it was "Clear filters" on Exercises and "Reset filters" on Exercise details) and waits while a list is fetching; the Notifications filter button is "More filters".

## Batch 7F (Settings) · Physio settings and subscription

Every panel and the Subscription page already had a test file; each passed on the unchanged page first and passes after. Writes, payloads, confirmations and routes did not change. Sources are in `resources/js/spa/pages/physio/` and `pages/physio/settings/`. The test counts are the tests on the page now (added in brackets).

| Page | Tests | What the page does (kept) | Changed by the redesign |
|---|---|---|---|
| **Settings** (the page) | 5 (+1) | Tabs from the server, `?section=` with old names mapped (`account` → Profile, `locations` and `appointment` → Practice), a tab that is not offered falls back, `data-tab` on the panel, retry on a failed load | A form skeleton under the title while it loads (the page showed only the title) |
| **Profile** | 5 (+1) | Save the profile (422 under its field), upload a photo as soon as it is picked, remove it after confirming | The fields are two titled sections, two columns from small screens (they were bare boxes under a `<p>` heading); the photo is an avatar beside a labelled file field with its hint |
| **Security** | 6 | Change password (cleared on success, kept on a 422), show / hide each field, the match note, sign out another device after confirming | The match note is coloured (green or red) and announced as a status; Log out is a secondary button (it was red on every row) |
| **Reminders**, **Practice** | (as before) | Reminder time mode, fixed time, display name; currency rate, time zone, storage | No change: already on kit pieces |
| **Locations** | 6 (+1) | Add (the first one is the default), edit, set default, delete after confirming, the map pin read from the maps link, 422 keeps the form open | Each location's actions are Edit plus a ⋯ menu (Set default, then Delete last); they were three buttons in the card footer, one red. With no location there is one "Add location" button, in the empty state (there were two) |
| **Online booking** | 11 (+2) | Page status with its link, accept bookings, copy, open, reset the link after confirming, QR image; the seven booking rules; per location: offered, capacity, opening hours, copy to all days, weekdays 9 to 5; time off with a preview of what it runs into, reject the waiting requests with it, remove after confirming; one save for the form, the locations and the hours | Titled sections: booking page, booking rules (two columns), one per location, time off. **Every rule and every hours box has a name** (they had none). The time off is a list with the note under its dates, and "No time off planned." when empty. Save is in a bar pinned to the bottom (`#booking-savebar`, the link in the unsaved alert still lands on it), with an unsaved-changes note |
| **Exercises** | 2 | Turn the default library on or off, link to the library | A real switch with its label (it was a checkbox dressed as a switch), the help below it; the link is a button |
| **Categories** | 4 | Income / expense, custom first then four system ones and the rest on request, add, rename, delete a custom one after confirming, system ones locked | Edit inline and Delete in the ⋯ menu (two buttons before, one red); the actions column title is for screen readers only |
| **Subscription** | 13 (+3) | Current plan, time left, usage, change plan with billing period, renewal lock pointing to cancel, checkout (thank-you or the Whish redirect), cancel from Manage after confirming, history on its tab with filters for long histories, bonus-day notes | "Change plan" is the page's primary button; a skeleton while the account loads (the tab was empty); the history filters are the shared filter bar with one Clear that shows only when a filter is set; the rows stay, dimmed, while another page or filter loads; the pager is the table's own |

Test lookups that changed: on Categories and Locations, Delete (and Set default) are now items in the row's ⋯ menu, opened with "More actions for <name>"; a time-off row shows its dates and its note as two lines.

**Not covered by a test (stated, not hidden).** Picking a time-off date through the calendar popover, and the photo upload's progress. Nobody has looked at these pages in a browser.

## Batch 7H (Workspace) · Appointments and template editor

Only the page shell changed; the calendar, its events, drag and resize, and every request are as before. The same 17 Appointments tests pass (two lookups changed) and one was added; the editor's 6 tests pass unchanged.

| Page | What the page does (kept) | Changed by the redesign |
|---|---|---|
| **Appointments** | The visible range loads with the active filters; the chosen view is saved; click a day to book; drag or resize to move (with the over-capacity confirmation); details with status changes and delete; booking requests drawer with accept, reject (with a reason) and strike reset | "New appointment" moved to the page header; the numbers are one summary line; the patient search and the filters are the shared filter bar (status, location, source in "More filters", with a count); one Clear (it also clears the patient pick; the old button cleared only that); the reject reason field has a label |
| **Template editor** | Create or edit a template; locked questions cannot change type or be removed; read-only templates cannot be edited; draft or publish; the responses tab | One title and a back link; titled sections; each question is a card with labelled fields; shared alerts for the errors; a skeleton while loading |

Test lookups that changed: the filter button is "More filters" (it was "Filters"); the summary is found by its label.

## Batch 7I · Patient portal

All five pages already had tests (35 together); they pass unchanged. Writes, payloads and routes did not change.

| Page | Changed by the redesign |
|---|---|
| **Home** | A skeleton while the care team loads; the three counts (therapists, with active care, files) are one summary line |
| **Therapist detail** | A skeleton while the record loads |
| **Case detail** | A skeleton while the case loads; the session counts are one summary line |
| **Book appointment** | A skeleton while the options load; the consent line is a checkbox with its own label |
| **Profile** | A skeleton while the profile loads |

## Batch 7G (Detail) · Physio patient record

Six pages, one at a time, each pinned by its tests first. Writes, payloads, error keys, dialog ids and routes did not change. Sources are in `resources/js/spa/pages/physio/patients/` (the case parts in `case/`). The test counts are the tests on the page now (added in brackets).

| Page | Tests | What the page does (kept) | Changed by the redesign |
|---|---|---|---|
| **Profile** | 17 (+2) | Cases searched on the client in pages of ten, `#section-cases`, create and edit a case (`caseForm.*`), reminders on / off, activation, remove after DELETE is typed (any case) with the blockers listed, global documents, export by scope, book a visit | Record tabs and a skeleton while loading (it showed nothing); "Choose a patient" is an empty state; the header is the entity header; each open case has one named Edit (the eye button went; the row opens the case); the booking form is the shared one: **the clinic picker shows only with more than one location or when it is required, and a private visit sends no clinic**; the document picker is the kit file field; the export dialog uses the dialog's own footer with Cancel; the counts and "No upcoming visit" are translated |
| **History** | 11 (+1) | Six sections as tabs, create and edit with the `form_*` / `editForm_*` / `medForm_*` names, delete after confirming, documents upload, rename, download and delete, the sleep pattern | Each row has one named Edit (documents: Download), and Delete (and a document's Edit) is last in the ⋯ menu; the upload uses the kit file field (`#history-upload-file` kept) |
| **Intake** | 11 (+2) | Two tabs over one form, locked fields, the 422 that clears when its field changes, discard, the guardian-to-patient handoff confirmation, resend files access | Record tabs and a form skeleton while loading (it showed a line of text); Save and Discard are in a bar pinned to the bottom that submits the same form; the handoff confirmation has a dialog id |
| **Visits** | 11 (+3) | Timeline, filter by a day, schedule a visit, delete after confirming, 404 / retry / no patient | The booking form is the shared one (same payload; the time is the kit time field); **the visit detail is a side drawer** with Delete in its footer; record tabs and a skeleton while loading; the visit count, the month and the legend are translated |
| **Files** | 10 (+2) | List, upload with a category (`?action=upload` opens it on an open case), 422 under the file, download through a short-lived link, delete after confirming, read-only when closed | Download is the named inline action and Delete is in the ⋯ menu; the upload is a real form (Enter uploads); a 404 says "Case not found" instead of offering a retry; the category labels are translated (the stored values are the same) |
| **Case** | 26 (+11) | Every write and its payload prefix, typed DELETE (exact) for the case and the session, closed-case locks, the session in the URL, the brief loaded on open, exports | **The full record tabs** (it had its own three-tab row: defect 7); the entity header; a skeleton while loading, a message without ids (it said "Loading case…" forever) and "Case not found" for a 404; **`?session_id` opens the Sessions tab**; the picked session shows a placeholder while it loads and a retry if it fails (it showed "Select a session"); the exercise picker shows loading and errors; the notes and discharge fields have labels; the delete confirmations show they are working; the brief's failure is an alert and its sections are cards; the empty texts, the point and payment counts and the brief usage are translated |

Test lookups that changed: Edit, Download and View are named per row ("Edit: ACL tear"); Delete moved into the row's ⋯ menu ("More actions for …"); Profile's single-location booking no longer shows the clinic picker.

**Not covered by a test (stated, not hidden).** Placing a pain point on the body chart, picking dates through the calendar popovers, and upload progress. Nobody has looked at these pages in a browser.

## Phase 7 leftovers

Auth password fields show / hide; Appointments "View legends" opens a key (status, location); `Pagination` and `DataTable` accept a missing total; `StickySaveBar` takes extra `actions`; Exercises "load more" is an infinite query (same visible behaviour, and totals no longer vanish after loading more).
