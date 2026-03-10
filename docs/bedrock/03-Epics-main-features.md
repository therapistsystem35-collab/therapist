## Therapist SaaS Platform – Epics & Main Features

This document summarizes the main functional epics of the Therapist SaaS platform. It is intentionally high‑level and focuses on **what** the system must do, not implementation details.

---

### Epic 1 — Authentication & Identity Management

**Purpose:** Secure access to the platform and enforce strict role-based permissions.

**Core Capabilities:**
- User registration (admin-created accounts)
- Secure login / logout
- Password management
- Role assignment
- Session security
- Multi-language authentication UI

**Roles:**
- Admin
- Doctor

**Key Rules:**
- Only admins create users
- Role-based permissions enforced everywhere
- Authentication events logged

---

### Epic 2 — User & Role Management (RBAC)

**Purpose:** Define who can do what in the system.

**Core Capabilities:**
- Role definitions
- Permission enforcement
- Role assignment
- Access boundaries

**Initial Roles:**
- Admin
- Doctor

**Security Requirements:**
- Strict authorization
- No unauthorized data access
- Role-based UI restrictions

---

### Epic 3 — Patient Management

**Purpose:** Provide structured patient profiles that replace paper records.

**Core Capabilities:**
- Create patient
- Edit patient
- Archive patient
- Patient search
- Patient overview dashboard

**Patient Profile – Recommended Sections:**
- **Basic Information:** Full name, gender, DOB, phone, email, address, emergency contact
- **Medical Context:** Primary condition, injury type, diagnosis, referral doctor, medical history, allergies
- **Clinical Information:** Pain level, mobility limitations, treatment goals, risk flags
- **Administrative:** Registration date, assigned doctor

---

### Epic 4 — Patient Medical Records

**Purpose:** Store structured clinical data for each patient.

**Core Capabilities:**
- Health assessment forms
- Clinical notes
- Progress tracking
- Medical observations

**Types of Notes:**
- Free-text notes
- Structured forms
- Session observations
- Progress notes

---

### Epic 5 — Session Management

**Purpose:** Track each treatment interaction with a patient.

**Core Capabilities:**
- Create session
- View session history
- Session notes
- Exercises performed
- Session attachments

**Session Data:**
- Session date
- Therapist notes
- Pain level
- Exercises performed
- Session documents
- Progress evaluation

---

### Epic 6 — Exercise Management

**Purpose:** Allow therapists to manage exercises used during treatment.

**Core Capabilities:**
- Create exercises
- Edit exercises
- Categorize exercises
- Attach exercises to sessions
- Search exercises

**Exercise Data:**
- Name
- Description
- Instructions
- Target body area
- Difficulty level
- Media (image / video, optional)

---

### Epic 7 — Exercise Templates

**Purpose:** Allow therapists to reuse treatment structures.

**Core Capabilities:**
- Create treatment templates
- Add exercises to templates
- Apply template to session
- Manage template library

---

### Epic 8 — Document Management

**Purpose:** Provide secure storage for all patient-related files.

**Supported Files:**
- PDFs
- Images
- Medical reports
- Prescriptions

**Core Capabilities:**
- Upload document
- Categorize document
- Attach to patient
- Attach to session
- Document versioning
- Replace documents
- Delete documents
- Download documents

**Category Examples:**
- X-Ray
- MRI
- Prescription
- Referral
- Medical report

**Storage:**
- S3 (cloud object storage)

---

### Epic 9 — Appointment & Calendar Management

**Purpose:** Allow therapists to manage their schedule.

**Core Capabilities:**
- Calendar view
- Create appointment
- Update appointment
- Cancel appointment
- Link appointment to patient
- Appointment reminders

**Calendar Views:**
- Daily
- Weekly
- Monthly

---

### Epic 10 — Report Generation

**Purpose:** Generate professional medical reports for patients.

**Core Capabilities:**
- Generate patient report
- Export reports (PDF)
- Include patient info, treatment history, session summary, therapist notes

---

### Epic 11 — Search System

**Purpose:** Allow fast retrieval of information.

**Search Capabilities:**
- Search patients
- Search documents
- Search notes
- Search exercises

---

### Epic 12 — Notification & Reminder System

**Purpose:** Help therapists stay organized.

**Notifications:**
- Appointment reminders
- Internal reminders
- Task reminders

---

### Epic 13 — Reporting & Analytics

**Purpose:** Provide insights to doctors.

**Possible Metrics:**
- Number of patients
- Number of sessions
- Treatment progress
- Appointment statistics

---

### Epic 14 — Audit Logging & Compliance

**Purpose:** Ensure traceability and legal accountability.

**Logged Events:**
- Login / logout
- Patient creation
- Patient modification
- Document uploads
- Document deletion
- Note updates
- Session updates

**Requirements:**
- Immutable logs
- Admin visibility

---

### Epic 15 — System Administration

**Purpose:** Allow system-level control.

**Admin Capabilities:**
- Manage doctors
- Manage system users
- Monitor system activity
- View audit logs
- Configure system settings

---

### Epic 16 — Localization (Multi-Language)

**Purpose:** Support multiple languages.

**Languages:**
- English
- Arabic

**Requirements:**
- Translatable UI
- Localized forms

---

### Epic 17 — Injury Management

**Purpose:** Track specific patient injuries and their treatment sessions.

**Core Capabilities:**
- Create injury folder for a patient
- Attach general info to injury
- Upload documents related to injury
- Create sessions linked to injury
- Track session history per injury
- Generate injury-specific reports

---

### Epic 18 — Injury Form Templates Management

**Purpose:** Allow doctors to create reusable templates for injury forms.

**Core Capabilities:**
- Create predefined injury form templates
- Define required attributes per template
- Assign template to patient injury
- Customize templates for each doctor
- Apply template during patient intake

---

### Future Epics (Not v1)

- Billing & Payments
- Insurance Integration
- Patient Portal
- Telemedicine
- AI Diagnosis Assistance
- Advanced Data Analytics
- Exercise Video Library
- Patient–Doctor Messaging
- Inventory Management

