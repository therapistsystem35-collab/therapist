# Appendix B: raw recon notes

Read-only notes collected on 2026-11-20/21. Paths starting with `main:` were read from a `git archive main` copy (never checked out); other paths are this branch (`work/from-play`). Kept verbatim as evidence for [the recon](../patient-panel-react-recon.md).

```text
READ-ONLY RECON: Patient panel "Home" (Reports / My Files) and "Therapist" (TherapistDetail) pages, main branch extract. Everything below was read only from main:. I did not touch /home/user/myproject.

LEGEND (absolute paths; base B = main:)
- RP  = B/app/Filament/Patient/Pages/Reports.php
- RB  = B/resources/views/filament/patient/pages/reports.blade.php
- RC  = B/public/css/filament/Patient/Pages/reports.css
- TP  = B/app/Filament/Patient/Pages/TherapistDetail.php
- TB  = B/resources/views/filament/patient/pages/therapist-detail.blade.php
- TC  = B/public/css/filament/Patient/Pages/therapist-detail.css
- PC  = B/public/css/filament/Patient/patient-panel.css (tokens :root 7-40, dark tokens 54-82)
- TE  = B/public/css/filament/Patient/treatment-experience.css (loaded globally via B/resources/views/filament/patient/styles.blade.php:14; OVERRIDES most RC/TC values, see cascade notes)
- DO  = B/public/css/filament/Patient/Pages/dark-overrides.css (loaded by both pages)
- MB  = B/public/css/filament/shared/manrope.css (font + --tl-type-* tokens)
- ES  = B/public/css/filament/shared/empty-state.css (.tl-empty-state*)
- BCSS = B/public/css/filament/shared/breadcrumb.css
- PP  = B/app/Providers/Filament/PatientPanelProvider.php
- SH  = B/resources/views/filament/patient/laralcn/shell-open.blade.php
- CS  = B/routes/console.php
- BCT = B/app/Filament/Concerns/ConvertsFilamentBreadcrumbsToPageItems.php
- T1  = B/tests/Feature/Domains/PatientPortal/PhaseDReportsAccessAndNotificationTest.php
- T2  = B/tests/Feature/Domains/PatientPortal/PatientPortalSecurityPassTest.php
- T3  = B/tests/Unit/Domains/PatientPortal/Repositories/PatientPortalCaseHydrateTest.php

NOT IN EXTRACT (cannot verify; flagged where relevant): app/Domains/PatientPortal/** (PatientPortalService, PatientPortalRepository, AutoDeclineStalePendingReportsAccessJob body, AutoDeclineStalePendingReportsAccessAction), PatientReportsAccessStatus enum, Patient/Injury/Notification models, EncryptedId, PhoneDisplayFormatter, the @phoneDisplay Blade directive, the updateReportsAccess policy, the x-ui.admin-page-header / x-ui.empty-state / x-ui.breadcrumb component sources, the base .tm-btn rule (no definition of .tm-btn base, .tm-btn--ghost or .tm-btn--cancel exists anywhere in the extract), Filament core CSS (.fi-page padding, page wrapper). Service signatures below are inferred from call sites only.

=====================================================================
PAGE A: REPORTS ("My Files" / Home)
=====================================================================
1. PAGE CLASS (RP)
- Class Reports extends Filament Page (RP:21).
- Nav: navigationIcon 'heroicon-o-home' (RP:23); navigation label 'Home' (RP:29); $title 'Home' (RP:27); navigationSort 1 (RP:31). Does NOT set $shouldRegisterNavigation, so it IS registered in navigation. Filament's built-in sidebar is off (PP:58 ->navigation(false)), but the custom shell builds nav from Filament::getNavigation() (SH:16, SH:106-109), so "Home" appears in the custom sidebar. Shell keeps Home active on therapist/case routes (SH:20-27).
- Route: getRoutePath '/' (RP:48-51), getSlug '' (RP:53-56). Panel path 'patient-dashboard' (PP:39) => URL /patient-dashboard. View 'filament.patient.pages.reports' (RP:25).
- Panel auth middleware: FilamentRedirectToLogin, EnsureUserIsPatient, RecordUserLastSeen (PP:78-82); ->login(null) (PP:40).
- mount() (RP:33-46): abort_unless(auth()->user()?->isPatient(), 403) (RP:35). Then once per session (session key 'patient_portal_promoted_{userId}', RP:40-41) it sets the flag and calls PatientPortalService::promoteNotApplicableReportsAccessForPortalViewer((int) auth()->id()) (RP:43-44). Flag is set before the call.
- Authorization on Reports: no userOwnsPatient check on the page itself; scope comes from listVisiblePatientsForViewer(userId) (RP:61-62). pendingCountdown() checks PatientPortalRepository::userOwnsPatient (RP:187). Approve/decline/dismiss use $this->authorize('updateReportsAccess', $patient) (RP:235, 250, 270; policy not in extract). dismissCareTeamNotice also early-returns if patientId not in visiblePatients (RP:265-267; tested by T2:285-294).
- No abort codes beyond the 403 in mount.
- Services called: PatientPortalService: listVisiblePatientsForViewer(int) (RP:61), activeRelationshipPatientIds(Collection) (RP:88), totalFilesCountForPatients(Collection) (RP:102), pendingCareTeamNoticesForPatients(Collection,int) (RP:154), injuryCountsByPatientId(Collection) (RP:228), findPatientWithUser(int) (RP:234,249,269), approveReportsAccess(int,int) (RP:237), declineReportsAccess(int,int) (RP:252), dismissCareTeamNotice(int,int) (RP:272). PatientPortalRepository::userOwnsPatient(int,int) (RP:187). Enum PatientReportsAccessStatus cases used: Pending, Approved, Declined, NotApplicable (RP:70,120,131,142; RB:93-111).
- Computed props (RP): visiblePatients (58-63); displayablePatients = visiblePatients minus Declined (65-72); connectedTherapistCount = visiblePatients->count() (74-78, NO declined filter); activeRelationshipPatientIds (85-90); activeTherapistCount (92-96); totalFilesCount (99-104; docblock says patient_document rows for all clinical user ids); pendingPatients/approvedPatients/declinedPatients (116-144; not referenced by RB); pendingCareTeamNotices (151-156); wardPatients = visiblePatients where user_id != auth id (161-169); isViewingAsGuardian (171-175); guardedFirstName = wardPatients.first().user.first_name (177-181, raw, no Str::title); injuryCountsByPatientId (225-230).
- Fields read: Patient.id, user_id, reports_access_status, pending_since, therapist (User first_name/last_name/phone/email), therapist.therapistProfile.type->value, user.first_name; injury counts via service.

2. STATES / EXACT TEXT (all strings HARD-CODED English; no __() or trans() anywhere in RP, RB, TP, TB; grep-confirmed)
- Guardian banner (RB:23-30) when wards exist: "Viewing: {first_name}'s account". Shown only if guardedName truthy.
- Care-team notice (RB:32-57) per pending notice: title and message come from DB notification rows (raw {{ }}). Button text "Got it" (RB:52), aria-label "Dismiss notice" (RB:50). Wrapper role=status aria-live=polite.
- Loading: no skeleton or loader in these blades. Only wire:loading.attr="disabled" on Got it (RB:48-49), Decline (RB:235-236), Approve (RB:244-245).
- Header copy: title "Your treatment" (RB:62), subtitle "Follow your care, review your sessions, and find your exercises." (RB:63). Passed as attributes to x-ui.admin-page-header.
- Stats (RB:66-79): values = connectedTherapistCount / activeTherapistCount / totalFilesCount. Labels: "Therapist" or "Therapists" (RB:69, ===1 ? '' : 's'), "With active care" (RB:73), "Files" (RB:77). Aria-labels (RB:67, 71, 75): "{n} connected therapists" (no plural logic, so "1 connected therapists"), "{n} active therapist|therapists", "{n} total files". Group aria-label "Care team summary" (RB:66).
- Section label "Your care team" (RB:87), shown only when displayablePatients is non-empty (RB:81).
- Card name: Str::title(first last) or "Your therapist" (RB:95-96).
- Card type: therapistProfile.type->value or "Therapist" (RB:97, 125). Raw enum value, no label map.
- Active/Inactive chip (RB:119-123): "Active" if relationship has active injury (service), else "Inactive".
- Summary "Contact therapist" (RB:128). Phone: @phoneDisplay(phone), href tel:. Email: raw address, href mailto:.
- Tag by status (RB:168-182):
  * Approved: "Access approved" (--sky).
  * Pending: "Pending approval" (--amber) plus countdown tag (see below).
  * NotApplicable: "Waiting for therapist" (--amber).
  * else: "Access declined" (--muted). UNREACHABLE on this page (RP:70 filters Declined).
- Countdown (RP:185-218, hard-coded, english pluralization):
  * "Expired" if now >= pending_since + STALE_AFTER_DAYS (constant in job, not in extract; T1:43-51 and T1:87-95 imply 7 days). Tag gets --expired modifier; button becomes disabled "Expired" (RB:250-256).
  * "{n} minute(s) remaining to approve" when <60 min (RP:205-207, ceil).
  * "{n} hour(s) remaining to approve" when <48 h (RP:211-213).
  * "{n} day(s) remaining to approve" otherwise (RP:215-217).
  * Returns null (no tag) if pending_since is null or user does not own patient (RP:187-193).
- Approved card, count row (RB:191-200): "No cases yet" if count 0, else "{n} case(s) on record" (Str::plural('case')) (RB:196, 198).
- Approved card, count 0 (RB:203-208): x-ui.empty-state title "No records yet", description "Cases and shared reports will appear here once your therapist adds them.", size "compact". No button rendered.
- Approved card, count >0, active (RB:209-216): link text "View treatment", aria-label "View treatment cases with {name}", class tm-btn tm-btn--primary.
- Approved card, count >0, inactive (RB:217-225): "View past record", aria-label "View past record for {name}", class tm-btn tm-btn--cancel (no CSS for tm-btn--cancel in extract).
- Pending, not expired (RB:229-248): buttons "Decline" (tm-btn tm-btn--ghost, wire:click declineAccess) then "Approve" (tm-btn tm-btn--primary, wire:click approveAccess). Both wire:target + wire:loading.attr disabled.
- NotApplicable (RB:258-265): disabled ghost button "Awaiting access".
- Declined / else (RB:266-273): disabled ghost "Unavailable". UNREACHABLE (filtered by RP:70).
- Empty, no displayable relationships (RB:282-297): x-ui.empty-state title "No reports yet", description "Your therapist hasn't shared any reports with you yet. Reports will appear here once they're available.", icon "document-text", actions slot = span.pt-badge.pt-badge--amber containing span.pt-badge-dot.pt-badge-dot--amber + text "Waiting for therapist". Note this copy also shows when the user has zero linked therapists.
- Badges: pt-badge--amber (above), tags listed above, Active/Inactive chips.

3. ELEMENT TABLE, top to bottom (LIGHT theme, resolved values after TE/DO cascade; "RC:n" = winning rule source; if TE overrides, TE:n shown)
Page-level:
a) Filament page header: hidden. RC:6-8 (display none). Title "Home" not shown.
b) .pt-guardian-banner (RB:24): display flex; align center; gap 10px (0.625rem); padding 10px 16px; font 13px (0.8125rem) / 600 / lh 1.4; colour #9A3412; bg #FFF7ED; border 1px solid #FED7AA with border-left 3px solid #F97316; radius 14px (0.875rem); width 100%; margin 0 auto; box-sizing border-box. RC:169-186. Icon: inline svg 15x15 (RB:25), stroke currentColor, stroke-width 1.5, path shape = Heroicons v2 outline "user" (matched by path, not verified). Dark: bg #111C34 !important (DO:73).
c) .pt-care-team-notices (RB:33): flex column; gap 10px; margin 0 auto 16px; width 100%. RC:189-197.
d) .pt-care-team-notice (RB:39): flex; align flex-start; justify space-between; gap 14px; padding 14px 16px; bg #F8FAFC; border 1px solid #E2E8F0; border-left 3px solid #94A3B8; radius 14px. RC:199-209.
e) .pt-care-team-notice-title (RB:41): 13px; 600; colour #0F172A; margin 0 0 4px. RC:239-244. Text = DB notification title.
f) .pt-care-team-notice-message (RB:42): 13px; 400; lh 1.45; colour #475569; margin 0. RC:246-251.
g) .pt-care-team-notice-dismiss (RB:44-53): font 12px (0.75rem) / 600; padding 6px 12px (0.375rem 0.75rem); radius 999px; border 1px solid #D1D5DB; bg #FFFFFF; colour #374151; cursor pointer. Hover bg #F9FAFB, border #CBD5E1. Disabled opacity .6. RC:216-237. Focus outline 3px solid var(--pt-primary) offset 3px (TE:29-32). No min-height.
h) .pt-page (RB:59): flex col; gap 1.25rem (TE:8-11 overrides PC:315 1.75rem); mobile <=767 gap 1rem (TE:176); padding 4px 0 16px (PC:319 top, TE:10 bottom); width 100%; max-width 1200px and margin auto at >=768 (TE:165).
i) Page header x-ui.admin-page-header (RB:61-64). Markup not in extract. Container PC:170-189: flex col, gap 0.6rem, margin-bottom 0.25rem; at >=768 row, space-between, align flex-start, gap 1rem.
   - Title "Your treatment": 28px at >=768 (PC:217 var(--tl-type-dashboard-size) from MB:22), 24px at <=767 (TE:175); weight 700; letter-spacing -0.03em; lh 1.3 (TE:14 overrides PC:220 1.25); colour #0F172A; margin 0.
   - Subtitle "Follow your care, review your sessions, and find your exercises.": 16px (TE:18 overrides PC:226 .93rem); weight 400; lh 1.5; colour #475569 (TE:17 var(--pt-text-secondary)); margin 0.35rem 0 0; max-width 70ch.
j) .pt-home-stats (RB:66): display grid; grid-template-columns repeat(3, minmax(0,1fr)) at ALL widths (TE:46-47 beats RC:17-21 1fr <=640 rule, which is dead); gap 0; border 1px solid #E2E8F0; radius 14px; bg #F8FAFC; padding 16px 0. TE:45-53.
k) .pt-home-stat cells (RB:67, 71, 75): padding 0 12px; no bg/border/radius/shadow (TE:54-60 overrides RC:23-29 card look); cell 2 and 3 border-left 1px solid #E2E8F0 (TE:61).
l) .pt-home-stat-value (RB:68,72,76): 24px (1.5rem); 700 (var --tl-type-stat-weight), tabular-nums; lh 1; letter-spacing -0.02em; colour #0F172A; margin 0. RC:31-38, TE:62-67, MB:157-160.
m) .pt-home-stat-label (RB:69,73,77): 12px (--tl-type-label-size, TE:69, MB:30); 500; lh 1.4; colour #475569 (TE:72); margin 0.35rem 0 0 (RC:41). RC:40-45, TE:68-73, MB:147.
n) section.pt-section.therapists-section (RB:82): flex col; gap 14px (0.875rem, PC:327); margin-top 0 (TE:28 beats RC:563 2rem).
o) p.pt-section-label "Your care team" (RB:83-88): display flex; align center; gap 8px (RC:569 beats PC:334); font 16px (1rem); weight 700 (TE:20-27 beats RC:571 600); text-transform none; letter-spacing normal; colour #0F172A (TE:21 var(--pt-text)); margin 0. Icon svg: attribute 14x14 but RC:577-581 forces 20x20; stroke 1.5; path = Heroicons v2 outline "user-group" (matched by path).
p) .pt-therapist-grid (RB:90): display grid; gap 12px (0.75rem, RC:330); grid-template-columns repeat(auto-fit, minmax(min(100%, 20rem), 1fr)) (TE:74). RC 1-col / 2-col @640 / 3-col @1024 are dead. Resulting columns (with 16px root, 12px gap): 1 col below ~652px container, 2 cols from ~652px, 3 cols from ~984px; max container 1200px so 3 cols max on desktop.
q) article.pt-therapist-card (RB:105-114): display flex col; padding 16px (TE:75 beats RC:351 12px); min-height 0 (TE:75); bg #FFFFFF; border 1px solid #E2E8F0; radius 12px; overflow hidden; no shadow at rest. Hover: shadow 0 4px 14px rgba(15,23,42,0.08), border #CBD5E1 (RC:357-360). transition 0.18s.
   Modifiers (@class, RB:106-112):
   * --approved (RC:362-369): border #E2E8F0 (no visible change).
   * --pending (RC:371-374): border #FCD34D; bg #FFFBEB.
   * --waiting = NotApplicable (RC:382-385): border #E2E8F0; bg #FAFAFA.
   * --declined (RC:376-380): bg #F8FAFC; opacity 0.96. UNREACHABLE.
r) .pt-therapist-card-panel (RB:115): flex col; flex 1; padding 0 (TE:76 beats RC:400 10px); bg transparent; border none; gap 0.
s) .pt-therapist-card-identity (RB:116): flex col (RC:414-417).
t) .pt-therapist-card-title-row (RB:117): flex; align center; wrap; gap 8px (RC:419-424).
u) h3.pt-therapist-card-name (RB:118): font 17px (1.0625rem, TE:77 beats RC:455 15px and MB:124 16px because TE loads later); weight 600 (MB:125 beats RC:456 700); lh 1.3 (TE:14); letter-spacing -0.02em (RC:459); colour #0F172A; margin 0; word-break break-word (RC:460) + overflow-wrap anywhere (TE:13).
v) span.badge-active (RB:120) "Active" / span.badge-inactive (RB:122) "Inactive": 12px (TE:85-86 beats RC:429 .7rem); weight 600 (TE:86 beats 431 500); padding 4px 10px (0.25rem 0.625rem, TE:86); lh 1.4 (RC:434/445); radius 999px; text-transform none. Active: bg #ECFDF5; colour #047857; border 1px solid #A7F3D0 (TE:85). Inactive: bg var(--pt-surface-subtle) #F1F5F9; colour var(--pt-text-secondary) #475569; border 1px solid var(--pt-border) #E2E8F0 (TE:89). RC:426-446 superseded.
w) p.pt-therapist-card-type (RB:125): 14px (TE:78 beats RC:465 12px); weight 400 (TE:78 beats RC:466 600); lh 1.4; colour #64748B (RC:467); margin 2px 0 0 (RC:464).
x) details.pt-contact-details (RB:127): margin-top 8px (TE:92, base .5rem); colour var(--pt-text-secondary) #475569; min-width 0. Summary (RB:128) "Contact therapist": min-height 44px; padding-block 0.65rem (10.4px); font 14px / 600; cursor pointer (TE:93-96). Native disclosure marker not removed (no rule in extract).
y) ul.pt-therapist-card-contact (RB:129-164): list-style none; margin 0 (RC:473 margin-top overridden to 0 by TE:81); padding 0; flex col; gap 0 (TE:81 beats RC:477 8px).
z) li (RB:130, 149): flex; align flex-start; gap 8px; 13px (0.8125rem); lh 1.45; colour #475569 (RC:480-487).
aa) a.contact-link (RB:132, 151): inline-flex; align center; gap 6px; colour inherit; no underline, underline on :hover/:focus (RC:583-594); min-height 48px (TE:33-36 beats PC:280-285 44px); li .contact-link word-break break-word (RC:489-492).
   Icons: phone svg 16x16 stroke-width 2 (RB:134-144) and mail svg 16x16 stroke-width 2 (RB:153-159). Shapes resemble Feather/Lucide phone and mail. Not heroicon names.
   Text: phone via @phoneDisplay() (not in extract); email raw.
bb) div.pt-therapist-card-tags (RB:167): flex wrap; gap 6px (RC:497); margin-top 8px (TE:79 beats RC:498 14px); padding-top 0 and border 0 (TE:79 beats RC:499-500).
cc) span.pt-therapist-tag (base): inline-flex; padding 5px 10px; radius 999px; 11px; weight 600; lh 1.2; bg #F1F5F9; colour #475569 (RC:503-513).
   * --sky, "Access approved" (RB:169): bg #F1F5F9; colour #475569; border 1px solid #E2E8F0 (RC:515-519).
   * --amber, "Pending approval" (RB:171) and "Waiting for therapist" (RB:179): bg #FFFBEB; colour #92400E; border 1px solid #FDE68A (RC:521-525).
   * --countdown (RB:173-176): bg #FFF7ED; colour #9A3412; border 1px solid #FED7AA (RC:533-537).
   * --expired (added when countdown is "Expired"): bg #FEF2F2; colour #B91C1C; border 1px solid #FECACA (RC:539-543; later in cascade than countdown).
   * --muted, "Access declined" (RB:181): bg #F1F5F9; colour #64748B; border 1px solid #E2E8F0 (RC:527-531). UNREACHABLE.
dd) div.mf-case-count (RB:191-200, APPROVED only): display flex; align center; gap 8px (RC:866); margin-top 12px (TE:83 beats RC:867 14px); padding-block 8px (TE:83, replaces RC:868 padding-top 12px); border 0 (TE:83); font 13px (RC:870) / 600 (RC:871); colour #475569 (RC:872). Icon svg 14x14 (RB:192), stroke 1.5, path = Heroicons v2 outline "folder" (matched by path); colour #64748B (RC:877). Sits in the panel, not inside the actions row.
ee) div.pt-therapist-card-actions (RB:202 approved; RB:228 other): flex wrap; gap 8px (RC:548); margin-top 12px (TE:80 beats RC:549 14px); padding 0; border 0 (TE:80 beats RC:550-551).
   Child .tm-btn: flex 1 (RC:555); justify-content center; text-decoration none; box-sizing border-box (RC:554-559). min-height 48px (TE:33-36); display inline-flex; min-height 44px base (PC:278-286). Primary: bg #0EA5E9; border #0EA5E9; hover bg/border #0284C7 (PC:289-299). Ghost and cancel: no CSS found in extract; base tm-btn font/padding/radius/weight not resolvable.
ff) x-ui.empty-state size compact inside actions row (RB:204-208; approved, 0 cases). Per ES:25-101 (assuming the component emits these classes): padding 1.5rem 1rem; text-align center; no icon (no icon prop); title 15px/600 margin-top 12px colour #111827; description 13px lh 1.45 colour #6B7280, max-width 22rem.
gg) Page empty state x-ui.empty-state default (RB:283-296). Per ES:25-101: padding 4rem 1.25rem; icon wrap padding 20px, radius 16px, bg #F3F4F6; icon 32x32 colour #9CA3AF (icon name 'document-text' passed as string at RB:287); title 16px/600 margin-top 16px colour #111827; description 14px lh 1.45 margin-top 4px colour #6B7280 max-width 22rem; actions margin-top 20px. Badge child: span.pt-badge.pt-badge--amber (RC:132-141: inline-flex; gap 6px; padding 4px 12px; radius 999px; 12px/600; border 1px solid #FDE68A; bg #FFFBEB; colour #92400E). Dot span.pt-badge-dot--amber: 6x6 round, bg #F59E0B (RC:155-166).

Grid breakpoints (cascade): RC 640px/1024px grid rules and RC 640px stats rule are dead; TE forces stats 3 cols and therapist grid auto-fit at all widths. Mobile <=767 affects only title size (24px) and page gap (16px) from TE.

DARK (html[data-theme='dark'] .fi-panel-patient, DO + PC tokens):
- Page/pt-page bg #0F172A (DO:2-12). Generic p, span, h1-h6, a, button, li, strong, label etc forced to #FFFFFF !important (DO:14-58), so card titles and body text are white.
- Cards, stat cells, actions row, care notice, guardian banner, fi-section etc: bg #111C34 !important; border-color rgba(255,255,255,0.28) !important; box-shadow none !important (DO:60-97). Hover bg #182744 (DO:99-107). Note this also forces .pt-home-stat cells to #111C34 and the stat divider to rgba(255,255,255,.28).
- .pt-home-stats container not in that list, so its bg = --pt-surface-muted #0B1326 (PC:63).
- Badges/tags/.admin-page-header__badge bg #1F3354 !important, border rgba(255,255,255,0.32) (DO:189-204); tag colours forced white.
- .tm-btn text #FFF !important; .tm-btn--primary bg #2563EB, border #60A5FA (DO:206-223).
- svg colour #FFF (DO:145-155).
- .pt-home-stat-value #FFF (DO:36); .pt-home-stat-label, .pt-therapist-card-type, .admin-page-header__subtitle, .pt-section-hint colour #A8B7CC (DO:272-273).
- .badge-active bg #12392F, colour #6EE7B7, border #28745E (DO:258-262); .badge-inactive bg #1F2937, colour #CBD5E1, border #475569 (DO:263-267).
- Tokens in dark: --pt-surface #0F172A, --pt-surface-muted #0B1326, --pt-surface-subtle #111C34, --pt-border rgba(148,163,184,.15), --pt-text #F8FAFC, --pt-text-secondary #CBD5E1 (PC:62-71), --pt-text-muted #A8B7CC (TE:5-7), --pt-primary #38BDF8.

TOKENS (light, resolved): --pt-primary #0EA5E9; --pt-primary-dark #0284C7; --pt-primary-soft #E0F2FE; --pt-primary-border #BAE6FD; --pt-surface #FFFFFF; --pt-surface-muted #F8FAFC; --pt-surface-subtle #F1F5F9; --pt-border #E2E8F0; --pt-border-strong #CBD5E1; --pt-text #0F172A; --pt-text-secondary #475569; --pt-text-muted #64748B (PC:24 #5B6472 overridden by TE:3 #64748b); radii sm 10px, md 14px, lg 18px (PC:30-32). Shadows xs 0 1px 2px rgba(15,23,42,.04) (PC:35).
Typography: Manrope via MB; .fi-panel-patient body 14px / 400 (MB:82-88).

4. INTERACTIONS (Livewire public methods, RP)
- approveAccess(int $patientId) (RP:232-245): findPatientWithUser -> authorize('updateReportsAccess') -> PatientPortalService::approveReportsAccess(patientId, auth id) -> clearRelationshipCaches() (RP:277-291) -> Filament toast success, title "Reports access approved", no body (RP:241-244). Toast fires UNCONDITIONALLY after the service call; no status check here. Service validity (no-op on NotApplicable/Approved, unchanged pending_since) is shown by T2:335-351, 353-369, 389-411; cross-guardian approve throws HttpException via service (T2:296-306). Audit action name for approve: NOT in extract. No redirect.
- declineAccess(int) (RP:247-261): same pattern; toast ->warning(), title "Reports access declined", body "Reports from this therapist will not appear in your portal." (RP:256-259). Audit name for decline NOT in extract. No redirect. Declined service no-op tested T2:371-387.
- dismissCareTeamNotice(int) (RP:263-275): early-return if not in visiblePatients (RP:265-267); findPatientWithUser; authorize('updateReportsAccess'); PatientPortalService::dismissCareTeamNotice(patientId, auth id) (writes care_team_notice_dismissed_at per T2:293); then unset(visiblePatients, pendingCareTeamNotices) only (RP:274). No toast. No clearRelationshipCaches. Cross-guardian test T2:285-294. Audit name NOT in extract.
- pendingCountdown(Patient) (RP:185-218): public; returns string|null; userOwnsPatient guard (RP:187).
- isRelationshipActive(Patient) (RP:106-109): public; membership test only.
- No wire:click calls to any other method. No redirects, no validation beyond int type-hint and policy/service.
- Only audit action name found in extract: 'patient.reports_access_auto_declined' written by the auto-decline job (T1:53-62). Notification copy found in extract for therapist_linked (not rendered by these methods): title "New therapist on your care team", message "Dr. {Name} has been added to your care team." (T1:202-204; created by PatientService, not in extract).
- Scheduling: AutoDeclineStalePendingReportsAccessJob every 30 minutes, withoutOverlapping (CS:134-137).

=====================================================================
PAGE B: THERAPIST DETAIL (/patient-dashboard/therapist/{encryptedPatientId})
=====================================================================
1. PAGE CLASS (TP)
- Class TherapistDetail extends Page, uses ConvertsFilamentBreadcrumbsToPageItems (TP:18-20).
- navigationIcon 'heroicon-o-document-text' (TP:22) - UNUSED because navigation is off.
- $slug 'therapist/{encryptedPatientId}' (TP:24). Route /patient-dashboard/therapist/{encryptedPatientId}.
- $shouldRegisterNavigation = false (TP:26). No nav label or sort set.
- View 'filament.patient.pages.therapist-detail' (TP:28). $title 'Therapist' (TP:30).
- #[Locked] public int $patientId (TP:32-33).
- mount(string $encryptedPatientId) (TP:35-55):
  * abort_unless(isPatient(), 403) (TP:37).
  * decode: EncryptedId::decode($encryptedPatientId) (TP:39; behaviour on bad input not in extract).
  * findPatientById(decoded) (TP:41); abort_unless instanceof Patient, 404 (TP:42). NOTE: this runs BEFORE the ownership check.
  * userOwnsPatient(auth id, decoded) else 403 (TP:44-47).
  * reports_access_status === Approved else 403 (TP:49-52).
  * $this->patientId = decoded (TP:54).
- getTitle() (TP:57-68): therapist first+last (trim, no Str::title) or 'Therapist' (TP:62, 67).
- getBreadcrumbs() (TP:73-79): [Reports::getUrl(panel:'patient') => 'Home', null => getTitle()].
- #[Computed] patient() (TP:81-86): PatientPortalService::findPatientForTherapistDetail(patientId). Repository version hydrates injuries with workout_sessions_count and workout_sessions_max_session_date but NOT workoutSessions (T3:124-130).
- No Livewire public actions. No wire:click in TB.
- Fields read: therapist User (first_name, last_name, phone, email); therapistProfile.type->value; injuries (id, title, status, injury_date, end_date, workout_sessions_count, workout_sessions_max_session_date); PhoneDisplayFormatter::format(phone) (TB:21-23).
- Shell header breadcrumbs come from getBreadcrumbs(): "Home" (link) then current name (SH:20-52, 130-146). Filament page header is hidden (TC:6-8).

2. STATES / EXACT TEXT (hard-coded)
- Back link "← Back to your treatment" (TB:29; U+2190 arrow). Mobile only.
- Breadcrumb "Home" > {name} (desktop, via getBreadcrumbs).
- Header title: Str::title(first last) or "Your therapist" (TB:16-17). Subtitle: type->value or "Therapist" (TB:18, 24).
- Badges: "Active" (success) or "Inactive" (muted) (TB:37-43); "Access approved" (muted, ALWAYS shown, TB:44).
- Contact summary "Contact therapist" (TB:49). Links: "Call {formatted phone}" (TB:52, href tel:raw), "Email {email}" (TB:55, href mailto:).
- Section label "Treatment cases" (TB:65).
- Group headings (TB:69-74): "Active treatment" then "Past treatment", each with count span. Groups with zero cases are hidden (TB:73). Active group first.
- Case title: title or "Untitled case" (TB:86).
- Status badge: "Active" if status==='active' else "Closed" (TB:92). Any non-'active' status is Closed.
- Meta line 1 (TB:96-107): active -> "Since {injury_date 'M d, Y'}" (fallback '—'); closed -> "Closed {end_date 'M d, Y'}" (fallback '—'); separator "·"; "No sessions" or "{n} session|sessions".
- Meta line 2 (TB:108-110): "Latest session: {date 'M j, Y'}" when workout_sessions_max_session_date present. NOTE format differs from line 1 ('M d, Y' vs 'M j, Y').
- Case button: "View sessions &amp; progress" (renders "View sessions & progress") (TB:116), class tm-btn tm-btn--ghost td-case-btn; href CaseDetail::getUrl(encryptedInjuryId).
- Empty cases (TB:122-127): x-ui.empty-state title "No cases yet", description "Cases opened by your therapist will appear here.", icon "folder" (default size).
- Loading: none. No wire actions.

3. ELEMENT TABLE, top to bottom (light; resolved)
a) .td-page (TB:27): flex col; gap 1.25rem (TE:8-11, TC:11-13 base); mobile gap 1rem (TE:176); padding-bottom 1rem, padding-top 0; width 100%; desktop >=768 max-width 1200px, margin auto (TE:165).
b) a.pt-back-link (TB:29): inline-flex; align center; min-height 44px; width fit-content; colour var(--pt-primary) #0EA5E9; no underline; 14px (0.875rem) / 600 (TE:147-150). Hidden at >=768 (TE:163). Dark: a forced #FFF !important (DO:32 via a in list).
c) x-ui.breadcrumb.pt-desktop-breadcrumb (TB:30): hidden <768, display block >=768 (TE:156, 164). Markup not in extract; shared breadcrumb.css defines .tl-breadcrumb* (BCSS:3-149) with no .fi-panel-patient rules.
d) x-ui.admin-page-header (TB:32-46): container as Page A item i (PC:170-189). Title = therapist name: 28px desktop / 24px mobile (TE:175), 700, lh 1.3, colour #0F172A, letter-spacing -0.03em. Subtitle 16px / 400 / lh 1.5 / #475569 / margin-top 0.35rem / max-width 70ch.
   Meta badges (container .admin-page-header__meta per component, unverified): each span.admin-page-header__badge: inline-flex; padding 4px 10px (TE:86); 12px (TE:86) / 600 (TE:86); letter-spacing 0.02em; lh 1.2; radius 999px; border 1px.
   * --success (Active): bg #ECFDF5; colour #047857; border 1px solid #A7F3D0 (TE:85).
   * --muted (Inactive and "Access approved"): bg #F1F5F9; colour #475569; border 1px solid #E2E8F0 (TE:89).
e) details.pt-contact-details.td-contact-details (TB:48): margin-top -12px (TC:? no: TE:99 -0.75rem beats TE:92 8px); colour #475569; min-width 0. Summary "Contact therapist" (TB:49): min-height 44px; padding-block 0.65rem; 14px/600 (TE:93-96).
   div.pt-contact-links (TB:50): flex col (TE:97). 
   a.contact-link (TB:52, 55): inline-flex, gap 6px, colour inherit, min-height 48px (TE:33-36), overflow-wrap anywhere (TE:98). No icons on this page.
f) section.td-cases-section (TB:60): margin-top 0 (TC:22-23).
g) p.td-section-label "Treatment cases" (TB:61-66): flex; align center; gap 6px (TC:26-28); margin 0 (TE:26 beats TC:29 0 0 10px); font 16px / 700 (TE:20-24 beats TC:30-32 11px/600); text-transform none (TE:24 beats TC:33 uppercase); letter-spacing normal; colour var(--pt-text) #0F172A (TE:21 beats TC:34). Icon svg 14x14 (TB:62), stroke 1.5, path = Heroicons v2 outline "folder" (matched by path), colour var(--pt-text-muted) #64748B (TC:37-39).
h) h2.pt-group-heading (TB:74): display flex; align center; gap 8px; margin 16px 0 12px (TE:100-103); colour var(--pt-text) #0F172A; 15px (0.9375rem) / 600; span count colour var(--pt-text-muted) #64748B, 14px (TE:104).
i) div.td-cases-list (TB:75): flex; wrap; gap 12px (TC:41-45).
j) article.td-case-card (TB:83): base TC:47-61 - flex, align center, justify space-between, gap 12px (TC:51; mobile 14px TC:138), flex 1 1 16rem (width basis; mobile 100%), min-width min(100%, 15rem), max-width 100%, bg #FFFFFF (var(--pt-surface)), border 1px solid #E2E8F0, radius 12px (0.75rem), shadow 0 1px 2px rgba(15,23,42,0.04). Hover border #CBD5E1 + shadow 0 4px 14px rgba(15,23,42,.08) (TC:63-66).
   TE:105-107 overrides: padding 16px (1rem); flex-direction column; align-items stretch.
   Mobile <=640 (TC:133-139): flex 1 1 100%; column; align stretch; gap 14px.
k) div.td-case-card-main (TB:84): flex 1; min-width 0; mobile width 100% (TC:68-71, 141-143).
l) div.td-case-title-row (TB:85): flex; align center; wrap; gap 6px 8px (TC:73-78).
m) h3.td-case-title (TB:86): 17px (1.0625rem, TE:106 beats TC:82 14px and MB:124 16px); weight 600 (TC:83, MB:125); lh 1.3 (TE:14, TC:85); colour var(--pt-text) #0F172A (TE:106); margin 0; overflow-wrap anywhere.
n) span.td-status-badge (TB:87-93): inline-flex; 12px (TE:86 beats TC:93 11px); weight 600; padding 4px 10px (TE:86 beats TC:91); letter-spacing 0.02em; lh 1.2; radius 999px.
   * --active: bg #ECFDF5; colour #047857; border 1px solid #A7F3D0 (TE:85 beats TC:102 #B8D4E8).
   * --closed: bg #F1F5F9; colour #475569 (var(--pt-text-secondary)); border 1px solid #E2E8F0 (TE:89 beats TC:108).
o) p.td-case-meta (TB:95-107): 14px (TE:107 beats TC:113 12px); colour var(--pt-text-secondary) #475569 (TE:107 beats TC:114 muted); lh 1.6 (TE:107 beats TC:115 1.35); margin 4px 0 0 (TC:112).
   span.td-case-meta-sep "·" (TB:101): margin 0 4px (TC:119); colour #CBD5E1 (TC:120); aria-hidden.
p) p.td-case-meta second line (TB:109): same styles.
q) a.tm-btn.tm-btn--ghost.td-case-btn (TB:112-117): width 100% (TE:108 and TC:150 mobile); font 15px (TE:108 beats TC:128 12px); weight from tm-btn base (not resolvable); min-height 48px (TE:33-36 beats TC:125 44px); height auto; padding 0 12px (TC:127); flex-shrink 0; justify-content center; text-decoration none; background var(--pt-primary-soft) #E0F2FE; colour var(--pt-primary) #0EA5E9; border-color var(--pt-primary-border) #BAE6FD (TE:108). No icon.
r) empty state (TB:123-127): x-ui.empty-state default, as Page A item gg. Icon 'folder'.

DARK (Page B deltas, DO): page bg #0F172A; td-case-card bg var(--pt-surface) #0F172A and border var(--pt-border) (DO:268-271) (differs from cards on Page A which are #111C34 !important); status active bg #12392F / colour #6EE7B7 / border #28745E (DO:258-262); status closed bg #1F2937 / colour #CBD5E1 / border #475569 (DO:263-267); meta and subtitle #A8B7CC (DO:272); h2/h3/p/span/a/button forced #FFF !important (DO:14-58); tm-btn text #FFF (DO:206-214).

4. INTERACTIONS (TherapistDetail)
- No Livewire actions. Only links: back link and breadcrumb to Reports URL (TB:29, TP:76); tel:/mailto: links (TB:52, 55); per-case link to CaseDetail::getUrl(['encryptedInjuryId' => EncryptedId::encode(injury id)]) (TB:113).
- Case list ordering: active group before closed (TB:69); within group relation order.

=====================================================================
SHARED CSS / CASCADE NOTES (important for implementers)
=====================================================================
- Load order: styles.blade.php (ST:2-17) loads patient-panel.css (ST:6), then treatment-experience.css (ST:14), then the per-page reports.css or therapist-detail.css and dark-overrides.css are pushed by the page blades (RB:2-11, TB:2-11). treatment-experience.css therefore wins over reports.css/therapist-detail.css at equal specificity, and most of its rules are .fi-panel-patient-prefixed (0,2,0) so they beat the page CSS regardless.
- Dead rules in reports.css: stats 1-col <=640 (RC:17-21), therapist grid 2-col @640 (RC:333-337) and 3-col @1024 (RC:339-343), card padding 12px, card-panel padding 10px, tags margin 14px, contact list gap 8px, pt-section-label 600 weight and 20px icon.
- Dead rules in therapist-detail.css: td-section-label 11px uppercase (TC:25-35), td-case-title 14px (TC:80-86), td-case-meta 12px (TC:111-116), td-case-btn 12px (TC:123-131), td-case-card padding 12px 14px (TC:55).
- .pt-section-label is also overridden in TE:20-27 for patient pages in general.
- tm-btn base not found in extract; only min-height, flex, primary colours are resolvable.

=====================================================================
FINDINGS / DISCREPANCIES (observed, not fixed)
=====================================================================
1. Stats vs cards mismatch: connectedTherapistCount (RP:74-78), totalFilesCount (RP:98-104) and activeRelationshipPatientIds (RP:86-90) all read visiblePatients, which INCLUDES Declined relationships; cards (RB:91) read displayablePatients which EXCLUDES Declined (RP:65-72). A declined therapist is counted in "Therapists" and in "Files" but has no card.
2. Declined branches are unreachable on Reports: tag "Access declined" (RB:180-181), button "Unavailable" (RB:266-273), --declined modifier (RB:110, RC:376-380).
3. Approve/decline toasts (RP:241-244, 256-260) fire unconditionally after the service call; T2:335-387 show the service no-ops on invalid transitions, so the UI may show "Reports access approved" without a state change. Inference from the service tests; the service itself is not in extract.
4. TherapistDetail existence oracle: findPatientById + 404 happens before the ownership 403 (TP:41-47). Any logged-in patient can distinguish existing from non-existing patient IDs via 404 vs 403.
5. Date format inconsistency on case cards: 'M d, Y' (TB:97, 99) vs 'M j, Y' (TB:109).
6. Name casing mismatch: getTitle() does not Str::title (TP:57-68) but the header and card do (TB:17). Breadcrumb and shell header (via getTitle) can differ in capitalisation from the page header.
7. Two sources for "active": Reports uses service activeRelationshipPatientIds (RP:86-90), TherapistDetail uses injuries->where('status','active') (TB:19). Same concept, different code paths.
8. Raw IDs in wire:click: approve/decline/dismiss pass raw Patient ids (RB:47, 234, 243) while the detail URL uses EncryptedId (RB:211, 219; TB:113). Server-side checks are the only protection (policy + service + visiblePatients guard for dismiss).
9. pendingCountdown() and isRelationshipActive() are public Livewire methods (RP:106, 185) and are callable via $wire. pendingCountdown has its own userOwnsPatient guard; isRelationshipActive has none (it only reads a computed list).
10. Hard-coded English everywhere (no __()): all strings listed above, including the countdown texts (RP:199-217), "Got it" and "Dismiss notice" (RB:50-52), and both empty-state descriptions. Pluralization is hand-coded (RB:69, 105, 198; TB:105; RP:206-217).
11. Care-team notice text (title and message) comes unescaped from DB but is rendered with {{ }} (escaped). Fine, but copy is not localized.
12. Reports empty state copy "Your therapist hasn't shared any reports..." (RB:286) also appears when the user has zero linked therapists.
13. TherapistDetail "Access approved" badge is always rendered and hard-coded (TB:44); the page is only reachable for Approved relationships (TP:49-52).
14. Summary element default disclosure marker is not hidden (no list-style rule for summary in TE or RC).

=====================================================================
UNRESOLVED / NEEDS SOURCE
=====================================================================
- Audit action names for approve, decline, dismiss: not in extract (only patient.reports_access_auto_declined, T1:59).
- Exact STALE_AFTER_DAYS value (T1 implies 7 days; constant not in extract).
- Service behavior and return types for approveReportsAccess, declineReportsAccess, dismissCareTeamNotice, pendingCareTeamNoticesForPatients, activeRelationshipPatientIds, injuryCountsByPatientId, totalFilesCountForPatients, findPatientForTherapistDetail (repository version partly covered by T3:124-130).
- Policy updateReportsAccess (not in extract).
- Component markup and styles for x-ui.admin-page-header, x-ui.empty-state (icon/size wiring), x-ui.breadcrumb, @phoneDisplay, PhoneDisplayFormatter.
- tm-btn base, tm-btn--ghost, tm-btn--cancel styles (not in extract).
- PatientReportsAccessStatus enum: backing values and whether other cases exist (the else branches assume only Approved, Pending, NotApplicable, Declined).
- Therapist profile type enum labels (type->value is printed raw).
- Filament core CSS for .fi-page padding and the page-level container.
```
