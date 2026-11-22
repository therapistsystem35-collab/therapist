# F2 fix-up

## Files changed
- resources/js/spa/pages/admin/therapistDetails/ProfilePanel.tsx (rebuilt to spec E1; identity card uses AdminSwitch)
- resources/js/spa/pages/admin/TherapistDetails.test.tsx
- lang/en/admin.php, lang/ar/admin.php
- Test files updated for relabels: BlogCategories, BlogPosts, BroadcastModal, CompanyExpenses, ContactSubmissions, SubscriptionPlans, SystemErrors, SystemSettings, Therapists (all under pages/admin)

## Profile tab
One Card "Profile details" with Contact (Email + caption, Phone number, Clinic address), Account (Member since via formatDate, Last login server label, Password), Professional (Specialty, License number from edit.license_nb). N/A and empty show a muted "—". Each group: 14px semibold heading, DescriptionList columns={2} wrap, 12rem heading rail from lg. Patient identity card kept below with the same mutation, now AdminSwitch with its label and help line.
Added key therapist_details.group_account ("Account"), en and ar. Removed unused therapist_details keys information, contact_info, registration_date, specialty_category (no other use in resources/js).

## Relabels (old -> new), mirrored in lang/ar (ar value already Arabic for general_settings_saved, left as is)
- billing.payment_status_2: Payment Status -> Payment status
- billing.billing_date: Billing Date -> Billing date
- blog_categories.blog_categories / blog_posts.blog_posts / blog_post_form.blog_posts: Blog Categories -> Blog categories; Blog Posts -> Blog posts
- broadcast_modal: All Users / All Therapists / All Patients / Specific User -> All users / All therapists / All patients / Specific user
- company_expenses.company_expenses: Company Expenses -> Company expenses
- contact_submissions: Contact Submissions -> Contact submissions; View Details -> View details
- dashboard.admin_dashboard: Admin Dashboard -> Admin dashboard
- plan_details / subscription_plans / subscription_plans_view_mode .subscription_plans: Subscription Plans -> Subscription plans
- system_activity.system_activity: System Activity -> System activity
- system_errors.system_errors: System Errors -> System errors
- system_settings: General Settings -> General settings; Phone Number -> Phone number; "General Settings saved successfully" -> "General settings saved successfully"; "WhatsApp Reminders & Activation Messages" -> "WhatsApp reminders & activation messages"
- therapist_create_modal.physical_therapist: Physical Therapist -> Physical therapist
- therapist_details.therapist_details: Therapist Details -> Therapist details
- therapists: Total Therapists, Active Therapists, Expiring Soon, Therapist Name, Phone Number -> sentence case
- notifications_page: All Time / This Month / This Week -> All time / This month / This week
"Data export" was already sentence case. Left alone: brand and proper nouns (Whish Pay, Export Excel, Copy Markdown, Legal Guardian under patients, Raw Meta data).

## Needs backend
Server-built nav labels in SpaShellBuilder.php were not touched; any Title Case there (e.g. "Subscription Plans", "Contact Submissions" sidebar entries) needs the same sentence-case change.

## Test changes
- "suspends the account..." now asserts no switch inside the page header element.
- New test: identity switch PATCHes patient-identity-permission with { can_edit_patient_identity: true }.
- Pinned titles updated in the 9 files above.

## Counts
- vitest pages/admin: 31 files, 353 tests, all pass (pages/admin + components: 133 files, 876 tests pass).
- tsc: only the 4 known errors. oxlint on changed TSX: clean. php -l both lang files OK; i18n:export done (44 files).
