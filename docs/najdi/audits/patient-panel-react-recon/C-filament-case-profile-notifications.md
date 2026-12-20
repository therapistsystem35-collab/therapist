# Appendix C: raw recon notes

Read-only notes collected on 2026-11-20/21. Paths starting with `main:` were read from a `git archive main` copy (never checked out); other paths are this branch (`work/from-play`). Kept verbatim as evidence for [the recon](../patient-panel-react-recon.md).

```text
READ-ONLY RECON: Patient panel (main branch extract). Source root for every path below: main:

Full absolute paths are given in headers. Tables use the bare file name plus line numbers, which map to the root above.

COVERAGE LIMITS (read this first)
- The extract contains NO app/Domains/**, so the following are NOT verifiable and are flagged "UNVERIFIED" below: PatientPortalService, PatientPortalRepository::userOwnsPatient, PatientReportViewService, RenderPatientCaseReportAction, RenderPatientSessionReportAction, ExportResponse, AuditLogService, PortalCaseDetailLimits, PainProgressionService, TransactionService, ExerciseDocumentService, UserService::updatePassword, SetPatientAppointmentRemindersAction, UpdateSharedPatientIdentityAction, TransferGuardianPortalAccessAction, UpdatePhysioPatientProfileRules, PhoneNumberRules, PhoneE164Normalizer, NotificationService, NotificationPresenter, ExportReadyDownloadGate, EncryptedId, and all policies.
- Not in extract either: lang/en/validation.php, the `pdf-exports` rate limiter definition, base `.tm-btn`/`.tm-modal`/`.tm-footer` styles, and the x-ui / x-form-modal / x-confirm-modal / x-loading components (only the modal and busy-button blades are present; empty-state, admin-page-header and breadcrumb blades are absent).
- Per instructions I did NOT read the live repo. Re-extract with app/Domains and resources/views/components if you need service-level detail.
- Rem values assume a 16px root.

========================================================================
0. ROUTES AND MIDDLEWARE (routes/*.php has NO patient routes)
========================================================================
Patient panel is registered in PatientPanelProvider.php
(main:app/Providers/Filament/PatientPanelProvider.php):
- id 'patient', path 'patient-dashboard' (:38-39). Login disabled (:40). navigation(false) (:58). discoverPages app/Filament/Patient/Pages (:59-62). spa() (:115).
- Panel middleware (:63-77): EncryptCookies, AddQueuedCookiesToResponse, StartSession, AssignCspNonce, AuthenticateSession, ShareErrorsFromSession, VerifyCsrfToken, SubstituteBindings, DisableBladeIconComponents, DispatchServingFilamentEvent, ApplyContentSecurityPolicy, PreventSensitiveResponseCaching, BlockDuringMaintenance.
- authMiddleware (:78-82): FilamentRedirectToLogin, EnsureUserIsPatient, RecordUserLastSeen.
- EnsureUserIsPatient.php (app/Core/Auth/Middleware/EnsureUserIsPatient.php:20-41): non-patient -> 403 "Access denied. Patient access only."; inactive -> logout, invalidate session, redirect /login with error "Your account is inactive. Please contact your therapist."
- authenticatedRoutes (:83-114) wraps four routes in Route::middleware('throttle:pdf-exports') (:84). Limiter definition: NOT in extract.

Route table (all names are prefixed filament.patient.):
| URL (under /patient-dashboard) | Name | Handler | Lines |
| /view/case/{injuryId} | report.case.view | inline closure -> PatientReportViewService::getCaseReportForViewing(decoded id, auth id); returns pdf->output() inline, filename from service | PatientPanelProvider.php:85-95 |
| /view/session/{sessionId} | report.session.view | inline closure -> getSessionReportForViewing; inline PDF | :97-107 |
| /exports/case/{injuryId} | exports.case | PatientExportController::caseReport | :109-110 |
| /exports/session/{sessionId} | exports.session | PatientExportController::sessionReport | :111-112 |

Note: the view/* closures write NO audit log and do no status or closed checks themselves (UNVERIFIED whether the service does). Only the exports/* controller methods audit.

PatientExportController.php (app/Http/Controllers/Exports/PatientExportController.php):
caseReport (:23-57):
1. decode EncryptedId (:29). Filename later uses the DECODED numeric id.
2. abort 403 unless auth user isPatient (:32).
3. Injury::find -> 404 if missing (:34-35).
4. resolvePatient(injury) (:37): Patient where user_id=injury.user_id AND therapist_id=injury.therapist_id, first(). 404 if none (:38). Helper at :94-100.
5. userOwnsPatient(userId, patient.id) -> 403 (:40).
6. reports_access_status === Approved -> 403 (:41-44).
7. injury.status === 'closed' -> 403 (:45-48). Only the case PDF enforces closed.
8. $action->execute(injury) (:50), then auditLogService->log('patient.case_report_downloaded', $injury, $userId) (:51).
9. ExportResponse::streamPdf(pdf, 'case-report-{decodedId}-{Y-m-d}.pdf') (:53-56).

sessionReport (:59-92):
1. decode (:65). isPatient 403 (:68).
2. WorkoutSession::with('injury')->find -> 404 (:70-71). injury relation -> 404 (:73-74). resolvePatient -> 404 (:76-77).
3. userOwnsPatient -> 403 (:79). Approved -> 403 (:80-83). NO injury-status check (so active cases are allowed).
4. $action->execute(session) (:85); audit 'patient.session_report_downloaded' with subject $session (:86).
5. Filename 'session-report-{decodedId}-{Y-m-d}.pdf' (:88-91).

========================================================================
(a) CASE DETAIL
========================================================================
Class: main:app/Filament/Patient/Pages/CaseDetail.php

1. PAGE CLASS
- Route: /patient-dashboard/case/{encryptedInjuryId} (slug 'case/{encryptedInjuryId}', :30). Title static 'Case' (:36); getTitle() returns injury->title ?: 'Case' (:78-81).
- Nav: icon heroicon-o-document-text (:28); $shouldRegisterNavigation = false (:32), so NOT in sidebar. Sidebar keeps the Reports item highlighted for /case/* and /therapist/* via shell-open.blade.php:20-28.
- View: filament.patient.pages.case-detail (:34).
- Locked props: injuryId, patientId, viewingExercisesSessionId (#[Locked] :38-45).
- mount(string) (:47-76), in order:
  a. abort 403 unless isPatient (:49)
  b. decode EncryptedId (:51)
  c. PatientPortalService::findInjuryById (UNVERIFIED) -> abort 404 unless Injury (:54-55)
  d. findPatientForInjuryRelationship(injury.user_id, injury.therapist_id) -> abort 404 unless Patient (:57-62)
  e. PatientPortalRepository::userOwnsPatient(auth id, patient.id) -> abort 403 (:64-67)
  f. patient.reports_access_status === PatientReportsAccessStatus::Approved -> abort 403 (:69-72)
  g. set injuryId and patientId (:74-75)
  mount does NOT check injury.status, so active and closed cases both load.
- Computed: injury() (:102-107) via findInjuryForPortalCaseDetail (UNVERIFIED); patient() (:109-114) via findPatientForPortalDetail; sessionPaymentPaidByDate() (:122-147) keyed by Y-m-d via TransactionService::sessionPaymentPaidFlagsByDates; painProgressionPayload() (:213-218) via PainProgressionService::buildChartPayload(workoutSessions), doc comment says gate >=2 sessions with pain data (:199-205). Table uses the capped PortalCaseDetailLimits::MAX_SESSIONS list (:204).
- getBreadcrumbs() (:86-100): 'Home' -> Reports::getUrl(patient) (:94); therapist full name (fallback 'Therapist', :90-91) -> TherapistDetail::getUrl(encryptedPatientId) (:95-97); current title (null key, :98).

2. METHODS AND AUTH
| Method | Lines | Checks | Calls / writes |
| exerciseDocumentUrl(int documentId, bool download=true): string | :149-160 | isPatient 403 only | ExerciseDocumentService::temporaryUrlForPatient(documentId, auth id, patientId, injuryId, download) (UNVERIFIED for ownership). Public Livewire method. Client JS (blade:45-51) window.open(url,'_blank','noopener,noreferrer'). No audit visible. |
| openSessionExercises(int sessionId): void | :162-178 | isPatient 403; sessionId>0 else 404; session must be in $this->injury->workoutSessions else 404 (in-memory check); findSessionForPortalExercisesModal(sessionId, injuryId) else 404 | sets viewingExercisesSessionId. No audit, no notification. |
| closeSessionExercises() | :180-183 | none | nulls viewingExercisesSessionId |
| viewingExercisesSession (computed) | :185-197 | none in page, relies on service | findSessionForPortalExercisesModal |
Error path: openExercisesModal (blade:28-40) only opens the modal in .then(); no .catch, so a 404 leaves the modal closed silently.

3. ELEMENT TABLE (CaseDetail, blade: resources/views/filament/patient/pages/case-detail.blade.php; CSS: public/css/filament/Patient/Pages/case-detail.css, public/css/filament/Patient/treatment-experience.css (abbrev treatment-experience.css), public/css/filament/Patient/patient-panel.css (abbrev patient-panel.css), public/css/filament/Patient/Pages/dark-overrides.css (abbrev dark-overrides.css))

Tokens (patient-panel.css:7-82). Light: --pt-primary #0EA5E9, --pt-primary-dark #0284C7, --pt-primary-soft #E0F2FE, --pt-primary-border #BAE6FD, --pt-surface #FFFFFF, --pt-surface-muted #F8FAFC, --pt-border #E2E8F0, --pt-text #0F172A, --pt-text-secondary #475569, --pt-text-muted #5B6472, --pt-radius-md 14px, --pt-shadow-xs 0 1px 2px rgba(15,23,42,.04). Dark (:54-81): --pt-primary #38BDF8, --pt-primary-soft rgba(56,189,248,.16), --pt-surface #0F172A, --pt-border rgba(148,163,184,.15), --pt-text #F8FAFC, --pt-text-secondary #CBD5E1, --pt-text-muted #94A3B8. Dark page bg #0f172a, cards #111c34, inputs #0b1326, text #fff (dark-overrides.css:2-12, 60-97, 109-132).
NOTE: --pt-surface-alt is NOT defined anywhere in the patient tokens (used at case-detail.css:766, falls back to #F8FAFC).

Page shell and header
| Element (class) | Size/wt/LH | Colour | Box | Radius/border/shadow | Icon |
| Filament header | - | - | hidden (case-detail.css:6-8; patient-panel.css:165-167) | | |
| .cd-page (case-detail.css:10-18; treatment-experience.css:165 at >=768) | - | - | flex col, gap 1.25rem (20px), width 100%; max-width 1200px centred at >=768 | | |
| .pt-back-link (blade:56; treatment-experience.css:147-150, hidden >=768 at :163) | 0.875rem / 600 | var(--pt-primary) | inline-flex, min-height 44px, width fit-content | no underline | none; text "← Back to treatment cases" |
| .pt-desktop-breadcrumb (treatment-experience.css:156,164) | x-ui.breadcrumb (style not in extract) | | shown >=768 only | | |
| .admin-page-header (patient-panel.css:170-189) | - | - | flex col gap .6rem, mb .25rem; row at >=768, gap 1rem | | |
| .admin-page-header__title (:215-222) | var(--tl-type-dashboard-size,28px) / var(--tl-type-dashboard-weight,700), lh 1.25, ls -0.03em | var(--pt-text) | margin 0 | | Text: title ?: 'Untitled case' (blade:66). Size 1.5rem at <=767 (treatment-experience.css:175) |
| .admin-page-header__subtitle (:224-230) | 0.93rem / lh 1.5 | var(--pt-text-muted) | margin .35rem 0 0, max-width 70ch | | Text "Active since M d, Y" / "Closed M d, Y" / "—" (blade:60-62) |
| .admin-page-header__badge (:246-256) | 0.6875rem (11px) / 600, ls .02em, lh 1.2 | see variants | inline-flex, padding .2rem .55rem | radius 999px, border 1px | Text "Active" or "Closed" (blade:70-76) |
|   --success (:258-262) | | bg #ECFDF5, fg #047857 | | border #B8D4E8 | |
|   --muted (:264-268) | | bg #F1F5F9, fg #64748B | | border #E2E8F0 | |

Treatment summary (blade:80-89)
| .pt-treatment-summary (treatment-experience.css:109-117) | grid 1fr 1.3fr, gap 1rem, padding 1rem | bg var(--pt-primary-soft) | radius 14px, border 1px var(--pt-primary-border) | | |
| cells: flex col, gap .25rem; cell 2 padding-left 1rem + border-left 1px var(--pt-primary-border) (:113-114) | | | | | |
| .pt-treatment-summary__value (:115) | 1.75rem (28px) / 700 / lh 1.3 | var(--pt-text) | | | |
| .pt-treatment-summary__value--date (:116) | 1rem | | | | Latest session date 'M j, Y' or 'No sessions yet' (blade:86) |
| .pt-treatment-summary__label (:117) | 0.8125rem (13px) | var(--pt-text-secondary) | | | "Session(s) recorded" (Str::plural, blade:83); "Latest session" (blade:87) |

Pain progress section (rendered only if sessionsWithPainData > 0, blade:94-138)
| .cd-progress-section (case-detail.css:598-602) | flex col, gap 1rem | | | | |
| .cd-progress-stats (:605-610) | flex wrap, gap .75rem, align center | | | | |
| .cd-progress-stat (:647-657) | padding .625rem 1rem, min-width 9rem, gap .125rem | bg var(--pt-surface) | radius 10px, border 1px var(--pt-border), shadow 0 1px 2px rgba(15,23,42,.04) | | |
| .cd-progress-stat__value (:659-665) | 1.375rem (22px) / 700 / lh 1.2, tabular-nums | #0F172A (hard-coded) | | | count (blade:98) |
| .cd-progress-stat__label (:667-674) | 0.6875rem (11px) / 600 / ls .04em / UPPERCASE / lh 1.4 | var(--pt-text-muted) | | | "Session(s) with pain data" (blade:99) |
| .cd-case-download-btn (:613-635; margin-left auto) | 0.8125rem / 600 | var(--pt-primary); hover bg #EBF4FA, border var(--pt-primary), colour var(--pt-primary-dark) | inline-flex, gap .375rem, padding .4375rem .875rem (7px 14px), NO min-height (below the 44px used elsewhere) | radius 8px, border 1px var(--pt-border), bg var(--pt-surface) | inline svg 14x14, stroke 1.5, path matches heroicon arrow-down-tray outline. Text "Download case report", title "Download full case report PDF" (blade:102-112). Shown only when NOT active. |
| .cd-pain-chart-card (:677-695) | padding 1rem 1.125rem 1.125rem | bg var(--pt-surface) | radius 12px, border 1px var(--pt-border), shadow 0 1px 3px rgba(15,23,42,.05), 0 1px 2px rgba(15,23,42,.03) | chart vars :678-688 (before #d4846a, after #4cae93, grid rgba(0,0,0,.05), tick #64748b, tooltip bg #fff) | |
| .cd-pain-chart-card__head (:697-699) | mb .875rem | | | | |
| .cd-pain-chart-card__label (:701-706) | 0.8125rem / 600 | #334155 | mb .125rem | | "Pain progression" |
| .cd-pain-chart-card__sub (:708-712) | 0.75rem | var(--pt-text-muted) | | | "Before and after pain levels across sessions" |
| .cd-pain-chart-card__canvas-wrap (:714-723) | height 180px | | | | canvas wire:ignore, aria-label "Pain levels before and after across your treatment sessions" (blade:122-127) |
| Chart.js config (blade:649-783) | y 0..10 step 1, ticks 11px/500; x ticks 11px/600, maxTicksLimit 8; legend bottom, 12px/500, pointStyle circle; tooltip 12px. Labels "#ordinal". Dataset labels "Pain before" / "Pain after"; tooltip afterBody "Progression: …" | | | | |
| Dark: .dark .cd-pain-chart-card vars (:725-733) | | | | selector uses class .dark; patient uses html[data-theme='dark'], so this may not apply (not verified) | |

Fallback download row (closed + no pain data, blade:140-153): .cd-case-download-row flex, justify end (case-detail.css:642-645). Same link and text.

Session history heading
| .pt-section-heading (treatment-experience.css:118) | flex wrap, space-between, align center, gap .5rem, mb .875rem | | | | |
| h2.cd-section-label (case-detail.css:102-116) | 0.6875rem (11px) / 600 / ls .06em / UPPERCASE | var(--pt-text-muted) | flex, gap 6px, margin 0 0 .75rem | | calendar-days inline svg 14x14 stroke 1.5 (blade:158-160). Text "Session history" |
| span .pt-section-hint (treatment-experience.css:119) | 0.875rem / lh 1.5 | var(--pt-text-secondary) | margin .25rem 0 0 | | "Newest first" or, when capped, "Newest {shown} of {total}" (blade:163-169) |

Session table (>=1200px only in patient panel; blade:172-257)
- Wrap .cd-table-wrap (case-detail.css:119-125): overflow-x auto; border 1px var(--pt-border); radius 12px; bg var(--pt-surface); shadow var(--pt-shadow-xs).
- .cd-table (:127-131): width 100%, border-collapse collapse, font-size 0.8125rem (13px).
- thead (:133-136): bg #F8FAFC, border-bottom 1px var(--pt-border).
- th (:138-147): padding .625rem .875rem (10px 14px), 0.6875rem (11px) / 600 / ls .04em / UPPERCASE, colour var(--pt-text-muted), nowrap, left. Columns (blade:177-181): Date | Duration | Exercises | Payment | Actions.
- td (:149-154): padding .75rem .875rem (12px 14px), colour #334155, border-top 1px #F1F5F9 (first row none, :156-158), nowrap. Row hover bg #FAFBFC (:160-162).
- Date cell (blade:202): pain dot + ".cd-session-number" (display block, 0.75rem / colour var(--pt-text-muted) / mb .25rem; treatment-experience.css:144) reading "Session N" + date 'M d, Y' (or '—').
  - Dot .cd-session-dot (case-detail.css:739-753): 8px circle, mr 6px, vertical-align middle. Colours by pain_level_after (blade:194-199): null -> neutral #CBD5E1; >=7 red #EF4444; >=4 amber #F59E0B; else green #22C55E.
  - N = case_ordinal ?? (total - loop index).
- Duration (blade:203): "{n} min" or '—'.
- Exercises (blade:204): .cd-cell-exercises (case-detail.css:164-168): white-space normal !important, max-width 200px, word-break break-word; names joined ", " or '—'.
- Payment cell (blade:205-214): .cd-cell-payment vertical-align middle. Badge text "Paid" or "Not paid". Paid key = session_date Y-m-d matched against sessionPaymentPaidByDate (blade:191-193).
- Badge .cd-payment-badge (case-detail.css:174-195): inline-flex, gap .375rem, padding .3rem .7rem (4.8px 11.2px), radius 999px, border 1px var(--cd-payment-border), font 0.6875rem (11px) / 650 / ls .02em / lh 1.2 / nowrap. Patient override font 0.75rem (treatment-experience.css:121).
  - Paid (:205-211): bg #ECFDF5, fg #047857, border #A7F3D0, dot #10B981. Dark (dark-overrides.css:225-234): bg rgba(16,185,129,.16), fg #6EE7B7, border rgba(52,211,153,.35), dot #34D399.
  - Unpaid (:213-220): bg #FEF2F2, fg #B91C1C, border #FECACA, dot #EF4444; pulse animation 2.4s infinite, but patient override sets animation:none and box-shadow:none (treatment-experience.css:120); reduced-motion also disables (:236-240). Dark (dark-overrides.css:236-245): bg rgba(239,68,68,.18), fg #FCA5A5, border rgba(248,113,113,.4), dot #F87171.
  - Dot .cd-payment-badge__dot (:197-203): 6px circle.
- Actions cell (blade:215-252): .cd-cell-action (case-detail.css:242-245 width 148px, text-align right; patient width auto, treatment-experience.css:128). .cd-action-group (case-detail.css:247-251 inline-flex gap 4px; patient flex-wrap + justify end, treatment-experience.css:127).
  - Each action is .cd-download-icon-btn (case-detail.css:253-274): base 44x44 min, radius 8px, border 1px var(--pt-border), bg var(--pt-surface), colour var(--pt-text-muted), hover colour var(--pt-primary), border #B8D4E8, bg #E8F2F8; disabled opacity .4 (:276-279). Patient override (treatment-experience.css:122-126): width/height auto, padding 10px 12px, gap 6px, 0.875rem / 600, colour var(--pt-primary), lh 1.4. Min 44px still applies (:258-259).
  - Actions (all in both table and cards):
    1. "View report": <a> to filament.patient.report.session.view (blade:218), target _blank rel noopener noreferrer, title "View session report". Icon eye (inline svg, heroicon eye outline path, 16x16, stroke 1.5, blade:223-225).
    2. "Download PDF": <a> to filament.patient.exports.session (blade:230), NO target, title "Download session report". Icon arrow-down-tray (blade:234-236).
    3. "Exercises": <button> x-on:click openExercisesModal(id) (blade:239-250), title and aria-label "View exercises". Icon bars-3 path (blade:246-248).
  - Table layout is the only one when >=1200px; cards replace it below 1200px.

Session cards (<1200px; blade:258-342)
- Container .cd-session-cards: hidden by default (case-detail.css:281-283); patient: flex col gap 1rem at <=1199px (treatment-experience.css:158-161).
- .cd-session-card (case-detail.css:285-294): base flex col gap .875rem, padding .875rem, radius 12px, border 1px var(--pt-border), bg var(--pt-surface), shadow var(--pt-shadow-xs). Patient override (treatment-experience.css:129): padding 1rem, gap 1rem, radius 16px.
- .cd-session-card__head (:296-301): flex space-between, align flex-start, gap .75rem; patient wrap at <=767 (treatment-experience.css:191).
- Label .cd-session-card__label (:303-312): base 0.6875rem / 700 / ls .06em / UPPERCASE / muted. Patient override (treatment-experience.css:131-134): 0.8125rem, text-transform none, ls normal, colour var(--pt-primary), mb .375rem. Text "Session N" + " · Latest" on first card (blade:278).
- Title .cd-session-card__title (case-detail.css:314-320): base 0.9375rem / 600 / lh 1.35 / #0F172A. Patient override (treatment-experience.css:130): 1.125rem, colour var(--pt-text). Text 'M d, Y'.
- Details dl.cd-session-card__details (:322-327): base 2-column grid gap .75rem. Patient (treatment-experience.css:135-136): flex col gap .75rem; the Duration row is flex baseline gap .5rem.
  - dt label: patient 0.8125rem, colour var(--pt-text-secondary).
  - dd (case-detail.css:337-343): base 0.875rem / lh 1.45 / #334155. Patient (treatment-experience.css:137): 1rem, colour var(--pt-text-secondary).
  - Labels "Duration" and "Exercises" (blade:293-297).
- Actions .cd-session-card__actions (case-detail.css:345-352): base flex end, gap .5rem, padding-top .75rem, border-top 1px #F1F5F9. Patient (treatment-experience.css:138-143): grid 2 columns gap .5rem; border colour var(--pt-border); <button> spans grid-column 1/-1 and grid-row 1. Computed result (CSS grid auto-placement, not visually verified): Exercises full-width on top row, View report and Download PDF side by side on row 2. Aria labels: "View session report", "Download session report", "View exercises" (blade:308,320,331).

Empty state (no sessions; blade:344-348)
- x-ui.empty-state title "No sessions yet", description "Sessions for this case will appear here once your therapist logs them.", icon calendar-days. Size attr omitted, so default variant assumed (component not in extract).
- Shared styles (public/css/filament/shared/empty-state.css): default variant padding 4rem 1.25rem; icon wrap padding 1.25rem, radius 1rem, bg #f3f4f6; icon 2rem colour #9ca3af; title 1rem / 600 / lh 1.4 / colour #111827, mt 1rem, max-width 22rem; description 0.875rem / lh 1.45 / colour #6b7280, mt .25rem. Dark variant (:17-23).

Exercises modal (blade:352-568; x-form-modal, dialog-id patient-session-exercises, modal-class cd-exercises-modal, subtitle "Sets, reps, and attachments for this session.")
- Overrides: .cd-exercises-modal .tm-modal__body flex col, overflow hidden, padding-bottom 0 (case-detail.css:355-361). .cd-exercises-modal-body flex 1, overflow-y auto, padding 10px 16px 12px 20px (:363-371). .cd-exercises-modal .tm-footer padding-block 1rem (:373-377). <=767: max-height calc(100dvh - 1rem) (treatment-experience.css:194). Base modal chrome: NOT in extract.
- Empty (none selected, blade:365-371): empty-state title "Select a session", description "Choose Exercises on a session row to load details.", icon calendar-days, size compact.
- Date .cd-session-exercises-date (:379-386): 0.75rem / 600 / ls .04em / UPPERCASE / muted. Text 'M d, Y' or "Session".
- Info block .cd-session-info-block (:759-768): flex col gap .625rem, padding .75rem .875rem, mb 1rem, radius 8px, bg var(--pt-surface-alt, #F8FAFC), border 1px var(--pt-border). Shown if any field filled (blade:381-402).
  - Labels .cd-session-info-label (:776-783) 0.6875rem / 700 / ls .06em / UPPERCASE / muted: "Session notes", "Feedback", "Treatment".
  - Text .cd-session-info-text (:785-792) 0.875rem / lh 1.55 / #334155 / pre-wrap / overflow-wrap anywhere.
- Exercise card .cd-exercise-card (:388-397): padding .875rem, radius 12px, border 1px var(--pt-border), bg #F8FAFC; following cards mt .625rem.
  - Title .cd-exercise-card__title (:399-405): 0.9375rem / 600 / #0F172A / ls -0.01em; text exercise name or "Exercise".
- Meta dl .cd-exercise-meta (:407-412): grid repeat(auto-fill, minmax(7.5rem,1fr)), gap .5rem, margin .625rem 0 0.
  - Chip dd .cd-stat-chip dd (:418-428): flex, center, min-height 2.25rem, padding .375rem .5rem, border 1px #E2E8F0, radius 10px, bg #FFF.
  - Icon .cd-stat-chip__icon (:430-446): 1.75rem square, radius 8px, bg #E8F2F8, colour var(--pt-primary), mr .5rem; svg 1rem, stroke 1.8. Icons are unnamed inline SVGs.
  - Value .cd-stat-chip__value (:448-453): 0.875rem / 700 / #0F172A / lh 1.
  - Unit .cd-stat-chip__unit (:455-462): 0.75rem / 600 / #64748B / ml .25rem / nowrap.
  - Chips shown only if not null (blade:418-477): sets ("sets"), reps ("reps"), duration ("sec"), weight ("kg", trailing zeros stripped). Visually-hidden dt labels "Sets", "Repetitions", "Duration", "Weight" (.cd-visually-hidden, :464-474).
- Equipment .cd-exercise-equipment (:476-491): flex, gap .375rem, margin .75rem 0 0, 0.8125rem / lh 1.4 / #475569; svg 1rem #64748B. Field read is 'eequipment' (blade:480-485).
- Notes .cd-exercise-notes (:493-498): mt .75rem, 0.8125rem / lh 1.5 / #475569.
- Attachments wrap .cd-exercise-attachments (:500-504): mt .625rem, pt .625rem, border-top 1px #E2E8F0. Label "Attachments" .cd-exercise-attachments__label (:506-513): 0.6875rem / 600 / ls .04em / UPPERCASE / muted, mb .375rem. List (:515-522) gap .25rem.
  - Video link (blade:497-511) only if video_url filled: .cd-attachment-link--video (:553-559) colour #0EA5E9 (hover #0284C7); "Watch video", circle-play inline icon. Anchor href = raw video_url, target _blank noopener noreferrer. Blade escapes HTML but does not check the URL scheme, and no validation is visible in the extract.
  - Documents (blade:513-541): button .cd-attachment-link--image (photo icon) or --file (document icon); x-on:click openSignedDocument(id, isImage ? false : true). Label = file_name, else 'Image' or 'Document'.
  - .cd-attachment-link base (:524-551): inline-flex, gap .375rem, 0.8125rem / 600, colour var(--pt-primary), min-height 44px (treatment-experience.css:146), hover underline colour var(--pt-primary-dark).
- Empty exercises (blade:547-552): empty-state compact, "No exercises yet" / "No exercises recorded for this session.", icon heart.
- Footer .tm-footer (blade:558-566): one .tm-btn.tm-btn--cancel "Close" calling closeExercisesModal().

Dark overrides relevant to case page: page bg #0f172a; .cd-session-card, .cd-download-icon-btn bg/border (dark-overrides.css:77,268-271) to #111c34 / var(--pt-surface); secondary text #a8b7cc (:272-273); .tm-btn--primary #2563eb (:216-223); svg colour #fff (:145-155).

4. STATES (exact visible text)
- Active case: badge "Active"; subtitle "Active since …"; no download link (blade:101, :140); pain section still renders if data exists.
- Closed case: badge "Closed"; subtitle "Closed …" (blade:62); download "Download case report" appears in the progress section if sessionsWithPainData > 0 (blade:101-112), otherwise in the fallback row (blade:140-153).
- No sessions: summary "0 Sessions recorded" (Str::plural), "No sessions yet" as latest; pain section hidden; empty state "No sessions yet" (blade:344-348).
- Sessions capped: hint "Newest {shown} of {total}" (blade:164-165).
- Chart shown only when payload.hasChart (blade:115). Gate: at least 2 sessions with pain (CaseDetail.php:199-205; service not in extract).
- Exercises modal empty state "Select a session" and empty exercises "No exercises yet" (above).
- Validation errors: none on this page (no forms). HTTP errors: 403/404 via abort (CaseDetail.php:49-72, 164-175); no custom error views.
- No success or error toasts. Only the Livewire promise chain for exercise open, which has no error UI.

5. INTERACTIONS
| Control | Mechanism | Endpoint or method | Audit | Result/notification/redirect |
| "← Back to treatment cases" (blade:56) | plain link | TherapistDetail URL | none | navigation |
| Breadcrumb (blade:57) | x-ui.breadcrumb | Reports/TherapistDetail | none | navigation |
| "Download case report" (closed only, blade:102-112, 141-152) | GET | /patient-dashboard/exports/case/{enc} -> PatientExportController::caseReport | patient.case_report_downloaded (PatientExportController.php:51) | PDF attachment case-report-{id}-{Y-m-d}.pdf (:53-56). No toast. |
| "View report" (session, blade:218, 304) | GET target=_blank | /patient-dashboard/view/session/{enc} -> closure -> getSessionReportForViewing | NONE in closure (UNVERIFIED in service) | inline PDF (PatientPanelProvider.php:103-106) |
| "Download PDF" (session, blade:230, 317) | GET | /patient-dashboard/exports/session/{enc} -> sessionReport | patient.session_report_downloaded (PatientExportController.php:86) | attachment session-report-{id}-{Y-m-d}.pdf (:88-91) |
| "View case report" (no UI link exists) | GET /view/case/{enc} | report.case.view | NONE | Route exists (PatientPanelProvider.php:85-95) but no blade references it |
| "Exercises" (blade:239, 327) | Alpine openExercisesModal(id): guards on exercisesModalSubmitting, calls $wire.openSessionExercises(id), opens modal in .then() (blade:28-40) | openSessionExercises (CaseDetail.php:162-178) | none | modal opens. Errors have no UI. |
| Close (blade:558-566; also body) | Alpine closeExercisesModal -> $wire.closeSessionExercises() (blade:41-44) | closeSessionExercises (CaseDetail.php:180-183) | none | modal closes; overflow restored via x-effect (blade:53) |
| Attachment (document) | Alpine openSignedDocument(id, download) -> $wire.exerciseDocumentUrl (blade:45-51) | exerciseDocumentUrl (CaseDetail.php:149-160) | none visible | window.open(signed url, _blank, noopener,noreferrer). Non-string url is ignored. |
| "Watch video" | plain external link | exercise.video_url | none | new tab |

Findings
- The closed-case "report banner with View/Download" described in the brief DOES NOT EXIST in the main blade. The only closed-case element is the "Download case report" link (blade:102-112 and 141-152). The .cd-report-banner, .cd-report-banner-text/-title/-sub/-actions rules are orphaned (case-detail.css:53-95, 575-583; treatment-experience.css:145, 192-193).
- Blade uses status === 'active' (blade:15); the export controller requires status === 'closed' (PatientExportController.php:45-48). Any other status shows Closed UI but the PDF returns 403.
- Session PDF has no closed/status requirement (PatientExportController.php:79-83), so active cases can download session PDFs.
- view/* and exports/* differ: only exports/* audit.
- exerciseDocumentUrl is public with only isPatient; ownership depends on the service (UNVERIFIED).
- video_url is rendered unvalidated as href (blade:500); scheme validation not visible.
- Dark-mode .dark selectors (case-detail.css:725-733, notifications.css:50-53) may not fire under html[data-theme='dark'] (not verified).
- Heroicon names: the inline SVGs are not blade components. Names above are by path-data match.

========================================================================
(b) PROFILE
========================================================================
Class: main:app/Filament/Patient/Pages/Profile.php

1. PAGE CLASS
- Slug: no $slug override, so Filament default 'profile' -> /patient-dashboard/profile (inferred, not verified against Filament source).
- Nav: icon heroicon-o-user-circle (Profile.php:38), label 'Profile' (:44), sort 5 (:46), title 'Profile' (:42). Registered in Filament navigation, so it appears in the custom sidebar via shell-open.blade.php:16,106 and sidebar-nav-groups.blade.php. Also reachable from the avatar dropdown "Profile & appearance" (shell-open.blade.php:18,168). Note Notifications has the same sort 5.
- View: filament.patient.pages.profile (:40).
- mount() (:81-93): isPatient 403 (:83). If selectedPatientId null, selects visiblePatients.first() (:85-90). fillFormFromSelection() (:92).
- Public state (:49-79): selectedPatientId, firstName, lastName, middleName, dateOfBirth, gender, phone, email, nationality (?string), nationalityOther, bloodType, address, currentPassword, newPassword, newPasswordConfirmation, showPhoneTransferConfirmModal.
- Computed: visiblePatients (:100-105) via PatientPortalService::listVisiblePatientsForViewer(auth id) (UNVERIFIED; own + guardian-linked); identityTargets (:112-119, one per user_id); selectedPatient (:121-129); selectedTargetUser (:131-135); showIdentitySelector (:137-141, true when >1 identity); isEditingAsGuardian (:143-149, target user != auth); guardedDisplayName (:151-162); showPasswordSection (:164-168, = not guardian); currentGuardianLink (:170-184) via findActiveGuardianLink (UNVERIFIED); canEndGuardianAccess (:186-196): guardian AND link AND normalised phone matches /^\+961[0-9]{6,10}$/ (:195); phoneTransferOldNumber/NewNumber (:198-208); remindersEnabled (:377-381) = selectedPatient.appointment_reminders_enabled ?? true.

2. METHODS, AUTH, WRITES
| Method | Lines | Checks | Service / writes | Audit | Message / result |
| selectPatient(int) | :262-271 | id must be in visiblePatients else silent return | sets selectedPatientId; resetValidation; refill form (discards unsaved edits silently) | none | none |
| saveProfile() | :273-375 | selectedTargetUser/Patient null -> abort 404 (:278-280); authorize('update', targetPatient) (:282) | phone normalised via PhoneE164Normalizer::formatOrBlank (:286); validate(...) (:288-297); buildChangedIdentityData diff (:299, :530-566); if no changes -> info notice (:301-308); phone change for guardian -> requiresGuardianPhoneTransferConfirmation (PatientIdentityService, UNVERIFIED) (:310-322) strips phone; UpdateSharedPatientIdentityAction::execute(targetUserId, data, actorUserId, 'patient') (:326-331) | none in Profile.php; UNVERIFIED in action | ValidationException from action mapped to addError per field (:332-343). Refresh form from DB (:348). Notices listed in section 3. |
| confirmPhoneTransferAccess() | :224-260 | link null -> 403; canEndGuardianAccess else 403; authorize('update') (:228-233) | TransferGuardianPortalAccessAction (guardianPatientId, actorUserId, patientPhone) (:237-241) | UNVERIFIED | Notice "Access transferred" (:255-259); closes modal; reloads selection |
| openPhoneTransferConfirmModal() | :210-217 | link null -> 403; canEnd else 403 | sets modal flag | none | none |
| cancelPhoneTransferAccess() | :219-222 | none | closes modal | none | none |
| saveReminderPreference(bool) | :383-404 | isPatient 403 (:385); patient null -> 403 (:387-388) | SetPatientAppointmentRemindersAction::execute(SetPatientAppointmentRemindersData(patientId, actorUserId, enabled)) (:390-393); AuthorizationException -> abort 403 (:394-396) | UNVERIFIED | success notice (:400-403); unset cache |
| savePassword() | :406-440 | abort 403 unless showPasswordSection (:408); authorize('updatePassword', user) (:410-412) | validate (:414-418); Hash::check (:420); UserService::updatePassword(user, UpdateAuthenticatedUserPasswordDTO(password, confirm_password)) (:426-432) | UNVERIFIED | success notice; reset three password fields (:434-439) |

Validation rules
- Identity: UpdatePhysioPatientProfileRules::patientPortalIdentityRules(targetUserId, !isEditingAsGuardian) + patientPortalContactRules() (:288-297). Rules are UNVERIFIED (class not in extract). Only the custom message is visible: 'phone.regex' => PhoneNumberRules::invalidMessage() (:523-528).
- Password: currentPassword required|string; newPassword required|string|Password::min(8); newPasswordConfirmation required|string|same:newPassword (:414-418). Messages are Laravel defaults (lang/en/validation.php not in extract).
- Hard-coded: 'The current password is incorrect.' (:421) on currentPassword error; this path does NOT reset the fields.

3. ELEMENT TABLE (blade: resources/views/filament/patient/pages/profile.blade.php; CSS: public/css/filament/Patient/Pages/profile.css; abbrev profile.css)
| Element (class) | Size/wt/LH | Colour | Box | Radius/border/shadow | Icon / text |
| Guardian banner .pt-prof-guardian-banner (profile.css:9-25; blade:45-52, shown when guardian) | 0.8125rem / 600 | #0369A1 | flex center gap .5rem, mb 1rem, padding .75rem 1rem | radius .875rem (14px), border 1px #BAE6FD, bg #E0F2FE | user svg 15px (blade:47-48). Text "Editing: {name}’s profile" |
| Header .admin-page-header (patient-panel.css:170-244) | title 28px/700 (patient-panel.css:215-222); subtitle 0.93rem | title var(--pt-text); subtitle var(--pt-text-muted) | | | Title "Profile"; subtitle "Manage your identity, contact details, and account password." (blade:56-59) |
| Selector section .pt-prof-selector-section (only if >1 identity; blade:61-99; profile.css:27-29) | | | mb 1.25rem | | |
|   .pt-prof-selector-label (:31-38) | 0.6875rem / 600 / ls .08em / UPPERCASE | #94A3B8 | mb .625rem | | "Whose profile are you editing?" |
|   .pt-prof-selector-grid (:40-44) | | | grid repeat(auto-fill, minmax(220px,1fr)), gap .75rem | | |
|   .pt-prof-selector-card (:46-63) | | | flex center gap .75rem, width 100%, padding .875rem 1rem | radius .875rem, border 1.5px #E2E8F0, bg #fff; hover border #BAE6FD + shadow 0 2px 8px rgba(14,165,233,.10) | button wire:click selectPatient(id) (blade:74-80) |
|   --active (:65-69) | | | | border #0369A1, bg #E0F2FE, shadow 0 0 0 3px rgba(14,165,233,.16) | |
|   .pt-prof-selector-avatar (:71-83) | 0.75rem / 700 | #0369A1 on #E0F2FE | 2.25rem square | radius .625rem | initials |
|   .pt-prof-selector-name (:92-96) | 0.875rem / 600 | #0F172A | | | name or "Patient" |
|   .pt-prof-selector-meta (:98-101) | 0.75rem | #64748B | | | "Your account" or "Managed profile" (blade:84-88) |
|   .pt-prof-selector-check (:103-107) | | #0369A1 | margin-left auto | | check svg 16px stroke 2.5 |
| Identity card .pt-prof-main (profile.css:116-123) | | bg #fff | width 100% | radius 1.25rem (20px), border 1px #E2E8F0, overflow hidden, shadow 0 1px 4px rgba(15,23,42,.05) | |
| Layout .pt-prof-layout (:109-114) | | | flex col gap 1.25rem | | |
| Toggle header button .pt-prof-card-header--toggle (:125-145) | | bg #fff, hover #F8FAFC | flex center gap 1rem, padding 1.25rem 1.5rem, border-bottom 1px #F1F5F9, width 100% | | |
|   .pt-prof-header-icon (:181-192) | | colour #0369A1, bg #E0F2FE | 2.75rem square | radius .75rem, border 1px #BAE6FD | user svg 22px stroke 1.5 (blade:111-113) |
|   .pt-prof-title (:194-200) | 1.0625rem (17px) / 700 / ls -0.01em | #0F172A | mb 3px | | "Identity & Contact" |
|   .pt-prof-subtitle (:202-206) | 0.8125rem | #64748B | | | open: "Update your name, contact details, nationality, and address"; closed: "Tap to expand" (blade:117) |
|   .pt-prof-chevron (:152-164) | | #94A3B8; open #0369A1 | transition transform 200ms; rotate 90deg when open | | chevron-right svg 18px stroke 2 |
| Collapse .pt-prof-collapse (:166-179) | grid rows 0fr->1fr, transition 220ms; inner overflow hidden | | | | identity open by default (blade:25); password closed (blade:26) |
| Form .pt-prof-form (:208-213) | flex col gap 1.25rem | | padding 1.5rem (24px) | | |
| Grid .pt-prof-grid (:215-245) | | | 4 cols gap 1rem 1.25rem; 2 cols <=1100px; 1 col <=640px | | |
| Field .pt-field (:247-255) | | | flex col gap 6px; .pt-field--full spans all | | |
| Label .pt-label (:257-261) | 0.78rem (12.5px) / 600 | #374151 | | | |
| Input .pt-input (:263-291) | 0.875rem | #111827 on #fff | height 2.75rem (44px), min-height 44px, padding 0 .85rem | radius .6rem (9.6px), border 1px #d1d5db; hover #cbd5e1; focus border #0EA5E9 + shadow 0 0 0 3px rgba(14,165,233,.16) | |
| Error state .pt-input--error (:287-291) | | | | border #ef4444 !important, shadow 0 0 0 3px rgba(239,68,68,.12) | |
| Placeholder (:652-654) | | #94A3B8 | | | |
| Select (:293-301) | | | padding-right 2rem; chevron-down data-URI, 1rem at right .75rem | | |
| Textarea .pt-input--textarea (:547-554) | | | height auto, min-height 5.5rem, padding .65rem top/bottom, lh 1.5, resize vertical | | |
| Field error .pt-field-error (:521-526) | 0.75rem / 500 | #EF4444 | margin 0 | | |
| Label hint .pt-label-hint (:528-536) | 0.6875rem / 400 / ls 0 | #94A3B8 | block, mt .125rem | | Address hint "Town · District / Caza · Street · Building · Floor" |
| Optional .pt-label-optional (:538-545) | 0.6875rem | #94A3B8 | ml .25rem | | "(optional)" for guardians only (blade:199-204) |

Identity fields (blade:131-268), in order, with labels:
- "First name" (wire:model firstName, autocomplete given-name, x-name-capitalize) (blade:134-143)
- "Last name" (blade:147-157)
- "Middle name" (blade:160-170)
- "Date of birth" type=date (blade:173-182)
- "Gender" select: "— Select —", "Male" (value male), "Female" (blade:185-196)
- "Phone" <x-phone-country-input model=phone> (blade:199-213); styles profile.css:307-391 (phone-country-input), flag-select trigger min-width 7.25rem
- "Email", type=email, placeholder "you@example.com" (blade:216-226)
- "Nationality" <x-nationality-select> (blade:229-237); styles profile.css:440-502
- "Blood type" select "— Select —" + BloodType enum values (blade:240-252)
- "Address" textarea, placeholder "e.g. Tripoli, Mina District, Corniche St, Building Nour, Floor 2" (blade:255-267)

Actions .pt-prof-actions (profile.css:556-569): flex end, gap .75rem, mt .25rem, pt 1rem, border-top 1px #f1f5f9. Button .tm-btn.tm-btn--primary min-width 10rem (:566-569), bg var(--pt-primary) (patient-panel.css:289-299). Label x-loading.busy-button: "Save changes" / busy "Saving…" (blade:271-273).

Password card .pt-prof-password-section (profile.css:616-618; blade:281-410; hidden for guardian)
- Header same toggle pattern, icon .pt-prof-header-icon--password (profile.css:620-624) lock-closed svg 22px. Title "Change Password" (capital P), subtitle "Update your account password" (open) / "Tap to expand" (blade:297-298).
- Grid .pt-prof-password-grid (profile.css:626-642): 4 cols gap 1rem 1.25rem, 2 cols <=1100, 1 col <=640.
- Labels "Current password" / "New password" / "Confirm new password". Placeholders "Enter current password" / "Enter new password" / "Repeat new password" (blade:319-382).
- Eye toggle .pt-eye-btn (profile.css:661-681): absolute right .25rem, 44x44, colour #94A3B8; hover #0EA5E9. aria-label "Toggle visibility" (hard-coded). eye / eye-slash inline svg 16px stroke 1.5. .pt-input--password padding-right 2.75rem (:648-650).
- Errors .pt-field-error under each field.
- Button "Update password" / busy "Updating…" (blade:401-403).

Appearance card .pt-appearance-card (treatment-experience.css:151): "Appearance", "Choose a comfortable theme for your account." + @livewire PatientThemeSelector (blade:431-437; component not in extract).

Reminders card .pt-prof-reminders-card (profile.css:731-741): flex, center, space-between, gap 1rem, mb 1rem, padding 1rem, radius 14px, border 1px var(--pt-border), bg var(--pt-surface). <=640: padding .875rem (:784-787).
- Title h2.pt-section-title "Appointment reminders" (patient-panel.css:345-359): 0.9375rem / 700 / ls -0.01em / var(--pt-text).
- Hint .pt-section-hint (treatment-experience.css:119): "Get a WhatsApp message before each appointment." 0.875rem / var(--pt-text-secondary).
- Switch button role=switch .pt-prof-reminders-switch (profile.css:747-767): 3rem x 1.75rem (48x28), radius 999px, bg #cbd5e1; aria-checked true -> bg var(--pt-primary). Disabled opacity .6, cursor wait. <=640: 3.25rem x 2rem.
- Knob (:769-782): 1.375rem (22px) white circle at top .1875rem / left .1875rem; checked translateX(1.25rem). <=640 knob 1.625rem.
- Click handler: wire:click saveReminderPreference(!remindersEnabled) (blade:423). aria-labelledby title.

Guardian danger zone .pt-prof-card--danger-zone (profile.css:698-704; blade:439-461; only if guardian AND currentGuardianLink): margin-top 1.5rem, padding 1.25rem 1.5rem, radius .875rem, border 1px #fecaca, bg #fef2f2.
- Title .pt-prof-danger-title (:706-711): 0.9375rem / 600 / #991b1b. Text "Guardian access".
- Desc .pt-prof-danger-desc (:713-718): 0.8125rem / lh 1.5 / #7f1d1d / mb 1rem. Text "To end your access to {name}’s account, first enter their phone number in the form above. Portal login will move to that number and they will receive a WhatsApp activation link." (blade:442-446)
- Hint .pt-prof-danger-hint (:720-725; shown unless canEndGuardianAccess): 0.75rem / lh 1.45 / #b45309. Text "Add a complete patient phone number (e.g. +96170123456) above to enable this action." (blade:448-450)
- Button .tm-btn.tm-btn--danger "End my access to this profile" (blade:452-459), disabled unless canEndGuardianAccess; click sets modal flag and calls openPhoneTransferConfirmModal.
- Note .pt-prof-card (base class) is NOT defined in the extract; only --danger-zone is.

Phone transfer confirm <x-confirm-modal> (blade:464-501; guardian only): title "Transfer portal login?"; body "Are you sure you want to add this phone number? This will move portal login to {new} and you will no longer be able to log in with {old}." (phone rendered with @phoneDisplay). Buttons: "Cancel" (tm-btn--cancel) / "Confirm transfer" (tm-btn--danger, busy "Transferring…"). Modal styles not in extract.

4. STATES (exact text)
- Guardian vs self: guardian banner, selector "Managed profile" vs "Your account", phone "(optional)", password section hidden, danger zone shown when link exists.
- Single identity: selector hidden (blade:61).
- No visible patient: form empty (resetProfileForm, Profile.php:447-449); Save then aborts 404 (:278-280).
- Save results (Notifications via Filament Notification):
  - no diff: title "No changes to save." (info) (:302-304)
  - phone change needing guardian confirmation: title "Profile updated", body "Confirm the phone transfer to finish moving portal login to the patient." (info) (:362-366), modal opens (:355-357). If only phone changed, returns early.
  - success: "Profile updated successfully." (success) (:371-374)
  - validation: field errors via addError (blade shows @error text).
- Phone transfer confirmed: "Access transferred" / "Portal access has moved to the patient's phone number. They will receive a WhatsApp activation link." (success) (:255-259)
- Reminders: "Appointment reminders are on." / "Appointment reminders are off." (success) (:400-403)
- Password: success "Password updated successfully." (:436-439); wrong current: field error "The current password is incorrect." (:421)
- Validation messages for password: Laravel defaults (unverified). Phone regex message: PhoneNumberRules::invalidMessage() (UNVERIFIED text).

5. INTERACTIONS SUMMARY
- Save profile -> saveProfile (see table). Writes via UpdateSharedPatientIdentityAction (UNVERIFIED tables). Audit: none in Profile.php.
- Toggle reminders -> saveReminderPreference(bool). Writes via SetPatientAppointmentRemindersAction (UNVERIFIED). Audit: none visible.
- Save password -> savePassword. Writes via UserService::updatePassword (UNVERIFIED). Audit: none visible. Redirect: none (same page).
- Phone transfer (guardian) -> confirmPhoneTransferAccess -> TransferGuardianPortalAccessAction (UNVERIFIED).
- Notes: after successful identity save, form is refreshed from DB (refreshIdentityFormFromDb, :465-473).

Findings
- canEndGuardianAccess regex is Lebanon-only (+961) (Profile.php:195) and the hint hard-codes +961 (blade:449).
- Password failure does not clear fields (only success does, :434).
- The Password section is hidden for guardians in markup (blade:281) and the action also 403s (Profile.php:408).
- Hard-coded English everywhere (no __() keys in any of the three PHP/blade files).
- Two selectors tie in sort (5).
- .pt-prof-sidebar*, .pt-prof-tips, .pt-prof-loading, .pt-field--modal (profile.css:585-603, 571-575, 727-729) are unused by this blade.

========================================================================
(c) NOTIFICATIONS
========================================================================
Classes:
- main:app/Filament/Patient/Pages/Notifications.php
- main:app/Filament/Shared/Pages/BaseNotificationsPage.php (abbrev BaseNotificationsPage.php)
- View: main:resources/views/filament/shared/pages/notifications.blade.php (abbrev notifications.blade.php) + partials under resources/views/filament/shared/pages/partials/ (notifications-controls, notification-item, notification-detail-modal)
- CSS: main:public/css/filament/shared/notifications.css (abbrev notifications.css); patient-panel.css; dark-overrides.css.

1. PAGE CLASS
- Slug 'notifications' (Notifications.php:19-22) -> /patient-dashboard/notifications. Icon heroicon-o-bell (:13), sort 5 (:15), navigationGroup null (:17). Label 'Notifications' (BaseNotificationsPage.php:457-460). Title 'Notifications' (:442-445). Heading/subheading null (:447-455). Navigation badge: null (:432-435) and badge colour 'danger' (:437-440). The sidebar NotificationBadge Livewire is rendered at sidebar-nav-groups.blade.php:99,163 and mobile-nav.blade.php:16-18.
- View: 'filament.shared.pages.notifications' (BaseNotificationsPage.php:43).
- Notifications.php mount() (:24-29): parent mount (abort 403 when no user, :45-48), then abort 403 unless isPatient (:28).
- Page header: only admin renders a header (notifications.blade.php:99-122). Patient-panel CSS hides every Filament header (patient-panel.css:160-167). So the patient page has NO visible title or subtitle. panelTitle/panelSubtitle ('Your notifications and activity updates.' for patient, BaseNotificationsPage.php:143-155) are not rendered.
- Public state (BaseNotificationsPage.php:20-41): activeTab 'all', activeDateRange 'all_time', search '', customFrom/customTo, selectedIds[], selectAll, showCustomDateInputs, currentPage 1, #[Locked] viewingNotificationId, PER_PAGE 50.
- Data scope: every service call uses auth()->id() (e.g. :54-55, :70, :115-116, :140, :239, :316, :324); no patient scoping. Guardians see only their own user notifications.
- Authorization: openNotificationDetail (:237-262) throws AuthorizationException('You are not allowed to view this notification.') if findForUser null (:240-243). Hard-coded English. The page has no other abort; the item click only reaches methods scoped to the user.

2. METHODS (BaseNotificationsPage.php unless noted)
| Method | Lines | Behaviour | Writes/Service | Audit | UI feedback |
| setTab(string) | :165-169 | sets activeTab, resets page/selection | none | none | none |
| updatedSearch | :171-174 | reset page/selection | none | | |
| normalizedSearch | :176-181 | trim; min 2 characters else null | none | | |
| setDateRange(string) | :183-193 | sets range; custom shows inputs; non-custom clears custom dates | | | |
| updatedCustomFrom/To | :195-203 | reset list only when custom | | | |
| clearDateRange | :205-212 | back to all_time | | | "Clear range" button |
| gotoPage(int) | :89-95 | clamps to lastPage; clears selection | | | pagination footer |
| nextPage/prevPage | :97-105 | | | | |
| markAsRead(int) | :230-235 | NotificationService::markAsRead(id, auth) then refresh | writes read flag | none | not bound to any UI (grep: only openNotificationDetail calls the service) |
| openNotificationDetail(int) | :237-262 | findForUser else AuthorizationException. ExportReadyDownloadGate::actionUrl. If unread -> markAsRead. If downloadUrl -> dispatch('download-notification-export', url) and do NOT open modal. Else viewingNotificationId=id and dispatch('open-notification-detail') | markAsRead | none | opens detail modal, or triggers a browser download |
| closeNotificationDetail | :305-308 | nulls viewing id | | | |
| markAllAsRead | :322-329 | NotificationService::markAllAsRead(auth) | writes | none | no toast; modal closes via .finally |
| bulkMarkAsRead | :358-381 | selectAll -> markAllAsReadFiltered(filters); else markAsRead per selected id | writes | none | no toast |
| bulkDelete | :331-356 | selectAll -> deleteAllFiltered(filters); else bulkDelete(ids); resets page 1 | writes/permanently deletes | none | no toast |
| cancelSelection | :299-303 | clears selection | | | "Cancel" button |
| updatedSelectAll(bool) | :383-393 | selects IDs of the CURRENT page only (<=50), though the label says "Select all {total}" | | | |
| updatedSelectedIds | :395-399 | selectAll = count == page count | | | |
| #[On('notification-inbox-updated')] onNotificationInboxUpdated | :276-281 | realtime refresh (Echo) | | | |
| refreshSidebarBadge | :268-271 | dispatch('refresh-sidebar') | | | |
| groupNotificationsByDate | :404-430 | TODAY / THIS WEEK / EARLIER by created_at (isToday, isCurrentWeek) | | | |
| getViewingNotificationProperty | :310-320 | findForUser for viewing id | | | |
Auth: none beyond auth-scoped service calls, plus Notifications.php:28 isPatient.

3. ELEMENT TABLE (notifications.css lines unless noted; patient rules at :1500-1537, :1507-1520, :2025-2153)
Root and shell
| .notif-page (notifications.css:8-25) | 14px / lh 1.5 | color var(--physio-text, #111827) (falls back to #111827 unless --physio-text is defined on patient) | padding 0 (patient :28-35 & patient-panel.css:270-276 !important) | | |
| Patient tokens (:1500-1505) | | --notif-primary #0EA5E9, --notif-primary-soft rgba(14,165,233,.08), --notif-primary-border rgba(14,165,233,.22); --color-primary var(--pt-primary) (:1535-1537) | | | |
| Base tokens (:8-25) | | --notif-surface #fff, --notif-border #e5e7eb, --notif-muted #6b7280, --notif-text, radius .75rem (12px), shadow 0 1px 2px rgba(15,23,42,.04) | | | |
| .notif-page__inner (:37-41) | | | flex col gap 1.25rem | | |
| .notif-card (:43-48) | | bg var(--notif-surface) | | radius var(--notif-radius), border 1px var(--notif-border), shadow | |
Controls card (notifications-controls.blade.php:24)
| .notif-controls (:56-59) | | | padding .85rem 1rem | card | |
| .notif-controls__row (:61-66) | | | flex center space-between gap .75rem 1rem | | |
| .notif-controls__left (:68-74) | | | flex center gap .5rem, flex 1 | | |
| Search field .notif-controls__search (:76-80) | | | flex 1 1 16rem, max-width 24rem | | |
| .notif-controls__search-field (:118-129) | | | min-height 2.25rem (36px), padding .45rem .75rem, gap .5rem | radius .75rem, border 1px var(--notif-border), shadow 0 1px 2px rgba(15,23,42,.04); focus-within border var(--notif-primary-border) + ring | magnifying-glass (heroicon-o-magnifying-glass, 1rem, :136-141) |
| .notif-controls__search-input (:143-154) | 0.875rem / lh 1.25rem | var(--notif-text) | min-height 1.5rem | no border | placeholder "Search notifications…" colour var(--notif-muted) (:156-158) |
| Clear button .notif-controls__search-clear (:164-184) | | colour var(--notif-muted), hover bg color-mix(border 55%) | 1.5rem square | | x-mark (heroicon-o-x-mark, 1rem, :186-189); aria-label "Clear search" |
| Hint .notif-controls__search-hint (:191-195) | 0.75rem | var(--notif-muted) | margin .45rem 0 0 | | shown when exactly 1 char: "Type at least 2 characters to search" (partial:217-219) |
| Filter trigger .notif-controls__filter-trigger (:197-218) | | colour var(--notif-muted); hover/expanded colour var(--notif-primary), bg var(--notif-primary-soft) | 2.5rem square (40px) | radius .75rem, border 1px var(--notif-border) | adjustments-horizontal (heroicon-o-adjustments-horizontal, 1.15rem, :220-223); aria-label "Open notification filters" |
| Active dot .notif-controls__filter-dot (:225-234) | | bg var(--notif-primary) | 0.4rem (6px), top/right .45rem | ring 2px surface | shown when tab != all or range != all_time (partial:17-18, 62-64) |
| Dropdown .notif-controls__dropdown (:236-248) | | bg var(--notif-surface) | absolute right 0, top calc(100% + .5rem), width min(22rem, 100vw-2rem), padding 1rem, z 50; <=767 full width (:293-298) | radius var(--notif-radius), border 1px var(--notif-border), shadow + 0 10px 30px rgba(15,23,42,.12) | Alpine show, closes on outside click or Esc (partial:67-82) |
| .notif-toolbar__label (:435-441) | 0.6875rem / 700 / ls .08em / UPPERCASE | #9ca3af | | | "Type", "Period" (partial:85,108) |
| .notif-period-pills (:443-452) | | bg #f9fafb | flex wrap gap .35rem, padding .25rem | radius .625rem, border 1px var(--notif-border) | |
| .notif-period-pills button (:454-480) | 0.8125rem / 500 / lh 1.2 | colour var(--notif-muted); active colour var(--notif-text), bg #fff, border var(--notif-border), shadow 0 1px 2px rgba(15,23,42,.05) | padding .45rem .85rem | radius .45rem | Type tabs: "All", "Unread", "System", "Activity". Period pills: "Today", "This Week", "This Month", "All Time", "Custom" |
| .notif-pill-badge (:482-500) | 0.6875rem / 700 / lh 1 | bg #e5e7eb, fg #374151; unread bg #dc2626 fg #fff | min-width 1.15rem, height 1.15rem, padding 0 .35rem | radius 9999px | count shown when >0 |
| Custom dates .notif-custom-dates (:833-867): label .notif-custom-dates__label 12px/600 uppercase #6B7280 "From" / "To"; input[type=date] height 36px, padding 0 12px, border 1px #D1D5DB, radius 8px, min-width 160px | | | | | |
| "Clear range" .notif-date-clear (:804-824): dashed border #D1D5DB, colour #9CA3AF; hover #DC2626 | 13px/500 | | height 36px, padding 0 12px | radius 9999px | icon x-mark 14px (:826-830); text "Clear range" |
| Empty-period hint .notif-date-empty-hint (:796-801) | 13px | #9CA3AF | margin 0 | | "No notifications in this period." when range != all_time and total 0 (partial:159-161) |
Actions (partial:166-214)
| .notif-controls__actions (:87-96) | | | flex, nowrap, gap .45rem, margin-left auto, min-height 2.25rem | | |
| "Mark read" button .tm-btn.tm-btn--compact.tm-btn--secondary (partial:167-176) | | | disabled when no selection (aria-hidden, tabindex -1) | | check icon (x-ui.icon name check, size-4) |
| Selection count .notif-controls__selection-count (:106-116) | 0.8125rem / 600 | var(--notif-primary) | min-height 2rem | | "{n} selected" or "All {total} selected" (partial:178-185) |
| "Delete" .tm-btn--compact.tm-btn--danger | | | | | x-ui.icon trash; opens delete confirm (partial:186-193) |
| "Cancel" .tm-btn--ghost | | | | | calls cancelSelection (partial:194-200) |
| "Mark all as read" [data-notifications-mark-all-read] (partial:203-213) | | | | | only if globalUnreadCount > 0; opens confirm |
| Compact button rules (:518-529): .notif-page .tm-btn { min-height:0 } vs patient-panel.css:278-286 .fi-panel-patient .tm-btn { min-height:44px }. Equal specificity, so the later-loaded rule wins; load order NOT verified. | 2rem height, 0 .75rem padding, 0.8125rem / 600, radius .5rem, gap .35rem | | | | |
Inbox list
| .notif-inbox (:555-559): flex col gap .5rem | | | | | |
| Pinned security label: section-label "Security alerts", inside a notif-list card (blade:135-147). Unread security items are pinned and excluded from the date groups (blade:20-26). | | | | | |
| .notif-section-label (:1013-1020): 0.72rem (11.5px) / 700 / ls .08em / UPPERCASE / var(--notif-muted) | | | margin .75rem 0 .5rem | | Group labels "TODAY", "THIS WEEK", "EARLIER" (BaseNotificationsPage.php:412-424) |
| .notif-list.notif-card (:1022-1030): flex col, overflow hidden, radius | | | | | |
| Select-all row .notif-select-all-row (:995-1006): 13px; colour var(--notif-muted); bg #f9fafb; border-bottom 1px var(--notif-border); padding 8px 12px 8px 16px; min-height 44px (:1195-1198) | | | | | Text "Select all {totalFiltered} notifications" or "All {totalFiltered} selected" (blade:165-170). Shown on first group only. |
| Row .notif-item (:1033-1044): grid auto / minmax(7rem,11rem) / minmax(0,1fr) / auto / auto; column-gap 10px; padding 0 12px; min-height 48px; border-bottom 1px #f3f4f6; bg var(--notif-surface); cursor pointer | | | | | role=button, Enter opens (item:35-36) |
| Row hover (:1050-1052) | | bg #f8fafc | | | |
| Unread (:1054-1060) | | bg color-mix(#dc2626 4%, white); hover 8% | | | |
| Export-ready (:1062-1064) | | | | border-left 3px #0ea5e9 | |
| Export-failed (:1066-1068) | | | | border-left 3px #dc2626 | |
| Selected (:876-882) | | bg var(--notif-primary-soft) !important | | | |
| Checkbox .notif-checkbox (:1183-1198): 44x44 hit area | | | | | |
| .notif-checkbox__box (:1204-1213) | | | 18x18 | border 1px #9ca3af, radius 4px; checked bg var(--primary-color) = #0EA5E9 (patient :1501) with white check svg 14px (:1225-1232) | |
| .notif-item__from (:1088-1100) | 0.875rem / 400 (700 unread) | #202124 | ellipsis | | senderName (presenter; UNVERIFIED text) |
| .notif-item__subject (:1112-1126) | | #202124 (700 unread) | inline-flex, max-width 45%, ellipsis | | title; export icons download / exclamation-triangle 1rem (:1070-1078, item:56-60) |
| .notif-item__sep (:1128-1131) | | #9aa0a6 | | | "—" (only when preview non-empty) |
| .notif-item__preview (:1133-1143) | | #5f6368 (#3c4043 unread) | ellipsis | | body preview (presenter; UNVERIFIED) |
| .notif-item__main (:1102-1110) | 0.875rem / lh 1.35 | #5f6368 | flex baseline gap .35rem | | |
| .notif-item__date (:1145-1158) | 0.75rem / 400 (700 unread) | #5f6368 (#202124 unread) | min-width 4.5rem, padding-left 8px, right aligned | | today "g:i A" (e.g. 3:05 PM); this year "M j"; older "M j, Y" (item:9-16). title attr "M d, Y g:i A". |
| .notif-item__trail (:1160-1167) | | #9ca3af | width 1.25rem | | chevron-right 1rem (:1169-1175) |
| .notif-item__controls (:1177-1181) | | | inline-flex | | |
Responsive
- <=640: .notif-item grid auto / minmax(0,1fr) / auto / auto; .notif-item__from hidden (:1239-1267); patient grid override (:1247-1249).
- <=1100: row becomes 44px / minmax(0,1fr) / auto / auto; min-height 68px; padding .625rem .75rem; subject/preview wrap; separator hidden; touch targets 44px (:1269-1352).
- <=767: controls stack column; filter dropdown full width (:261-299).
- (hover:none) coarse: min 44px targets (:1610-1627).
Pagination (blade:197-213; wrap :1354-1362): x-ui.pagination-footer total, per-page 50, label "notifications"; styles shared/pagination-footer.css (not itemised). Shown only when total > 0.
Empty state (blade:183-193, only if no pinned security alerts): x-ui.empty-state title "No notifications yet", description "Notifications will appear here when there is activity on your account.", icon bell (.tl-empty-state__icon 2rem). Default variant styles per empty-state.css (see Case section).
Detail modal (partials/notification-detail-modal.blade.php): x-form-modal title = notification title or 'Notification'; subtitle 'M d, Y · g:i A'; overlay .notif-detail-overlay; modal .notif-detail-modal max-width 34rem (:1545-1548). Body .tm-section label "Message" (tm-label); message .notif-detail-message padding 1rem 1.1rem, border 1px #e5e7eb, radius .875rem, bg #fff, 0.9375rem / lh 1.65 / #374151 / pre-wrap (:1558-1568). Empty message: "No additional message provided." in .notif-detail-message__empty (italic #9ca3af, :1570-1573). Expired export: .notif-detail-message--warning "This download link has expired. Please request a new export." (partial:37-41; modifier class has no rule in notifications.css). Footer: "Close" (tm-btn--cancel) and "Download" (tm-btn--primary anchor, target _blank, rel noopener) only when action_url is present and not expired (partial:45-58).
Confirm modals (blade:216-307):
- "Mark all as read?" subtitle "All {globalUnread} unread notifications will be marked as read." body "This will mark all {globalUnread} unread notification(s) as read. This cannot be undone." Buttons "Cancel" / "Mark all as read" (busy "Marking…").
- "Delete notifications?" subtitle "This action cannot be undone." body "Are you sure you want to permanently delete all {total} notification(s)?" when selectAll, else "…delete {count} notification(s)?". Buttons "Cancel" / "Delete" (busy "Deleting…").
Patient dark (notifications.css:2025-2153; dark-overrides.css none for notif): page bg #0f172a, text #fff; surfaces #111c34 (:2039-2058); unread/selected #1f3354, hover #284268 (:2071-2080); pills/badges #1f3354; text #fff (:2082-2126); checkbox box #0b1326 (:2128-2132); primary button bg #1f3354 (:2142-2148); stat icon #1f3354 (:2150-2153). These selectors use html[data-theme='dark'].

4. STATES (exact)
- Empty inbox: "No notifications yet" / "Notifications will appear here when there is activity on your account." (blade:186-187).
- Filtered empty: "No notifications in this period." (partial:160) only for a non-all_time range with zero total.
- Search under 2 chars: "Type at least 2 characters to search" (partial:218).
- Selection: "{n} selected" / "All {total} selected"; actions Mark read, Delete, Cancel shown only with selection (partial:178-200).
- Unread: row bold, red tint; "Mark all as read" button only when unread > 0 (partial:203).
- Pinned security alerts: label "Security alerts" (blade:137).
- Download-type rows (export ready/failed) open a browser download, not the modal (BaseNotificationsPage.php:245-258). URL source ExportReadyDownloadGate: UNVERIFIED.
- Errors: AuthorizationException "You are not allowed to view this notification." (BaseNotificationsPage.php:242). No toasts anywhere on this page.
- No Filament Notification::make calls on this page (grep verified in BaseNotificationsPage).

5. INTERACTIONS
| Control | Livewire/Alpine | Result | Audit |
| Search input (partial:31-38) | wire:model.live.debounce.300ms=search -> updatedSearch | list refresh, page reset | none |
| Filter trigger | Alpine store notifUi.filtersOpen | dropdown | none |
| Type pills (partial:88-100) | setTab('all'|'unread'|'system'|'activity') | list refresh | none |
| Period pills (partial:111-118) | setDateRange('today'|'this_week'|'this_month'|'all_time'|'custom') | custom reveals date inputs | none |
| From/To date (partial:132-141) | wire:model.live customFrom/customTo | refresh | none |
| Clear range (partial:149) | clearDateRange | back to all_time | none |
| Row click (item:35) | openNotificationDetail(id) | marks read if unread; opens detail modal or triggers export download | none |
| Row checkbox (item:43) | wire:model.live selectedIds | selection count; selectAll sync | none |
| Select all (blade:158-162) | wire:model.live selectAll -> updatedSelectAll | selects page IDs; bulk actions use filter scope when selectAll | none |
| Mark read (partial:169) | bulkMarkAsRead | marks selected, or all filtered if selectAll | none |
| Delete (partial:187) -> confirm -> bulkDelete | permanent delete; selectAll deletes all filtered | none |
| Mark all as read (partial:207) -> confirm -> markAllAsRead | global | none |
| Pagination (blade:199-211) | gotoPage | 50 per page | none |
| Modal close (detail partial:49) | closeNotificationDetailModal -> closeNotificationDetail | | none |
No redirects. Realtime: #[On('notification-inbox-updated')] and Echo listener (BaseNotificationsPage.php:276-281; blade:72-86).

Findings
- The patient page has no visible title or subtitle (blade:99-122 is admin-only; patient-panel.css:160-167 hides the Filament header).
- Orphaned partials: resources/views/filament/shared/pages/partials/notifications-stats.blade.php and notifications-toolbar.blade.php are not included anywhere (grep returned no includes). Their CSS (.notif-stats, .notif-stat*, .notif-toolbar*) is also unused.
- Select-all semantics mismatch: updatedSelectAll selects only the current page (BaseNotificationsPage.php:383-393), but the label says "Select all {totalFiltered}" and bulk actions run over the whole filter when selectAll is true.
- .notif-page .tm-btn { min-height: 0 } vs .fi-panel-patient .tm-btn { min-height: 44px } (notifications.css:518-520 vs patient-panel.css:278-286). Equal specificity; cascade order not verified.
- BaseNotificationsPage::markAsRead (:230-235) is public but no view calls it.
- Hard-coded English everywhere (no __() in BaseNotificationsPage.php, Notifications.php, or the three partials).
- No audit log on any notification action.
- Group label "TODAY" etc. uses server timezone (isToday/isCurrentWeek) (BaseNotificationsPage.php:412-417).

========================================================================
CROSS-CUTTING / PROOF SUMMARY
========================================================================
Routes: no patient routes in routes/*.php. Export/view routes are in PatientPanelProvider.php:83-114 and PatientExportController.php.
Audit names found in code: patient.case_report_downloaded (PatientExportController.php:51), patient.session_report_downloaded (PatientExportController.php:86). None on the view/* routes, Profile, or Notifications (in extract).
Abort codes: CaseDetail 403/404 (CaseDetail.php:49-72, 164-175); Profile 403/404 (Profile.php:83, 212, 213, 227, 228, 278-280, 385, 388, 408); PatientExportController 403/404 (lines above); EnsureUserIsPatient 403 (EnsureUserIsPatient.php:32); BaseNotificationsPage AuthorizationException (BaseNotificationsPage.php:242).
Enum/status values in tests: PatientReportsAccessStatus cases Pending, NotApplicable, Approved, Declined (tests/Feature/Domains/PatientPortal/PatientPortalSecurityPassTest.php:127-396).

Files I could not verify (must re-extract to confirm): everything under app/Domains, app/Core/Audit, app/Core/Export, lang/en/validation.php, throttle:pdf-exports limiter, base .tm-btn/.tm-modal/.tm-footer styles, x-ui components and their CSS (only pagination-footer.css and empty-state.css are present).
```
