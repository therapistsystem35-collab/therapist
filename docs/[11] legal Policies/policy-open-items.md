# TheraLink policy open items

Internal counsel and operations checklist. Last repository review: July 20, 2026.

The public Policies page must remain marked `DRAFT — PENDING LEGAL REVIEW` until every publication-blocking item is resolved and qualified Lebanese counsel approves the final text.

## Operator and contact details

- [ ] Confirm the full legal entity name.
- [ ] Confirm company registration details, if they should appear.
- [ ] Confirm the registered and mailing addresses.
- [ ] Confirm the privacy contact email and monitored process.
- [ ] Confirm the legal/terms contact email.
- [ ] Decide whether a named privacy lead is appropriate; do not call anyone a Data Protection Officer without a confirmed appointment and legal basis.
- [ ] Confirm the support inbox and configured SMTP vendor.

## Lebanese-law review

- [ ] Have qualified Lebanese counsel review the full page against Law No. 81 of 2018 on Electronic Transactions and Personal Data.
- [ ] Confirm which Ministry declarations, notifications, authorizations, publications, or other requirements apply to each processing activity.
- [ ] Confirm the effect of any relevant Ministry of Economy and Trade guidance and the correct reference to Article 98 or other provisions.
- [ ] Identify health-sector, professional, medical-record, physiotherapy, and patient-confidentiality obligations that apply in addition to Law No. 81/2018.
- [ ] Confirm whether TheraLink, a clinic, and/or an individual therapist is controller, processor, joint controller, custodian, or another role for each activity.
- [ ] Confirm the lawful basis for every purpose; do not rely on one basis for all processing.
- [ ] Confirm whether the patient report-access state constitutes consent, authorization, acknowledgment, or a product permission only.
- [ ] Confirm access, correction, objection, withdrawal, complaint, portability (if any), and deletion rights and exceptions.
- [ ] Confirm the competent Ministry/authority contact and when it is appropriate to name it in a complaints section.

## Children and guardians

- [ ] Define the applicable age threshold(s) and capacity rules.
- [ ] Define what evidence of parental responsibility, guardianship, or other authority is required.
- [ ] Confirm whether the first linked guardian may act for all portal/report decisions.
- [ ] Define how authority is updated, contested, handed off, or revoked.
- [ ] Confirm what a guardian can view and edit, and whether that differs by age or record category.
- [ ] Confirm how guardian data is retained after a patient reaches the relevant age or authority ends.

## Retention, deletion and records governance

- [ ] Approve a retention schedule for account and identity records.
- [ ] Approve a retention schedule for patient clinical records, cases, sessions, assessments, medications, notes, documents, and reports.
- [ ] Approve a retention schedule for appointment and schedule data.
- [ ] Approve a retention schedule for contact requests and support email.
- [ ] Approve a retention schedule for audit logs and define who may delete them.
- [ ] Approve a retention schedule for operational logs, CSP reports, failed jobs, and security events.
- [ ] Approve a retention schedule for device fingerprints, login attempts, and account lock/block state.
- [ ] Approve a purge schedule for expired/consumed activation-token rows.
- [ ] Confirm whether expired OTP fields require scheduled cleanup in addition to on-use cleanup.
- [ ] Define deletion behavior for soft-deleted users and patient relationships.
- [ ] Define data export and post-termination access for therapists/practices and patients.
- [ ] Inventory backups, snapshots, object versioning, backup locations, retention, restoration access, and deletion propagation.
- [ ] Reconcile professional recordkeeping duties with individual deletion requests.

## Providers and international processing

- [ ] Confirm the production Fly.io organization, application region(s), database deployment, and contract.
- [ ] Confirm whether PostgreSQL and Redis are Fly-managed, self-managed, or supplied by another vendor in production.
- [ ] Confirm Cloudflare R2 account location options, bucket settings, object versioning, deletion behavior, and contract.
- [ ] Confirm Cloudflare Turnstile widget mode, hostname list, pre-clearance setting, ephemeral-ID setting, and provider terms.
- [ ] Confirm Twilio account region, WhatsApp sender, approved templates, delivery-log retention, subprocessors, and contract.
- [ ] Identify the configured SMTP/email provider and its processing locations, retention, and subprocessors.
- [ ] Confirm the LogBull production topology, hosting region, access model, data retention, backups, and vendor/self-hosted legal terms.
- [ ] Confirm every country in which providers or support personnel may process information.
- [ ] Establish the applicable cross-border transfer basis and supporting contracts; do not state one publicly until counsel confirms it.
- [ ] Maintain an approved subprocessor register and a change-notification process.

## Security and incident handling

- [ ] Approve a public description of security measures that does not expose sensitive implementation detail.
- [ ] Confirm production session cookie settings and absolute/idle session rules.
- [ ] Review whether Redis caches sensitive decoded model data and whether production Redis is appropriately isolated.
- [ ] Review LogBull, local logs, slow-query bindings, queued job payloads, and failed-job exceptions for personal/clinical-data leakage.
- [ ] Define incident intake, severity assessment, containment, investigation, evidence preservation, and notification responsibilities.
- [ ] Confirm statutory/professional incident notification recipients and timing.
- [ ] Define a security contact route and coordinated vulnerability-reporting process, if offered.

## Cookies and browser technologies

- [ ] Confirm the exact production session-cookie name, duration, domain, `Secure`, `HttpOnly`, and `SameSite` attributes.
- [ ] Confirm when Laravel emits `XSRF-TOKEN` on public and authenticated routes.
- [ ] Confirm that the current public login has no active remember-me option and whether any alternate route can issue a recaller cookie.
- [ ] Confirm the Turnstile browser-storage and clearance-cookie configuration in production.
- [ ] Determine Lebanese cookie/electronic-communications notice and consent requirements.
- [ ] Decide whether a cookie banner is required. Do not add one unless nonessential technology or counsel requires it.
- [ ] Re-audit analytics, marketing tags, CDNs, local storage, session storage, and new providers before approval.

## Patient portal and clinical access

- [ ] Confirm the legal meaning and wording of approve/decline report access.
- [ ] Confirm whether the current seven-day automatic decline is appropriate and how it should be explained.
- [ ] Confirm whether approvals should expire or be withdrawable and how withdrawal affects already downloaded reports.
- [ ] Confirm when a case report is considered complete and whether a stored immutable report version is required.
- [ ] Confirm patient/guardian rights to source clinical records compared with generated reports.
- [ ] Confirm who may correct reports and how recipients are notified of corrections.
- [ ] Confirm whether profile identity updates by patients/guardians require practice review.

## Terms, subscriptions and commercial rules

- [ ] Confirm how and when final Terms are accepted and how acceptance evidence is retained.
- [ ] Confirm account eligibility and professional-license verification requirements.
- [ ] Confirm acceptable-use, suspension, investigation, and termination procedures.
- [ ] Confirm clinical-responsibility, emergency-service, and medical-software wording.
- [ ] Confirm record ownership, database rights, customer content rights, and the limited license needed to host/process content.
- [ ] Confirm intellectual-property ownership for the application, brand, logo, and documentation without claiming third-party libraries or user records.
- [ ] Replace or disable the demo payment gateway before any real production billing representation.
- [ ] Confirm plan periods, pricing currency, discounts, renewals, expiry, cancellation, taxes, invoicing, and payment status behavior.
- [ ] Approve subscription cancellation and refund rules.
- [ ] Confirm storage and patient-limit consequences, suspension rules, grace periods, and data-export rights.
- [ ] Define service availability, maintenance, support, and any service-level commitments.
- [ ] Have counsel draft/approve warranty, liability, and indemnity provisions; do not publish aggressive generic boilerplate.

## Governing law, disputes and updates

- [ ] Confirm governing law (expected Lebanon, counsel to confirm).
- [ ] Confirm competent courts.
- [ ] Confirm any pre-litigation complaint or dispute process.
- [ ] Do not add arbitration unless expressly approved.
- [ ] Confirm how material policy changes will be announced and what notice period applies.
- [ ] Assign the first approved policy version, approval date, publication date, and effective date.
- [ ] Record the approving counsel and internal owner outside the public page as appropriate.

## Publication gate

- [ ] Complete final repository behavior audit.
- [ ] Complete production infrastructure and contract audit.
- [ ] Resolve all bracketed public-page facts.
- [ ] Confirm the public subprocessor table and policy links.
- [ ] Confirm the public cookie table against live response headers and browser inspection.
- [ ] Confirm no unsupported feature or certification statement appears.
- [ ] Confirm no U.S.-specific protected-health terminology appears.
- [ ] Obtain written approval from qualified Lebanese counsel.
- [ ] Only after approval: replace draft status, assign effective date, and publish through an authorized release process.
