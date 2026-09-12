# TheraLink — Product Requirements Document

> **Version 1.1 · Phase 1: Physiotherapy Module · Updated Jul 29, 2026 · Confidential**
>
> Stack: Laravel 12 · PHP 8.2+ · PostgreSQL · Livewire 3 · Filament 4 · Tailwind CSS v4
>
> **Implementation reference:** `TheraLink-Project-Flows.md` (current-state flows) ·
> `TheraLink-DB-Reference.md` (schema)

---

## Table of Contents

1. [Executive Summary](#1-executive-summary)
2. [User Roles & Access Model](#2-user-roles--access-model)
3. [Admin Panel](#3-admin-panel)
4. [Therapist Panel — Physiotherapy](#4-therapist-panel--physiotherapy)
5. [Technical Architecture](#5-technical-architecture)
6. [Automation & Background Jobs](#6-automation--background-jobs)
7. [Development Phases & Roadmap](#7-development-phases--roadmap)
8. [UI / UX Design Standards](#8-ui--ux-design-standards)
9. [Known Database Notes](#9-known-database-notes)

---

## 1. Executive Summary

TheraLink is a web-based clinic management system designed specifically for Lebanese therapists who currently manage patient data, appointments, and clinical records on paper. The platform replaces manual, paper-based workflows with a structured digital system that improves efficiency, traceability, and patient care quality.

The system is built for a multi-therapist environment and supports multiple therapy disciplines. However, **Phase 1 focuses exclusively on physiotherapy**, with subsequent phases extending to nutrition, psychology, occupational therapy, and speech-language pathology.

> **Phase 1 deliverable:** A fully operational therapist management system for physiotherapy, plus a limited, read-only patient portal (WhatsApp activation, My Files drill-down, reports-access consent, on-demand case and session PDF reports, password change). Full patient-facing features — online booking, online payment, messaging, mobile app — remain Phase 2.

### 1.1 Problem Statement

Most Lebanese therapists still rely on physical paper cards to record patient data, clinical assessments, treatment sessions, prescriptions, and follow-up notes. This creates serious operational problems:

- Patient records are lost, damaged, or inaccessible when needed urgently.
- No structured way to track progress across sessions or cases.
- Appointment scheduling is manual, error-prone, and time-consuming.
- No analytics or reporting on clinic performance, income, or patient outcomes.
- Collaboration between therapist types is fragmented and undocumented.
- Therapists cannot remotely access their patient records.

### 1.2 Solution

TheraLink gives every therapist a private, structured digital workspace to manage the full lifecycle of their patients — from first contact and clinical assessment, through treatment sessions, to discharge and reporting.

A central Admin panel allows the clinic owner or system administrator to manage therapist accounts, subscriptions, storage limits, exercises, billing, and system-wide settings. **Therapists never register themselves — they must be onboarded by an admin after license verification.**

---

## 2. User Roles & Access Model

TheraLink operates on a three-tier role system. Each role has a distinct portal and a strictly scoped set of permissions.

| Role | Portal | Phase |
|---|---|---|
| **Admin** | System owner — manages all therapists and platform settings | Phase 1 |
| **Therapist** | Clinic practitioner — manages their own patients, sessions, and records | Phase 1 |
| **Patient** | End user — limited read-only account in Phase 1 (My Files, reports-access consent, on-demand PDF reports, password); booking, online payment, and messaging in Phase 2 | Phase 1 (limited) / Phase 2 (full) |

### 2.1 Admin

The Admin is the system operator — typically the clinic owner or a trusted administrator. The Admin:

- Creates and manages all therapist accounts after verifying professional licenses.
- Assigns subscription plans, disciplines, and storage quotas to each therapist.
- Manages the exercise library available to all physiotherapists.
- Monitors billing, system logs, and storage usage across all accounts.
- Controls global system settings, email notifications, and subscription pricing.
- Reviews public contact form submissions and browses the business audit trail (System Activity).
- Triggers therapist data exports and database backups when required for compliance or ops.

> **Therapists cannot self-register. All accounts are created exclusively by the Admin.**

### 2.2 Therapist

The Therapist is the primary user of the system. They operate within their own scoped workspace and cannot access another therapist's data.

**Phase 1 — supported discipline:**
- Physiotherapist (Physio)

**Phase 2+ — additional disciplines:**
- Nutritionist
- Psychologist
- Occupational Therapist
- Speech-Language Pathologist (SLP)

### 2.3 Patient

Patients are created by therapists as part of clinical record-keeping.

**Phase 1 — limited account (read-only).** A therapist can enable portal access for a patient (WhatsApp activation link). The patient logs in at `/patient-dashboard` and can:

- Browse **My Files** — therapist relationship cards with reports-access consent (approve / decline within 24 hours).
- Drill down **My Files → Therapist Detail → Case Detail** once access is approved for that therapist.
- **View and download PDF reports** rendered on demand (nothing stored in patient storage):
  - **Case report** — available after the therapist closes a case (first close sets `injuries.report_generated_at`; report hidden again if the case reopens).
  - **Session report** — one PDF per completed session row on Case Detail.
- Change their own password (Profile page).

Patient portal reports are **not** the same as therapist-uploaded documents in the Documents folder (`PatientDocument` on R2). Portal PDFs are generated at view/download time via DomPDF.

The patient cannot book, cancel, or pay for anything, and cannot edit any clinical or profile data. **Activation, consent state machine, drill-down UX, and PDF flows are specified in `TheraLink-Patient-Account-and-Portal-Architecture.md`** (Part II §19–§20) and `TheraLink-Project-Flows.md` §15.

**Phase 2 — full account.** Web and mobile accounts gain:
- Online appointment booking and cancellation.
- Secure online payment for sessions.
- Messaging with their therapist.

---

## 3. Admin Panel

The Admin panel is a dedicated management interface, separate from the therapist dashboard.

### 3.1 Therapist Management

Admins manage the full lifecycle of therapist accounts.

| Field | Description |
|---|---|
| Full Name | First, middle (optional), and last name |
| Email | Used for login and system notifications |
| Therapist Type | Physio / Nutrition / Psychology / OT / SLP |
| License Number | Verified before account creation |
| Subscription Plan | Basic or AI Plan |
| Subscription Duration | Date range with automatic expiry handling |
| Storage Quota | Max upload storage in MB (`max_storage` on profile; plan-derived or admin override) |
| Status | Active / Suspended / Expired |

Key capabilities:

- Create a new therapist account with full name, email, professional license number, and discipline type.
- **Optional password on create (Jun 25, 2026):** Admin may set an initial password instead of sending an activation link. When set, the therapist receives a **login-ready** WhatsApp (`/login` URL); when left blank, the default **token path** sends `/activate/{token}`. To change a password later, use optional **New password** fields in the **Edit therapist** modal on Therapist Details (no WhatsApp — share out of band).
- Choose the therapist's subscription plan and set the subscription start date and duration.
- Activate, suspend, or deactivate a therapist account at any time.
- View the therapist's patient list, session count, and storage usage.
- **Referral gift (Jul 2026):** On Therapist Details, admin can manually confirm a successful referral and **Send gift** — grants exactly **1 month (30 days)** via the same `add_validity_days` extension pipeline as manual days, tagged in notes as `Referral gift: …` for subscription history. Therapist receives an in-app notification immediately and a one-time celebratory popup on next login. No automated referral tracking — admin-confirmed only.
- **Therapist data export (Jul 2026):** **Export data** on Therapist Details queues a background ZIP (clinical PDFs, patient JSON, case PDFs, original documents, CSV summaries) to R2 with live progress on the page. Download via signed URL; 48-hour retention. Admin-only; no automated fee gate in Phase 1.

### 3.2 Patient Overview

The admin can see an aggregate, read-only view of all patients in the system for audit and compliance purposes:

- View all patients and which therapist each patient belongs to.
- Search patients by name or file number.
- See patient creation date and last session date.
- **Optional password on create (Jun 25, 2026):** Same dual-path onboarding as therapists — admin-set password → login-ready WhatsApp; blank password → activation token link. To change a password later, use optional **New password** fields in the **Edit** identity form on Patient Details. See `TheraLink-Patient-Account-and-Portal-Architecture.md` Part II §15.

> Admins do not edit patient clinical data. Patient record management is exclusively the therapist's responsibility.

### 3.3 Exercise Library

The admin maintains a shared exercise library available to all physiotherapy accounts. Each exercise contains:

- Exercise name and description.
- Target muscle group and difficulty level.
- Equipment required.
- Instructional notes.
- Optional demo **video URL** (external link).
- Up to **5 R2-backed attachments** per exercise (images, PDFs, documents) — stored in `exercise_documents`; legacy `exercises_image` migrated Jul 2026.

Therapists can use these library exercises when building session plans. They may also create their own private exercises with the same attachment support (see Section 4.3). Approved patient portal Case Detail shows exercise attachments when reports-access is granted.

### 3.4 Subscription Plans

| Plan | Description | Status |
|---|---|---|
| **Basic Plan** | Core therapist management features — patient records, sessions, cases, billing, analytics. | **Active** |
| **AI Plan** | All Basic features + AI-powered clinical assistance, automated report generation, intelligent session summaries. | Planned (Phase 3+) |

> Pricing will be determined after Phase 1 launch and user feedback. The AI Plan requires additional research into clinical AI capabilities and compliance requirements.

### 3.5 Billing & Payments

- View all subscription payments made by therapists.
- See payment history, amounts, dates, and plan type.
- Mark invoices as paid or unpaid.
- Generate billing reports by date range or therapist.

### 3.6 Storage Management

Each therapist account is assigned a storage quota. The admin can:

- View total storage used by each therapist (documents, images, PDFs).
- Adjust storage limits per therapist.
- Receive alerts when a therapist approaches their storage limit.

Storage limits prevent system abuse and ensure fair resource allocation across accounts.

### 3.7 System Logs & Activity

Two separate stores — do not conflate them:

- **Business audit trail (`audit_logs`):** append-only rows written by `AuditLogService` — login events, data changes, file events, subscription events, export/backup events. Immutable; no deletion by any user including admin. Browsed in-app via **System Activity** (`/admin-dashboard/system-activity`) — read-only filters, details modal, optional links to Patient/Therapist detail pages. Dashboard shows a recent-activity preview only.
- **Operational observability (LogBull):** uncaught exceptions (`exception.uncaught`), messaging/delivery failures, CSP violations, slow queries, and failed queue jobs — shipped via `Log::channel('logbull')` when `LOGBULL_PROJECT_ID` is set. Channel tap applies `LogBullRedactionProcessor` and level filtering (debug/warning/error only). Browsed in the LogBull UI (admin sidebar + dashboard quick link); not stored in the app database.

The legacy `system_errors` table and in-app Errors page were removed Jul 14, 2026.

### 3.8 Notifications

Shared in-app inbox at `/admin-dashboard/notifications`, `/physio-dashboard/notifications`, `/patient-dashboard/notifications` (`BaseNotificationsPage`).

- **Sidebar unread badge (Jul 2026):** live count on Notifications nav item (`NotificationBadge` Livewire, 15s poll); patient guardians see ward notifications in the same count.
- **Admin broadcast (Jul 2026):** Admin Notifications page — send custom title/body to All Users, All Therapists, All Patients, or specific user(s); preview count matches send path; audit `admin.broadcast_notification_sent`.
- **Welcome onboarding message** sent automatically via WhatsApp when a new therapist account is created:
  - **Token path** (password blank): `TherapistAccountCreated` → `SendTherapistActivationMessageListener` → Twilio activation template with `/activate/{token}` link.
  - **Admin-password path** (password set on create): `SendLoginReadyMessageAction` → Twilio login-ready template with `{APP_URL}/login` — no activation token.
- Subscription expiry **in-app** notifications (7-day, 1-day, past-due) — ✅ wired via `theralink:check-subscription-expiry` (daily 08:00); respects `AdminSetting.expiry_reminders`. Email/SMS not wired.
- Pre-expiry auto-grace **in-app** renewal notice — ✅ wired via `theralink:grant-subscription-expiry-grace` (daily 06:00); adds 3 days when expiry is today/tomorrow (extends `subscription_ends_at` before lockout — distinct from post-expiry grace popup).
- **Referral gift granted** — ✅ in-app to therapist when admin sends a referral gift from Therapist Details (`referral_gift_granted`); no admin copy.
- Storage threshold **in-app** alerts (80% / 95% / full) — ✅ wired on upload/reconcile via `StorageService::checkThresholds()` → `NotificationService`. Email not wired.
- **Database backup failed** — ✅ in-app to first admin when scheduled backup fails (`SystemNotificationType::BACKUP_FAILED`).
- Account suspension or reactivation **in-app** notifications — ✅ wired; email not wired.

### 3.9 Contact Submissions

Public marketing site contact form (`/contact`) persists every submission to `contact_submissions` and sends email to operators. Admin inbox at `/admin-dashboard/contact-submissions`:

- Search (name/email), enquiry-type filter, date presets + custom range (Apply/Clear).
- **View details** modal for full message, IP, user agent.
- Filtered CSV export (`SpreadsheetFormulaGuard` on user-controlled fields).

Enquiry types: request access, plans and pricing, account help, product question, privacy or security, feedback, other.

### 3.10 System Settings

Global configuration options available to the admin:

- System name, logo, and branding.
- Default storage quota for new therapist accounts.
- Email server configuration (SMTP settings).
- Timezone and regional date/time format.
- Maintenance mode toggle (makes the system read-only for therapists).
- Subscription expiry reminder toggle (`expiry_reminders`).
- **Data export card (Jul 2026):** manual **Download database backup** — GPG-encrypted pg_dump stream (same passphrase as scheduled backups); confirm modal before download.

---

## 4. Therapist Panel — Physiotherapy

The therapist panel is the core product. Every feature is scoped to the logged-in therapist — they see only their own patients, appointments, exercises, and analytics.

### 4.1 Dashboard

The dashboard is the therapist's home screen, providing an at-a-glance summary of today's clinic activity:

- Today's appointment count and upcoming appointments.
- Total active patients.
- Pending tasks or follow-ups.
- Quick-access buttons: New Patient, New Appointment.
- Recent activity feed (last created patients, recently opened cases).

**Implementation status (June 2026):** stat cards (today's count, remaining week, active patients)
and today's schedule preview (first 5 + "View all") are wired to real data with cached counts
(§2). Pending tasks/follow-ups are not yet implemented.

### 4.2 Appointments

A full calendar-based scheduling system with three views:

- **Monthly view** — overview of all appointments in the current month.
- **Weekly view** — detailed week grid showing time blocks.
- **Daily view** — hour-by-hour timeline for the current day.

#### 4.2.1 Appointment Fields

| Field | Description |
|---|---|
| Patient | Select from existing patients **or** enter a walk-in name (no profile required) |
| Case | Link to a specific active case (optional) |
| Date & Time | Date picker; time via hour, minute, and AM/PM |
| Duration | Session duration in minutes (1–480; default 45) |
| Type | Initial / Follow-up / Re-assessment / Discharge |
| Location | **Clinic** or **Private** (Jul 2026) — segmented toggle on booking modals; filterable on calendar |
| Status | Scheduled / Completed / Cancelled / Missed |
| Notes | Brief pre-session notes or reminders |

#### 4.2.2 Automation

- Automated WhatsApp reminder sent to patient (or guardian) 24 hours before appointment — ✅
  wired (Jul 2026): per-appointment delayed job, walk-ins excluded, mandatory, no therapist toggle.
  Email/SMS and in-app patient notification for reminders remain Phase 2.
- Appointment status automatically updates to **Completed** at end time via background job;
  **Missed** is set manually by the therapist.
- Cancelled appointment triggers notification log entry.

**Implementation status (Jul 29, 2026):** ✅ Complete at `/physio-dashboard/appointments`.
Domain: `App/Domains/Appointments/`. **FullCalendar** month/week/day views; drag-and-drop and
resize reschedule (scheduled rows only). Three booking entry points: calendar slide-over,
patient profile inline modal, calendar date click. **Guest / walk-in patients** — book by typed
name without a patient profile (`guest_patient_name`, nullable `patient_id`). Booking modal:
type-ahead patient search, hour/minute + **AM/PM** time, duration **1–480 minutes**,
**Clinic/Private** location toggle. Status management, detail modal with location badge,
Day/Week/Month PDF export, cached stat cards. **WhatsApp 24h reminder** for linked
patients/guardians. See `TheraLink-Project-Flows.md` §6.

### 4.3 Exercises

Physiotherapists use exercises as building blocks for patient session plans.

**Two sources:**
- **Admin Library** — exercises created by the admin, available to all physio accounts (read-only).
- **My Exercises** — exercises created privately by the therapist for their own use.

#### 4.3.1 Exercise Card Fields

| Field | Description |
|---|---|
| Exercise Name | Short descriptive name |
| Target Muscle | Primary muscle group targeted |
| Difficulty Level | Beginner / Intermediate / Advanced |
| Equipment Required | e.g. Resistance band, Foam roller, None |
| Description | Step-by-step instructions |
| Video URL | Optional external demo link |
| Attachments | Up to 5 files (image / PDF / document) stored on R2 |
| Notes | Therapist-specific notes or patient modifications |

**Implementation status (Jul 2026):** ✅ Admin library + therapist "My Exercises" with create/edit
modals supporting attachments and video URL; detail gallery pages; JSON library API for card
grids; patient portal reads signed attachment URLs on approved Case Detail. See
`TheraLink-Project-Flows.md` §7.

### 4.4 Templates (Clinical Forms)

Templates allow therapists to build custom clinical assessment forms — similar to Google Forms but embedded within the patient's record.

**Two types:**
- **Static Templates** — created by the admin, available to all therapists of a given discipline. Not editable by therapists.
- **Custom Templates** — created by the individual therapist for their own use.

#### 4.4.1 Supported Field Types

- Short text input
- Long text (textarea)
- Number input
- Date picker
- Dropdown (single select)
- Checkboxes (multi-select)
- Scale (e.g. 1–10 pain scale)
- Section heading / Divider

Completed form submissions are stored against the patient record, timestamped, and read-only after saving.

### 4.5 Patient Management

The Patient module is the most important module in the system. It replaces the physical patient card used in Lebanese clinics today.

#### 4.5.1 Patient Creation

A two-step process:

**Step 1 — Quick Add modal** (minimum required fields):
- First name, middle name (optional), last name
- Date of birth
- Gender
- Phone number

**Step 2 — Patient Profile page** — the therapist completes the full record after creation.

> Age is always calculated dynamically from the date of birth using Carbon. It is never stored as a static field.

#### 4.5.2 Patient Profile Sections

Each section is independently editable (Edit / Save / Cancel per section):

| Section | Fields |
|---|---|
| **Identity** | First / middle / last name, File No, Physio Code |
| **Personal Info** | DOB, gender, phone, email, nationality, address, profession, social status, education level, mother name, father name, number of children, first visit date |
| **Referral & Diagnosis** | Referred by (doctor), referral date, clinical diagnosis |
| **Medication / Antecedents** | CRUD table: medication name, dosage, frequency, start date, end date |
| **Clinical Note** | Free-text note field |
| **Patient Records** | 6 static folders (see below) |

#### 4.5.3 Patient Records — 6 Static Folders

Patient records are organized into 6 predefined folders. This structure is fixed — therapists cannot add or rename folders. This ensures data consistency, auditability, and structured reporting.

| Folder | Model | Description |
|---|---|---|
| **Cases** | `Injury` | Active and past injury/rehab episodes |
| **Medical History** | `MedicalHistory` | Chronic conditions, allergies, pre-existing illnesses |
| **Surgical History** | `SurgicalHistory` | Past surgeries with dates and outcomes |
| **Rehabilitation** | `PreviousRehabilitation` | Previous rehab programs or external treatment records |
| **Clinical Notes** | `Note` | Timestamped session notes and clinical remarks |
| **Documents** | `PatientDocument` | Uploaded PDFs, scans, referral letters, X-rays |

> **Why static folders?** Data must be structured and predictable for reporting, analytics, and compliance. Therapists should focus on patients, not building databases.

### 4.6 Cases Module

A "Case" represents a single injury or rehabilitation episode for a patient. The underlying model is `Injury` — but the UI always displays "Case" to avoid clinical jargon.

#### 4.6.1 Case Fields

| Field | Description |
|---|---|
| Title | Short description (e.g. "Left Knee Rehabilitation") |
| Body Area | Affected anatomical area |
| Severity | Mild / Moderate / Severe |
| Status | Active 🟢 / On Hold 🟡 / Closed ⚫ |
| Start Date | Date the case was opened |
| End Date | Date the case was closed (nullable) |
| Report Generated At | Set automatically on **first** close (`report_generated_at`); gates patient-portal case PDF availability |
| Diagnosis | Clinical diagnosis text |
| Cause | How the injury occurred |
| Notes | Case-level notes |

#### 4.6.2 Case Detail Page

Clicking "View Details" on a case opens a dedicated case detail page with a two-column layout:

- **Left column (60%):** Session table with New Session button, editable case info, uploaded documents.
- **Right column (40%):** Assessment panels — Physical Assessment, Lifestyle Assessment, Psychological Assessment.

New cases are opened via a **slide-over panel** from the right side of the screen.

### 4.7 Sessions

Sessions are individual treatment visits attached to a specific case.

| Field | Description |
|---|---|
| Session Date | Date of the session |
| Duration | Total session duration in minutes |
| Exercises Assigned | List of exercises with sets, reps, and duration |
| Session Notes | Therapist notes on patient response and progress |
| Pain Level (pre/post) | Patient-reported pain score before and after session |
| Status | Planned / Completed / Cancelled |
| Session payment | Optional income entry on **Log Session** (system category Session Fees) or **Add Payment** on session detail — links to Income Statement ledger |

**Implementation status (Jul 2026):** Session payment quick-entry wired on case Log Session flow
and session detail Add Payment modal; **Paid / Not paid yet** badge from linked transactions.
See `TheraLink-Project-Flows.md` §10.

### 4.8 Analytics

All analytics are scoped to the logged-in therapist's data only.

#### 4.8.1 Patient Analytics
- Total patients (all time) and new patients per month/week.
- Patient breakdown by gender, age group, and nationality.
- Active vs. discharged patients.
- Average number of sessions per patient.

#### 4.8.2 Session Analytics
- Total sessions completed (monthly, quarterly, yearly).
- Sessions by status: Completed vs. Cancelled vs. No-show.
- Cancellation rate and no-show rate trends.
- Busiest days and hours of the week.

#### 4.8.3 Case Analytics
- Open cases vs. closed cases.
- Average case duration (open to close).
- Most common body areas treated.
- Most common severity levels.

#### 4.8.4 Financial Analytics
- Total revenue for selected period.
- Revenue by month (bar chart).
- Average revenue per patient.
- Outstanding payments (if billing module is used).

**Implementation status (Jun 16, 2026):** 🔶 Mostly complete at `/physio-dashboard/analysis`.
Domain: `App/Domains/Analytics/`. Period filters (weekly/monthly/yearly/custom); stat cards;
session analytics (status breakdown, peak hours, busiest days); case analytics (opened/closed,
body areas, severity); **inactive-patients list** (open cases, 30+ days since last session) with
standalone Excel export; multi-sheet PDF + Excel export. Financial analytics (revenue charts)
not on this page — clinic ledger on Income Statement (§4.9). Demographic patient breakdown
(gender/age/nationality) not confirmed. See `TheraLink-Project-Flows.md` §9.

### 4.9 Income Statement

Track clinic financial performance over time:

- Income entries: session fees collected, categorized by type.
- Expense entries: clinic costs (rent, supplies, software).
- Net profit calculation for selected period.
- Printable income statement report.

**Implementation status (Jul 29, 2026):** ✅ Complete at `/physio-dashboard/income-statement`.
Domain: `App/Domains/Finance/`. Features: weekly/monthly/yearly/custom period filters; stat
cards (revenue, expenses, net profit, margin) with Redis cache (stat cards only, 60s TTL);
live charts (Revenue vs Expenses series + expense donut with top-4 + **Other** rollup) and PDF;
Quick Entry + transaction CRUD; **session payment quick-entry** from Log Session / session detail
(system **Session Fees** category, description-linked paid badge); **Manage Categories** modal
(rename/delete custom categories, system defaults read-only); inline new-category row under
Category field; period-scoped cursor-paginated table with mobile card layout; responsive CSS;
therapist currency + LBP rate on Settings. See `TheraLink-Project-Flows.md` §10.

### 4.10 Billing

Manage the therapist's own TheraLink subscription:

- View current plan (Basic / AI) and subscription status.
- View payment history and invoice dates.
- Download invoices as PDF.
- View next renewal date and renewal cost.

**Implementation status (Jul 2026):** ✅ Physio self-service at `/physio-dashboard/subscription`
(subscribe/cancel via demo gateway) and `/physio-dashboard/billing` (payment history).
Post-expiry: login redirect to subscription page; 3-day grace then hard lockout (Subscription +
Settings only). See `TheraLink-Project-Flows.md` §12 / §14.

### 4.11 Notifications

**Implementation status (Jul 2026):** ✅ In-app notification inbox at `/physio-dashboard/notifications`
(shared `BaseNotificationsPage` with Admin and Patient panels). **Sidebar unread badge** on all
panels (15s poll; guardian-aware on Patient). System alerts for storage thresholds, subscription
expiry, account status, and referral gift are delivered in-app — not email/SMS.

- New appointment booked or cancelled (Phase 2: by patient) — ⏳ not started.
- Appointment reminder (day before) — ✅ WhatsApp to patient/guardian (`SendAppointmentReminderJob`, §4.2);
  email/SMS/in-app patient reminder — ⏳ Phase 2.
- Subscription expiry warning (7 days and 1 day before) — ✅ in-app (`subscription_expiry_7d`, `subscription_expiry_1d`).
- **Post-expiry grace popup (Jul 2026):** after `subscription_ends_at` passes, therapist retains
  full panel access for **3 days** (`TherapistSubscriptionGuard::POST_EXPIRY_GRACE_DAYS`); one-time
  `PhysioExpiryNoticeModal` on login shows days remaining (defers behind referral gift popup if both
  pending). After grace ends, hard lockout — **Subscription + Settings + Logout** only.
- **AI add-on expiry popup (Jul 2026):** separate acknowledgement on `therapist_addons` when AI
  add-on period ends (can show in same modal as plan grace).
- **Referral gift popup** — ✅ one-time celebratory modal on first login after admin grant (`PhysioReferralGiftModal`; shown **before** any pending expiry-warning popup on the same login).
- **Referral gift inbox alert** — ✅ in-app when admin sends gift (`referral_gift_granted`).
- Storage limit warning (80% and 95% usage) — ✅ in-app (`storage_80`, `storage_95`, `storage_full`).
- Patient inactivity alert (no session in X days, configurable) — ⏳ not started.

### 4.12 Settings

**Implementation status (Jun 2026):** 🔶 Partial at `/physio-dashboard/settings` — Account + Finance prefs + storage widget wired; scheduling and notification preference toggles not built.

#### 4.12.1 Account Settings — ✅ implemented
- Update profile (first/middle/last name, email, phone, gender) via `UpdateAuthenticatedUserProfileAction`.
- Change password via `UpdateAuthenticatedUserPasswordAction` (rate-limited).
- Profile photo — ⏳ not implemented.
- Two-factor authentication toggle — ⏳ not implemented.

#### 4.12.2 Finance Preferences — ✅ implemented
- Display currency (`therapist_profiles.currency`) — saved on Settings.
- LBP exchange rate (`therapist_profiles.lbp_rate`, default 90,000) — used by Income Statement dual-currency display.

#### 4.12.3 Storage — ✅ implemented
- Storage usage widget with warning/full badges (shared with §3.6 / §8).

#### 4.12.4 Scheduling Preferences — ⏳ not started
- Default session duration, working hours/days, break blocks, buffer time.

#### 4.12.5 Notification Preferences — ⏳ not started
- Per-event email toggles, patient inactivity alert threshold.

### 4.13 Patient Portal *(Phase 1 — read-only)*

> **Implementation status (June 2026):** ✅ Implemented — panel at `/patient-dashboard`; case + session on-demand PDF reports (Jun 22). See `TheraLink-Patient-Account-and-Portal-Architecture.md` Part II §19–§20.

The patient panel is a separate Filament portal (`PatientPanelProvider`, primary `#0EA5E9`). Sidebar navigation: **My Files** (home) and **Profile**. Therapist Detail and Case Detail are drill-down pages (hidden from sidebar).

#### 4.13.1 My Files landing

Route: `/patient-dashboard` (`Reports.php`).

- Hero stats: connected therapists, active therapists (relationships with an open case), total uploaded documents (`patient_document` row count — not generated PDFs).
- **Your therapists** grid — one card per therapist–patient relationship (declined relationships hidden from the grid).
- Per-card actions depend on `reports_access_status`:
  - `pending` — Approve / Decline (24 h countdown; auto-decline via scheduled job).
  - `approved` — **View files and details** → Therapist Detail.
  - `not_applicable` — awaiting therapist / activation.
- Guardian banner when a guardian is viewing a ward's account.

#### 4.13.2 Drill-down pages

| Screen | Route | Purpose |
|---|---|---|
| Therapist Detail | `/patient-dashboard/therapist/{patientId}` | Case list for one approved relationship |
| Case Detail | `/patient-dashboard/case/{injuryId}` | Case summary, closed-case report banner, session history with report actions |
| Profile | `/patient-dashboard/profile` | Identity display + password change |

Requires `reports_access_status = approved` and ownership (`userOwnsPatient` — direct patient or guardian).

#### 4.13.3 On-demand PDF reports

Reports are rendered on demand with DomPDF — **nothing is written to R2 or disk**. Each view/download is audit-logged.

| Report | Availability gate | View (inline) | Download |
|---|---|---|---|
| **Case report** | Approved access + case `status = closed` + `hasReport()` | `GET /patient-dashboard/view/case/{injuryId}` | `CaseDetail::downloadCaseReport()` |
| **Session report** | Approved access + session belongs to mounted case | `GET /patient-dashboard/view/session/{sessionId}` | `CaseDetail::downloadSessionReport()` |

**Case report trigger:** when a therapist closes a case (`CloseCaseAction` or status dropdown), `InjuryRepository` sets `report_generated_at` on the **first** close only. Reopening hides the portal report until the case is closed again; the timestamp is not cleared.

**Activation messaging:** WhatsApp via Twilio (`WhatsAppChannel`). Two onboarding paths (Jun 25, 2026):

| Path | Trigger | Message |
|---|---|---|
| Token (default) | Password blank on create | Activation template — `/activate/{token}` as variable `1` |
| Admin-password | Password set on create | Login-ready template — `{APP_URL}/login` as variable `1` |

Token-path patient creation and manual resend call `SendPatientActivationAction` → `PatientPortalAccountCreated` → `SendActivationMessageListener` → `SendPatientActivationMessageAction` → `NotificationDispatcher::sendActivationMessage()`. Guardian phone fallback when patient has no phone. Rate limit: 1 send per activation target user per hour. **Resend UI appears only when an unconsumed activation token exists** — admin-password users never see resend controls.

**First login:** `account_claimed_at` is stamped for all roles on first successful login. **`User::canRequestPasswordReset()`** gates forgot-password: therapists require `account_claimed_at`; patients also pass with a consumed activation token. **`is_temporary_password` column removed** (Jun 25) — see Architecture doc Part II §15.

**Password recovery (Jul 1):** `/forgot-password` → OTP (WhatsApp or email) → `/verify-reset-otp` → `/reset-password/{token}`. Rate limits at each stage (OTP send 3/hour, OTP verify 5 attempts, submit 5/15min per email+IP). Responses are enumeration-safe for unknown/unactivated accounts; successful reset revokes all other sessions via `RevokeUserSessionsAction`. See Architecture doc Part II §15 / Part III §25.

**Bot protection (Jul 11):** Cloudflare Turnstile on `POST /login`, `POST /forgot-password`, and `POST /activate/{token}`. Verification runs before credential checks (login) or recovery/activation logic; failed checks use generic copy with no account hints. Config: `TURNSTILE_SITE_KEY` / `TURNSTILE_SECRET_KEY`.

**Render actions:** `RenderPatientCaseReportAction`, `RenderPatientSessionReportAction` → Blade views under `resources/views/exports/patient-*-report.blade.php`.

**Inline view authorization:** `PatientReportViewService` (registered GET routes in `PatientPanelProvider::authenticatedRoutes()`).

---

## 5. Technical Architecture

### 5.1 Technology Stack

| Layer | Technology |
|---|---|
| Backend Framework | Laravel 12 (PHP 8.2+) |
| Frontend / UI | Livewire 3 + Filament 4 + Tailwind CSS v4 |
| Database | PostgreSQL 16 |
| Build Tooling | Vite |
| Object Storage | Cloudflare R2 (S3-compatible; per-therapist quota via `max_storage`) |
| Cache / Queue / Sessions | Redis (`predis`) |
| Observability | LogBull (`logbull/logbull`, port 4005, `mem_limit: 1g`) — optional; ships uncaught exceptions, operational failures, slow queries, and failed jobs when `LOGBULL_PROJECT_ID` set. Channel tap (`TapLogBullChannel`) applies `LogBullRedactionProcessor` and level filter (debug/warning/error). Business audit trail stays in `audit_logs` only; browsed via Admin System Activity page. **Self-contained embedded stack** (not app Postgres/Redis): PostgreSQL 17 on internal port 5437 (`./logbull-data`), Valkey 8, OpenSearch (256 MiB heap) |
| Backups | Scheduled GPG-encrypted pg_dump → R2 (`theralink:backup-database` daily 01:00); manual download from Admin Settings. Requires `BACKUP_ENCRYPTION_PASSPHRASE`. |
| Scheduling | Laravel Task Scheduler (cron-based automations) |
| Email | Laravel Mail via SMTP (most flows use in-app notifications in Phase 1) |
| Authentication | Laravel Fortify + session-based auth |
| Bot protection | Cloudflare Turnstile on public auth forms (login, forgot-password, activate) |
| Messaging | Twilio WhatsApp Content Templates (activation + login-ready onboarding) |

### 5.2 Domain Architecture

The codebase follows a Domain-Driven Design (DDD) structure organized under `App/Domains/`. Each domain has its own Actions, DTOs, Interfaces, Models, Repositories, and Services.

```
Actions → Services → Repositories → Models / DTOs
```

| Layer | Responsibility |
|---|---|
| **Actions** | Handle HTTP/Livewire input — no business logic |
| **Services** | All business logic — calls Repositories via Interface |
| **Repositories** | Database queries only — no business logic |
| **DTOs** | Typed data transfer objects between layers |
| **Interfaces** | `IService` and `IRepository` contracts for every domain |

### 5.3 Folder Structure (Example — Patients Domain)

```
App/Domains/Patients/
├── Actions/
│   ├── CreatePatientAction.php
│   ├── UpdatePatientProfileDetailsAction.php
│   ├── CreateMedicationAction.php
│   ├── UpdateMedicationAction.php
│   └── DeleteMedicationAction.php
├── DTO/
│   ├── CreatePatientData.php
│   ├── UpdatePatientProfileDetailsData.php
│   ├── CreateMedicationData.php
│   └── UpdateMedicationData.php
├── Interface/
│   ├── Repositories/IPatientRepository.php
│   ├── Repositories/IMedicationRepository.php
│   ├── Services/IPatientService.php
│   └── Services/IMedicationService.php
├── Models/
│   └── Patient.php
├── Repositories/
│   ├── PatientRepository.php
│   └── MedicationRepository.php
└── Services/
    ├── PatientService.php
    └── MedicationService.php
```

**Active domains in Phase 1:** Patients, Injuries (Cases), Users, Medications, Exercises, Appointments, Finance, PatientPortal, Notifications, Contact, Backups, Exports, System_Loggings.

### 5.4 Service Provider Bindings

```php
// PatientServiceProvider
$this->app->bind(IPatientRepository::class, PatientRepository::class);
$this->app->bind(IPatientService::class, PatientService::class);
$this->app->bind(IMedicationRepository::class, MedicationRepository::class);
$this->app->bind(IMedicationService::class, MedicationService::class);

// InjuryServiceProvider
$this->app->bind(IInjuryRepository::class, InjuryRepository::class);
$this->app->bind(IInjuryService::class, InjuryService::class);
```

### 5.5 Key Database Rules

- **Age** is never stored — always calculated from `date_of_birth` using `Carbon`.
- **All dates** displayed as `Mon DD, YYYY` format (e.g. `Jan 12, 2026`) — never raw `Y-m-d`.
- **Multi-step DB operations** (e.g. patient creation) are wrapped in `DB::transaction` for atomicity.
  - Patient creation = 3 steps: insert `users` → insert `patients` → insert `patient_therapist_visits`. If any step fails, all are rolled back.
- **Therapist scoping** enforced via `patient_therapist_visits` pivot on all queries.
- **Null values** display as `—` with gray text (`#9CA3AF`) throughout the UI.

### 5.6 Security Model

- Therapist accounts are created exclusively by admins — no public registration.
- Failed login attempts are tracked; accounts lock automatically after repeated failures.
- Public auth forms (`/login`, `/forgot-password`, `/activate/{token}`) require Cloudflare Turnstile verification before credentials or recovery logic runs. Turnstile failures do not increment login lockout counters.
- Each therapist can only access their own patients and data (strict scoping at query level).
- All file uploads are validated for type and size before storage.
- `audit_logs` (business audit trail) are append-only — no deletion by any user. Operational errors are observed in LogBull (redacted at channel level), not in the app database.
- Post-expiry subscription: 3-day grace window with full panel access, then hard lockout to Subscription + Settings only (`TherapistSubscriptionGuard`).

---

## 6. Automation & Background Jobs

TheraLink uses Laravel's built-in task scheduler and queue system to run background automations without manual intervention.

### 6.1 Activation & login-ready messaging (WhatsApp via Twilio)

All portal and therapist onboarding messages use a single channel abstraction with **two WhatsApp Content Templates**:

| Template | Config key | Variable `1` | Used when |
|---|---|---|---|
| Activation | `twilio.whatsapp_activation_template` | Plain activation token | Token-path create + resend |
| Login-ready | `twilio.whatsapp_login_ready_template` | `{APP_URL}/login` | Admin-password create |

| Layer | Class | Role |
|---|---|---|
| Channel interface | `IMessageChannel` | Contract for outbound messages |
| Live channel | `WhatsAppChannel` | Twilio WhatsApp API — `contentSid` + `contentVariables` |
| Login-ready send | `SendLoginReadyMessageAction` | Admin-password path — no token, no activation event |
| Patient dispatch | `NotificationDispatcher::sendActivationMessage()` | Resolves phone (patient → guardian fallback), sends activation template |
| Patient action | `SendPatientActivationMessageAction` | Thin wrapper called by `SendActivationMessageListener` |
| Patient orchestrator | `SendPatientActivationAction` | Validates phone, rate limit, dispatches `PatientPortalAccountCreated` |
| Patient listener | `SendActivationMessageListener` | Issues token URL, sends WhatsApp, audit `patient.portal_activation_sent` |
| Therapist listener | `SendTherapistActivationMessageListener` (`ShouldQueue`) | Token path only — issues token URL, sends WhatsApp, audit `therapist.activation_message_sent` |

Config: `config/services.php` → `twilio.whatsapp_from`, `twilio.whatsapp_activation_template`, `twilio.whatsapp_login_ready_template`.

Token flow: hashed in `account_activation_tokens`, plain token only in WhatsApp template variable and `/activate/{token}` URL (48 h expiry). Admin-password path creates **no token row**. `account_claimed_at` stamped on first login (all roles). See Architecture doc for `User::canRequestPasswordReset()` and resend UI rules.

| Automation | Trigger | Action |
|---|---|---|
| Appointment Reminder | 24 hours before appointment | ✅ WhatsApp to patient/guardian (Jul 2026); email/SMS/in-app — Phase 2 |
| No-show Detection | N/A by design | Manual only; `CloseAppointmentAtEndTimeJob` sets `Completed` at end time |
| Subscription Expiry Warning | 7 days, 1 day, and past-due | ✅ In-app notifications to therapist + admin (`theralink:check-subscription-expiry`, daily 08:00) |
| Pre-expiry auto-grace | Expiry today or tomorrow | ✅ Adds 3 days to `subscription_ends_at` + in-app notice (`theralink:grant-subscription-expiry-grace`, daily 06:00) |
| Post-expiry grace popup | First login after expiry (within 3 days) | ✅ `PhysioExpiryNoticeModal` — countdown; defers behind referral gift popup |
| Subscription expiry WhatsApp | After end timestamp has passed | ✅ Hourly command; past-tense expired Content template (`{{1}}` therapist name); gated by plan `hasAutomation` feature |
| Referral gift | Admin confirms referral on Therapist Details | ✅ +30 days via `add_validity_days`, in-app `referral_gift_granted`, one-time celebratory login popup (manual — no automated referral tracking) |
| Storage Alert | Usage crosses 80%, 95%, or 100% | ✅ In-app notifications on upload/reconcile (`StorageService::checkThresholds()`) |
| Database backup | Daily 01:00 | ✅ GPG-encrypted dump → R2 `backup/scheduled/`; failure → admin in-app alert + audit |
| Therapist data export cleanup | Daily 04:00 | ✅ Expires Ready exports past 48h; deletes R2 object |
| Stuck export reconcile | Every 15 min | ✅ Recovers stuck `Generating` export rows |
| Admin broadcast | Admin sends from Notifications page | ✅ `BroadcastNotificationsJob`; audit before dispatch |
| Patient Inactivity Alert | Configurable threshold (e.g. 30 days no session) | ⏳ Not wired |
| Session Report Generation | End of week (configurable) | ⏳ Not wired *(distinct from patient portal on-demand PDFs)* |
| Reports-access auto-decline | Every 30 min | ✅ `AutoDeclineStalePendingReportsAccessJob` |
| Activation link resend | Manual only (create or therapist/admin resend); 1/hour per target patient; 48h TTL | ✅ `SendPatientActivationAction` — no scheduled resend |
| Storage reconcile | Daily 02:00 | ✅ `theralink:reconcile-storage` |
| Livewire temp cleanup | Daily 03:00 | ✅ Deletes `livewire-tmp` files older than 24 h |

---

## 7. Development Phases & Roadmap

### Phase 1 — Therapist Management System *(Largely complete — Jul 2026)*

- Admin panel: therapist management, exercises, billing, logs, settings, system activity, contact submissions, backups, data export.
- Therapist panel: patients, cases, sessions, medications, appointments (FullCalendar, Clinic/Private), session payments.
- Physiotherapy discipline only.
- Public marketing site with contact form persistence.
- Limited, read-only patient portal: WhatsApp activation, My Files drill-down, reports-access consent, on-demand case and session PDF reports, password change, exercise attachments on Case Detail. (**Implemented** Jun 19–22, 2026; WhatsApp channel wired Jun 23 — see `TheraLink-Patient-Account-and-Portal-Architecture.md` Part II §15 / §20, `TheraLink-Project-Flows.md` §15.)

### Phase 2 — Patient Accounts (Web + Mobile) *(Planned)*

- Patient mobile app (iOS + Android).
- Online appointment booking, cancellation, and payment integration for session fees.
- Additional appointment reminder channels (email/SMS/in-app) beyond the Phase 1 WhatsApp job.
- Secure patient–therapist messaging.
- Guardian/child accounts, account recovery tiers, full data-isolation model (see `TheraLink-Patient-Account-and-Portal-Architecture.md` Part I).

> Note: a limited, read-only patient web portal (My Files, on-demand PDF reports, password change) moved to Phase 1 — see §2.3, §4.13, and §1.

### Phase 3 — Multi-Discipline & AI Plan *(Future)*

- Extend platform to nutrition, psychology, occupational therapy, SLP.
- AI Plan: automated session summaries, clinical insights, treatment suggestions.
- Cross-discipline patient referral system.
- AI-powered analytics and outcome prediction.

### Current Task Status

> Doc baseline (Jul 29, 2026): see `TheraLink-Project-Flows.md` Appendix B for full test history.
> Prior full-suite: **2185 passed, 27 failed (pre-existing), 3 skipped** (Jul 22, 2026).

| Task | Description | Status |
|---|---|---|
| Patient management (profile, medications, dedup) | Core record-keeping | ✅ Done |
| Cases & sessions | Case detail, sessions, assessments, exports | ✅ Done |
| Appointments | FullCalendar, guest booking, Clinic/Private location, WhatsApp reminder | ✅ Done |
| Analytics + Income Statement | Period filters, exports, session payment quick-entry | ✅ Done |
| Storage & documents | R2 uploads, quota enforcement, admin overview | ✅ Done |
| Exercise attachments | R2 documents + video URL, portal read on Case Detail | ✅ Done (Jul 2026) |
| Patient portal (Phase 1) | My Files, consent, on-demand PDFs, activation | ✅ Done |
| In-app notifications | Shared inbox + system alerts + sidebar badge | ✅ Done |
| Admin broadcast notifications | Custom message to role-based audiences | ✅ Done (Jul 2026) |
| System Activity | Read-only audit log browser | ✅ Done (Jul 2026) |
| Contact submissions | Public form persistence + admin inbox/export | ✅ Done (Jul 2026) |
| Database backup | Scheduled R2 + manual Settings download | ✅ Done (Jul 2026) |
| Therapist data export | Queued ZIP, live progress, signed download | ✅ Done (Jul 2026) |
| LogBull channel redaction | Tap + processor on logbull channel | ✅ Done (Jul 2026) |
| Admin subscription plans | Plan CRUD, billing-period flags, discounts | ✅ Done |
| Referral gift (admin manual) | 1-month grant, in-app alert, celebratory login popup | ✅ Done (Jul 2026) |
| Post-expiry grace + lockout | 3-day grace popup, then Subscription+Settings only | ✅ Done (Jul 2026) |
| Therapist quota limits | `quota_limits` table + admin UI on Therapist Details | ✅ Done |
| Therapist Billing page (own subscription) | `/physio-dashboard/subscription` + billing history | ✅ Done |
| Admin Billing page | `/admin-dashboard/billing` stats + payments table | ✅ Done |
| Template Forms (custom clinical forms) | Patient-scoped field builder live; global nav dummy | 🔶 Partial |
| Scheduling preferences (Settings §4.12.4) | Working hours, default duration | ⏳ Not started |
| Patient inactivity alerts | Configurable email/notification | ⏳ Not started |
| Therapist export fee bands | Patient-count-based service fee | ⏳ Not in code |
| Post-cancellation export grace window | 3-day gate after therapist cancels | ⏳ Not in code |

---

## 8. UI / UX Design Standards

All portals follow a consistent design language for a calm, professional clinical environment. Each panel uses its own primary brand color; semantic colors (success, danger, muted) are shared where noted.

### 8.1 Color System

TheraLink uses **panel-specific primary colors** so Admin, Physio, and Patient portals are visually distinct while sharing the same layout patterns.

#### Panel primaries (Filament)

Configured via `->colors([...])` in each panel provider:

| Portal | Role | Primary | Success | Source |
|---|---|---|---|---|
| **Admin** | System owner | `#3E6AB3` | `#4CAF93` | `app/Providers/Filament/AdminPanelProvider.php` |
| **Physio** | Therapist workspace | `#207FBF` | `#4CAF93` | `app/Providers/Filament/PhysioPanelProvider.php` |
| **Patient** | Patient portal | `#0EA5E9` | — | `app/Providers/Filament/PatientPanelProvider.php` |

#### Shared semantic colors

| Role | Hex | Usage |
|---|---|---|
| Success | `#4CAF93` | Filament success state (Admin & Physio); login accents |
| Danger | `#DC2626` | Destructive actions, validation errors |
| Muted text | `#6B7280` | Secondary labels, helper copy |
| Null / placeholder | `#9CA3AF` | Empty table cells (`—`) |

#### Patient portal tokens

Defined in `public/css/filament/Patient/patient-panel.css`:

| Token | Hex | Role |
|---|---|---|
| `--pt-primary` | `#0EA5E9` | Primary actions, links, hero gradients |
| `--pt-primary-dark` | `#0284C7` | Hover states, gradient mid-tone |
| `--pt-primary-deeper` | `#0369A1` | Gradient end, pressed states |
| `--pt-primary-soft` | `#F0F9FF` | Tinted backgrounds |
| `--pt-primary-border` | `#BAE6FD` | Primary-tinted borders |
| `--pt-success` | `#10B981` | Success badges and status |
| `--pt-text` | `#0F172A` | Primary body text |
| `--pt-text-secondary` | `#475569` | Secondary body text |
| `--pt-text-muted` | `#94A3B8` | Captions, labels |
| `--pt-surface` | `#FFFFFF` | Card / panel background |
| `--pt-border` | `#E2E8F0` | Default borders |

#### Admin custom pages

Defined in `public/css/filament/Admin/Pages/admin-dashboard.css`:

| Token | Hex |
|---|---|
| `--admin-dash-primary` | `#3E6AB3` |
| `--admin-dash-primary-soft` | `#EAF0F8` |
| `--admin-dash-muted` | `#6B7280` |
| `--admin-dash-border` | `#E5E7EB` |

#### Login & shared entry

Defined in `public/css/login.css`. Public auth blades (`login`, `forgot-password`, `activate`) embed Cloudflare Turnstile via `<x-turnstile-scripts />` and `<x-turnstile-widget />` (`config('services.turnstile.site_key')`).

| Role | Hex |
|---|---|
| Primary | `#207FBF` |
| Secondary / accent | `#4CAF93` |
| Page background | `#EBF5EE` |
| Card surface | `#FFFFFF` |
| Text dark | `#1F2A37` |
| Text secondary | `#6B7280` |
| Input border | `#D1D5DB` |

#### Layout surfaces (all panels)

| Role | Hex |
|---|---|
| Card background | `#FFFFFF` |
| Card border | `#E5E7EB` |
| Card radius | `12px` (`0.75rem` / `--pt-radius-md`) |

### 8.2 UI Rules

| Rule | Standard |
|---|---|
| Date Format | Always `Mon DD, YYYY` (e.g. `Jan 12, 2026`) — never raw `YYYY-MM-DD` |
| Age Display | Calculated from DOB via Carbon. Show `—` if age is 0 or negative |
| Gender Display | Full word: `Male` / `Female` — never `M` / `F` badge |
| Null Values | Display `—` in gray (`#9CA3AF`) |
| Card Style | `background: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px;` |
| Success Toast | Green, auto-dismiss after 3 seconds |
| Edit Pattern | Each section has its own Edit / Save / Cancel — no full-page edit forms |
| Slide-over Panels | New Case and other creation actions open a right slide-over panel |
| Avatar Style | Circular, initials-based, 36×36px, `bg-blue-100 text-blue-600` |
| Empty State | Centered icon + "No patients yet." + subtext. No blank tables. |
| Table Headers | Uppercase, `text-xs`, `font-semibold`, `text-gray-400` |
| Row Hover | `hover:bg-gray-50`. `divide-y divide-gray-100` between rows |
| Cases in UI | Always labelled "Case" — never "Injury" |

---

## 9. Known Database Notes

> ⚠️ The following column name typos exist in the current database schema. They **must not** be corrected via migration to avoid breaking existing queries. They are documented here for developer awareness.

| Table | Column (as-is) | Intended Meaning |
|---|---|---|
| `patients` | `reffered_by` | `referred_by` (double f) |
| `medication_history` | `medicationm_name` | `medication_name` (double m) |
| `session_exercise` | `eequipment` | `equipment` (double e) |
| `exercise` | `target_munscle` | `target_muscle` |
| `exercise` | `difficulety_klevel` | `difficulty_level` |
| `medical_history` | `alchohol_use` | `alcohol_use` — **dropped** (`2026_06_02_000003`) |

---

*© 2025–2026 TheraLink. All rights reserved. Confidential.*
