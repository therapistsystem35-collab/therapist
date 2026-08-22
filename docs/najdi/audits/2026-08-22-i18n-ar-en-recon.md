# 2026-08-22 i18n AR/EN Recon

Read-only Phase 1 audit for the bilingual public site foundation. Scope was public Home and public-site routes/assets only. Admin/Physio/Patient panel files were not touched. Locked hero scene files were inventoried by path/reference only.

## 1. View Inventory

Home route:

- `/home`, route name `public.home`, controller `app/Http/Controllers/PublicSite/HomeController.php`.
- `/` redirects to `/home`, route name `home`.

Blade files rendered for public Home:

- `resources/views/public/home.blade.php`
- `resources/views/partials/favicon.blade.php`
- `resources/views/partials/public-nav.blade.php`
- `resources/views/public/partials/waiting-list-section.blade.php` when `$showWaitingList` is true
- `resources/views/partials/public-subscription-plans.blade.php` when `$plansPreview['plans']` is non-empty
- `resources/views/partials/public-footer.blade.php`
- `resources/views/components/logo-loader.blade.php`
- `resources/views/components/phone-country-input-static.blade.php` from the waiting-list partial
- Heroicon/dynamic icon components are rendered via package/components, not local public Blade partials.

Locked hero scene files inventoried only:

- `public/js/filament/public/home-workspace-scene.js`
- `public/js/filament/public/home-workspace.js`
- `public/js/filament/public/home-workspace-config.js`
- `public/js/filament/public/home-workspace-post.js`
- `public/js/filament/public/home-hero-bootstrap.js`
- `public/js/filament/public/home-reveal.js`
- `public/js/vendor/three/0.158.0/**`
- `public/js/vendor/gsap/3.12.5/**`

## 2. String Extraction

### `resources/views/public/home.blade.php`

| Line | Raw string | Proposed key |
| --- | --- | --- |
| 2 | `en` | `seo.html_lang` |
| 7 | `Physiotherapy Practice Management Software \| TheraLink` | `seo.title` |
| 10 | `Physiotherapy practice management software for clinics in Lebanon. TheraLink organises patient records, appointments, sessions, and progress in one connected workspace.` | `seo.description` |
| 16 | `Physiotherapy Practice Management Software \| TheraLink` | `seo.og_title` |
| 17 | `Physiotherapy practice management software for clinics in Lebanon. TheraLink organises patient records, appointments, sessions, and progress in one connected workspace.` | `seo.og_description` |
| 21 | `Physiotherapy Practice Management Software \| TheraLink` | `seo.twitter_title` |
| 22 | `Physiotherapy practice management software for clinics in Lebanon. TheraLink organises patient records, appointments, sessions, and progress in one connected workspace.` | `seo.twitter_description` |
| 53 | `TheraLink` | `seo.schema_name` |
| 55 | `Physiotherapy practice management software that organises patient records, appointments, sessions, and progress in one connected workspace.` | `seo.schema_description` |
| 56 | `MedicalApplication` | `seo.schema_application_category` |
| 57 | `Web` | `seo.schema_operating_system` |
| 58 | `en` | `seo.schema_in_language` |
| 65 | `TheraLink` | `seo.organization_name` |
| 114 | `Appointments` | `hero.card_appointments_title` |
| 115 | `Stay on top of your schedule and never miss a session.` | `hero.card_appointments_copy` |
| 121 | `WhatsApp Reminders` | `hero.card_whatsapp_title` |
| 122 | `Send automatic reminders and keep patients engaged.` | `hero.card_whatsapp_copy` |
| 128 | `Session Notes` | `hero.card_session_notes_title` |
| 129 | `Capture notes and plan better care, every time.` | `hero.card_session_notes_copy` |
| 135 | `Patient Records` | `hero.card_patient_records_title` |
| 136 | `All patient information organized and accessible.` | `hero.card_patient_records_copy` |
| 142 | `Progress Tracking` | `hero.card_progress_title` |
| 143 | `Track outcomes and celebrate every win with your patients.` | `hero.card_progress_copy` |
| 172 | `Connecting therapists and patients` | `hero.eyebrow_line_1` |
| 173 | `Through organized care.` | `hero.eyebrow_line_2` |
| 177 | `More time for care.` | `hero.heading_line_1` |
| 178 | `Less time for admin.` | `hero.heading_line_2` |
| 182 | `TheraLink helps therapists organize appointments, capture notes, and manage patient care&mdash;so you can focus on what matters most.` | `hero.support` |
| 187 | `Start free trial` | `hero.primary_cta` |
| 191 | `Explore features` | `hero.secondary_cta` |
| 430 | `Patient records` | `features.patient_records_title` |
| 431 | `Identity, history, medications, notes, and documents in one clinical folder per patient.` | `features.patient_records_copy` |
| 437 | `Appointment calendar` | `features.appointment_calendar_title` |
| 438 | `Month, week, and day views linked to patients and cases — including walk-ins and reschedules.` | `features.appointment_calendar_copy` |
| 444 | `Cases & sessions` | `features.cases_sessions_title` |
| 445 | `Track each rehab episode with visit notes, pain scores, exercises, and a body pain map.` | `features.cases_sessions_copy` |
| 451 | `Exercise library` | `features.exercise_library_title` |
| 452 | `Shared catalog plus your private exercises — attach sets and reps straight to the session.` | `features.exercise_library_copy` |
| 458 | `Clinical templates` | `features.clinical_templates_title` |
| 459 | `Reusable assessment forms filled against the patient or case — less reinventing paperwork.` | `features.clinical_templates_copy` |
| 465 | `WhatsApp reminders` | `features.whatsapp_reminders_title` |
| 466 | `Automatic patient reminders before visits so follow-ups do not slip through.` | `features.whatsapp_reminders_copy` |
| 472 | `Practice analytics` | `features.practice_analytics_title` |
| 473 | `Sessions, cases, peak hours, body areas, and inactive patients — scoped to your practice.` | `features.practice_analytics_copy` |
| 479 | `Income tracking` | `features.income_tracking_title` |
| 480 | `Log session fees and expenses, see net profit, and export statements when you need them.` | `features.income_tracking_copy` |
| 489 | `Key features` | `features.kicker` |
| 490 | `Everything your practice needs in one workspace.` | `features.heading` |
| 499 | `Feature spinner` | `features.spinner_aria_label` |
| 510 | `Spin the feature wheel` | `features.spin_aria_label` |
| 511 | `Spin` | `features.spin_label` |
| 536 | `Selected feature` | `features.selected_feature_kicker` |
| 541 | `Drag the wheel, click a spoke, or hit Spin` | `features.wheel_hint` |
| 560 | `{{ $feature['title'] }} in TheraLink` | `features.screenshot_alt` |
| 570 | `{{ $feature['title'] }} screenshot placeholder` | `features.screenshot_placeholder_aria_label` |
| 575 | `Add screenshot` | `features.add_screenshot` |
| 596 | `Problem &rarr; Solution` | `features.problem_solution_kicker` |
| 597 | `Care falls apart when the practice lives in fragments.` | `features.problem_solution_heading` |
| 602, 610, 629, 648, 667, 686, 705 | `Before` | `features.before_label` |
| 604, 620, 639, 658, 677, 696, 715 | `With TheraLink` | `features.with_theralink_label` |
| 614 | `Patient information scattered everywhere` | `features.problem_patient_information` |
| 624 | `Patient records in one place` | `features.solution_patient_records` |
| 633 | `Manual appointment management` | `features.problem_manual_appointments` |
| 643 | `Appointments tied to the clinical file` | `features.solution_clinical_file_appointments` |
| 652 | `Difficult treatment and progress tracking` | `features.problem_progress_tracking` |
| 662 | `Progress tracked from work already logged` | `features.solution_progress_tracking` |
| 671 | `Too much paperwork` | `features.problem_paperwork` |
| 681 | `Notes and reports without the paperwork pile` | `features.solution_notes_reports` |
| 690 | `Forgetting follow-ups` | `features.problem_followups` |
| 700 | `Follow-ups that stay on schedule` | `features.solution_followups` |
| 709 | `Spending time on administration instead of patients` | `features.problem_admin_time` |
| 719 | `More chair-side time, less admin` | `features.solution_chair_side_time` |
| 731 | `Appointments, notes, and progress finally live in one place. Less chasing files, more time with patients.` | `features.testimonial_1` |
| 732 | `Patient invites over WhatsApp just work. The portal stays simple — they see what they need, nothing extra.` | `features.testimonial_2` |
| 733 | `Session history is easy to find when I write reports. I stop digging through folders every week.` | `features.testimonial_3` |
| 734 | `The calendar and clinical record stay connected. Fewer no-shows, clearer follow-ups.` | `features.testimonial_4` |
| 735 | `We onboarded quickly and the workspace feels built for physiotherapy, not a generic clinic tool.` | `features.testimonial_5` |
| 736 | `Plans and exercises stay with the patient record. Handoffs between therapists are much cleaner.` | `features.testimonial_6` |
| 742 | `Testimonials` | `features.testimonials_kicker` |
| 743 | `What practices say about TheraLink.` | `features.testimonials_heading` |
| 751 | `Practice testimonials` | `features.testimonials_aria_label` |
| 759 | `5 out of 5 stars` | `features.testimonial_rating_aria_label` |
| 784 | `Getting started` | `features.getting_started_kicker` |
| 785 | `Start with a guided setup.` | `features.getting_started_heading` |
| 787 | `Tell us about your practice, and we will provision the workspace before your first login.` | `features.getting_started_lead` |
| 793 | `1` | `features.step_1_number` |
| 795 | `Contact Us` | `features.step_contact_title` |
| 796 | `Send a short enquiry so our team can confirm fit and prepare your clinic account.` | `features.step_contact_copy` |
| 801 | `2` | `features.step_2_number` |
| 803 | `Activate Your Account` | `features.step_activate_title` |
| 804 | `When setup is ready, use your activation link to set a password and sign in.` | `features.step_activate_copy` |
| 809 | `3` | `features.step_3_number` |
| 811 | `Manage Your Patients` | `features.step_manage_title` |
| 812 | `Add patients, schedule sessions, and keep daily practice work in one workspace.` | `features.step_manage_copy` |
| 819 | `Contact Us` | `features.getting_started_cta` |
| 832 | `By invitation` | `features.final_cta_kicker` |
| 833 | `Set up your practice workspace.` | `features.final_cta_heading` |
| 835-836 | `We onboard a small number of practices at a time and configure each workspace personally. Tell us about yours — we&rsquo;ll take it from there.` | `features.final_cta_copy` |
| 841 | `Request access` | `features.final_cta_primary` |
| 845 | `Sign in` | `features.final_cta_secondary` |
| 849 | `Encrypted records &middot; Built for therapists worldwide` | `features.final_cta_trust` |

### `resources/views/partials/public-nav.blade.php`

| Line | Raw string | Proposed key |
| --- | --- | --- |
| 1 | `Skip to content` | `nav.skip_to_content` |
| 6 | `TheraLink` | `nav.logo_alt` |
| 10 | `Primary navigation` | `nav.primary_aria_label` |
| 11, 45 | `Home` | `nav.home` |
| 12, 46 | `About Us` | `nav.about` |
| 13, 47 | `Policies` | `nav.policies` |
| 14, 48 | `Contact Us` | `nav.contact` |
| 21, 49 | `Sign in` | `nav.sign_in` |
| 26 | `Open navigation` | `nav.open_navigation` |
| 41 | `Mobile navigation` | `nav.mobile_aria_label` |

### `resources/views/public/partials/waiting-list-section.blade.php`

| Line | Raw string | Proposed key |
| --- | --- | --- |
| 14 | `You're on the list, {$waitingListFirstName}.` | `waitlist.success_headline_named` |
| 15 | `You're on the list.` | `waitlist.success_headline` |
| 33, 85 | `Early access` | `waitlist.kicker` |
| 35 | `Physiotherapist? Join the TheraLink waiting list` | `waitlist.section_heading` |
| 37, 89 | `This data will be taken only to contact you when launch is on September 1, 2026.` | `waitlist.launch_copy` |
| 50 | `Sep 1` | `waitlist.launch_chip` |
| 52, 195 | `Join waiting list` | `waitlist.join_cta` |
| 67, 93 | `Close waiting list dialog` | `waitlist.close_dialog_aria_label` |
| 87 | `Join the TheraLink waiting list` | `waitlist.modal_heading` |
| 102 | `Waitlist confirmed` | `waitlist.confirmed_kicker` |
| 105 | `We'll message you soon so you're ready to start using TheraLink from September 1, 2026.` | `waitlist.confirmed_copy` |
| 134 | `Full name` | `waitlist.full_name_label` |
| 134, 155 | `*` | `waitlist.required_marker` |
| 155 | `Phone` | `waitlist.phone_label` |
| 163 | `+961 70 123 456` | `waitlist.phone_placeholder` |
| 175 | `Email` | `waitlist.email_label` |
| 175 | `(optional)` | `waitlist.optional_label` |

Related public request/controller strings:

| File:line | Raw string | Proposed key |
| --- | --- | --- |
| `app/Http/Controllers/PublicSite/WaitingListController.php:21` | `Too many waiting-list attempts from your network. Please try again later.` | `waitlist.rate_limit_message` |
| `app/Http/Controllers/PublicSite/WaitingListController.php:23` | `We could not save your details right now. Please try again in a moment.` | `waitlist.failure_message` |
| `app/Http/Controllers/PublicSite/WaitingListController.php:25` | `You are on the waitlist. We will be in touch soon.` | `waitlist.success_message` |
| `app/Http/Requests/PublicSite/JoinWaitingListRequest.php:75` | `Enter your full name.` | `waitlist.validation_full_name_required` |
| `app/Http/Requests/PublicSite/JoinWaitingListRequest.php:76` | `Full name must be at least 2 characters.` | `waitlist.validation_full_name_min` |
| `app/Http/Requests/PublicSite/JoinWaitingListRequest.php:77` | `Full name must be at most {$nameMax} characters.` | `waitlist.validation_full_name_max` |
| `app/Http/Requests/PublicSite/JoinWaitingListRequest.php:78` | `Enter your phone number.` | `waitlist.validation_phone_required` |
| `app/Http/Requests/PublicSite/JoinWaitingListRequest.php:79` | `Phone must be at most {$phoneMax} characters.` | `waitlist.validation_phone_max` |
| `app/Http/Requests/PublicSite/JoinWaitingListRequest.php:80` | `Enter a phone number using normal international phone formatting.` | `waitlist.validation_phone_format` |
| `app/Http/Requests/PublicSite/JoinWaitingListRequest.php:81` | `Email must be at most {$emailMax} characters.` | `waitlist.validation_email_max` |
| `app/Http/Requests/PublicSite/JoinWaitingListRequest.php:82` | `Enter a valid email address, or leave it blank.` | `waitlist.validation_email_format` |
| `app/Http/Requests/PublicSite/JoinWaitingListRequest.php:92` | `full name` | `waitlist.attribute_full_name` |
| `app/Http/Requests/PublicSite/JoinWaitingListRequest.php:93` | `phone` | `waitlist.attribute_phone` |
| `app/Http/Requests/PublicSite/JoinWaitingListRequest.php:94` | `email` | `waitlist.attribute_email` |
| `app/Http/Requests/PublicSite/JoinWaitingListRequest.php:112` | `This phone number is already on the waiting list.` | `waitlist.validation_phone_duplicate` |

### `resources/views/partials/public-subscription-plans.blade.php`

| Line | Raw string | Proposed key |
| --- | --- | --- |
| 27 | `Plans` | `features.plans_kicker` |
| 28 | `A plan for the size of your practice.` | `features.plans_heading` |
| 32 | `Billing period` | `features.billing_period_aria_label` |
| 33 | `Billing period` | `features.billing_period_label` |
| 38 | `Select billing months` | `features.billing_months_aria_label` |
| 46 | `1 mo` | `features.billing_one_month_short` |
| 46 | `{{ $months }} mo` | `features.billing_months_short` |
| 63 | `{{ $plan['name'] }} plan card` | `features.plan_card_aria_label` |
| 68 | `Recommended` | `features.plan_recommended` |
| 70 | `{{ $plan['name'] }}` | dynamic DB/admin plan name |
| 73 | `Price for selected period` | `features.price_for_selected_period_aria_label` |
| 75, 169 | `Contact us` | `features.contact_us` |
| 78 | `Not offered` | `features.not_offered` |
| 80 | `This plan is not available for {{ $defaultMonths === 1 ? '1 month' : $defaultMonths.' months' }}.` | `features.plan_not_available` |
| 91 | `/ month` | `features.price_per_month` |
| 101 | `Active discount` | `features.active_discount_aria_label` |
| 104 | `{{ $period['discount']['label'] }}` | dynamic DB/admin discount label |
| 105 | `{{ $period['discount']['expiry_label'] }}` | dynamic service discount expiry label |
| 114 | `View more` | `features.view_more` |
| 117 | `{{ $plan['desc'] }}` | dynamic DB/admin plan description |
| 121 | `{{ $plan['name'] }} plan features` | `features.plan_features_aria_label` |
| 126 | `Capacity and storage tailored to your clinic.` | `features.plan_capacity_tailored` |
| 128 | `Up to {{ number_format((int) $plan['max_patients']) }} patients &middot; {{ $plan['max_storage_label'] }} storage` | `features.plan_limits` |
| 134 | `Appointments and patient records` | `features.plan_feature_appointments_records` |
| 138 | `Cases and session notes` | `features.plan_feature_cases_sessions` |
| 142 | `Progress tracking and reports` | `features.plan_feature_progress_reports` |
| 149 | `Discuss the {{ $plan['name'] }} plan with TheraLink` | `features.discuss_plan_aria_label` |
| 151 | `Discuss this plan` | `features.discuss_plan` |
| 160 | `Custom clinic system card` | `features.custom_clinic_card_aria_label` |
| 164 | `For clinics` | `features.for_clinics` |
| 165 | `Custom` | `features.custom_plan_name` |
| 168 | `Custom pricing` | `features.custom_pricing_aria_label` |
| 173 | `We design and build a TheraLink system around how your clinic works.` | `features.custom_lede` |
| 176 | `Custom clinic features` | `features.custom_features_aria_label` |
| 179 | `Workflows tailored to your clinic` | `features.custom_feature_workflows` |
| 183 | `Custom features and integrations` | `features.custom_feature_integrations` |
| 187 | `Dedicated setup with your team` | `features.custom_feature_setup` |
| 191 | `Support as your practice grows` | `features.custom_feature_support` |
| 198 | `Contact TheraLink about a custom clinic system` | `features.custom_contact_aria_label` |
| 200 | `Contact us` | `features.custom_contact` |

### `resources/views/partials/public-footer.blade.php`

| Line | Raw string | Proposed key |
| --- | --- | --- |
| 1 | `Site footer` | `footer.site_footer_aria_label` |
| 5 | `TheraLink` | `footer.brand_name` |
| 6 | `Practice management for therapists and clinics.` | `footer.tagline` |
| 9 | `Footer` | `footer.nav_aria_label` |
| 10 | `Home` | `footer.home` |
| 11 | `About Us` | `footer.about` |
| 12 | `Policies` | `footer.policies` |
| 13 | `Contact Us` | `footer.contact` |
| 14 | `Sign in` | `footer.sign_in` |
| 19 | `{{ config('contact.phone_display') }}` currently default `+961 81 995 013` | `footer.phone_display` |
| 22 | `{{ config('contact.to_email') }}` currently default `info@theralink.cloud` | `footer.email` |
| 29 | `Instagram` | `footer.instagram` |
| 35 | `&copy; {{ date('Y') }} TheraLink. All rights reserved.` | `footer.copyright` |

### `resources/views/components/logo-loader.blade.php`

| Line | Raw string | Proposed key |
| --- | --- | --- |
| 32 | `Loading` | `hero.loading` |

### `resources/views/components/phone-country-input-static.blade.php`

| Line | Raw string | Proposed key |
| --- | --- | --- |
| 6 | `81 234 567` | `waitlist.phone_default_placeholder` |
| 38, 69 | `{{ $selected['name'] }}` / `{{ $option['name'] }}` country names from helper | dynamic country option data |
| 45 | `Select` | `waitlist.country_select_placeholder` |
| 51 | `Search` | `waitlist.country_search_placeholder` |
| 74 | `{{ $option['name'] }}` country names from helper | dynamic country option data |
| 75 | `+{{ $option['dial'] }}` dial code | numeric/dynamic country option data |

## 3. Proposed Translation Keys

Key namespace pattern proposed by section:

- `lang/{locale}/public/seo.php`: all `seo.*` keys listed above.
- `lang/{locale}/public/nav.php`: all `nav.*` keys listed above.
- `lang/{locale}/public/hero.php`: all `hero.*` keys listed above.
- `lang/{locale}/public/features.php`: all `features.*` keys listed above, including plans/testimonials/getting-started/final-CTA because the allowed future sections list does not include separate `plans`, `testimonials`, or `cta`.
- `lang/{locale}/public/waitlist.php`: all `waitlist.*` keys listed above.
- `lang/{locale}/public/footer.php`: all `footer.*` keys listed above.

Dynamic strings needing a non-static source:

- Plan names, descriptions, prices, storage labels, discount labels, and expiry labels from `$plansPreview`.
- Country names/dial codes from `PhoneCountryHelper::options()`.
- Validation values interpolating `$nameMax`, `$phoneMax`, `$emailMax`.
- Personalized waitlist success headline using `$waitingListFirstName`.

## 4. CSS Directional Audit

Public-site CSS scanned:

- `public/css/public-home.css`
- `public/css/filament/public/home.css`
- `public/css/filament/public/home-content-theme.css`
- `public/css/filament/public/home-plans.css`
- `public/css/filament/public/about.css`
- `public/css/filament/public/contact.css`
- `public/css/filament/public/policies.css`
- `public/css/filament/public/waiting-list.css`
- `public/css/filament/shared/nationality-select.css`
- `public/css/logo-loader.css`

Tailwind utilities in Home Blade:

- No physical-direction Tailwind utilities found in `resources/views/public/home.blade.php` or Home-rendered public partials. Classes are custom `tl-*`/`phone-*` classes.

Directional hits:

| File:line | Hit | Classification |
| --- | --- | --- |
| `public/css/public-home.css:788,794,801,807,813` | Hero feature cards `right: ...` | excluded - locked hero scene, do not touch |
| `public/css/public-home.css:1067` | `right: -0.15rem` | needs manual review, pseudo/visual positioning |
| `public/css/public-home.css:1073` | `border-right` | safe to convert -> `border-inline-end` if semantically directional; otherwise manual for triangle/shape |
| `public/css/public-home.css:1081` | `left: 50%` | needs manual review, centering coordinate |
| `public/css/public-home.css:1941` | `margin-left` | safe to convert -> `margin-inline-start` |
| `public/css/public-home.css:1978` | `right: calc(...)` | needs manual review, decorative connector/offset |
| `public/css/public-home.css:1983` | `border-right` | safe to convert -> `border-inline-end` if semantic divider; manual if decorative connector |
| `public/css/public-home.css:1991` | `right: calc(...)` | needs manual review, decorative connector/offset |
| `public/css/public-home.css:2161,2195` | `margin-left` | safe to convert -> `margin-inline-start` |
| `public/css/public-home.css:2616-2617` | `left`, `right: auto` | excluded - locked hero scene/mobile hero positioning, do not touch |
| `public/css/public-home.css:2642,2648,2655,2661,2667` | Hero/mobile connector/card `left` | excluded - locked hero scene, do not touch |
| `public/css/public-home.css:2794,2799,2804,2809,2814` | Hero/mobile connector/card `left` | excluded - locked hero scene, do not touch |
| `public/css/public-home.css:2916,2921,2926,2931,2936` | Hero/mobile connector/card `left` | excluded - locked hero scene, do not touch |
| `public/css/public-home.css:3050` | `left: 2rem` | excluded - locked hero scene/mobile hero positioning, do not touch |
| `public/css/public-home.css:3148,3153,3158,3163,3168` | Hero/mobile connector/card `left` | excluded - locked hero scene, do not touch |
| `public/css/public-home.css:3194,3199,3204,3209,3214` | Hero/mobile connector/card `left` | excluded - locked hero scene, do not touch |
| `public/css/filament/public/home-content-theme.css:95-96` | `margin-right/left: auto` | safe to convert -> `margin-inline: auto` |
| `public/css/filament/public/home-content-theme.css:165` | `padding-left: 0` | safe to convert -> `padding-inline-start: 0` |
| `public/css/filament/public/home-content-theme.css:169` | `border-left` | safe to convert -> `border-inline-start` |
| `public/css/filament/public/home-content-theme.css:322-323` | `padding-right/left` | safe to convert -> `padding-inline` |
| `public/css/filament/public/home-content-theme.css:339` | `border-left: 0` | safe to convert -> `border-inline-start: 0` |
| `public/css/filament/public/home-content-theme.css:372` | `text-align: left` | safe to convert -> `text-align: start` |
| `public/css/filament/public/home-content-theme.css:376` | `margin-left: 0` | safe to convert -> `margin-inline-start: 0` |
| `public/css/filament/public/about.css:321,325,337,349,684,694-695,712,716,892,896,901,905,918` | `left/right` decorative map/orb/button offsets | needs manual review |
| `public/css/filament/public/about.css:331-332,343-344,355,500,506` | `left: 50%`, `translateX(-50%)` centering/rotation | needs manual review |
| `public/css/filament/public/home-plans.css:5-6` | `margin-right/left: auto` | safe to convert -> `margin-inline: auto` |
| `public/css/filament/public/home-plans.css:368-369` | `padding-right/left` | safe to convert -> `padding-inline` |
| `public/css/filament/public/contact.css:137` | `margin-left` | safe to convert -> `margin-inline-start` |
| `public/css/filament/public/contact.css:167` | `padding-right` | safe to convert -> `padding-inline-end` |
| `public/css/filament/public/contact.css:170` | `background-position: right ...` | safe to convert only if asset can mirror; otherwise needs manual review |
| `public/css/filament/public/contact.css:289` | `left: -10000px !important` | needs manual review, visually-hidden/offscreen technique |
| `public/css/filament/public/contact.css:321,328` | `border-left` alert accents | safe to convert -> `border-inline-start` |
| `public/css/filament/public/contact.css:351` | `padding-left` | safe to convert -> `padding-inline-start` |
| `public/css/filament/public/policies.css:121,187,1095,1099,1211` | `border-left` | safe to convert -> `border-inline-start` |
| `public/css/filament/public/policies.css:551` | `padding-left` | safe to convert -> `padding-inline-start` |
| `public/css/filament/public/policies.css:684,740` | `right/left` positioned controls/anchors | needs manual review |
| `public/css/filament/public/policies.css:825` | `text-align: left` | safe to convert -> `text-align: start` |
| `public/css/filament/public/waiting-list.css:187` | `right: 0.9rem` close button | safe to convert -> `inset-inline-end: 0.9rem` |
| `public/css/filament/public/home.css:328` | `left: 18px` skip link | safe to convert -> `inset-inline-start: 18px` |
| `public/css/filament/public/home.css:464` | `text-align: left` | safe to convert -> `text-align: start` |
| `public/css/filament/public/home.css:466,1312,1326,2118,2125` | `border-left` / `border-left-color` | safe to convert -> `border-inline-start` / `border-inline-start-color` |
| `public/css/filament/public/home.css:481,576,643,899,916,928,940,966-967,983,987,991,995-996,1006,1029,1033,1037,1054,1064,1079,1089-1090,1098,1111-1112,1122-1123,1131,1142,1152,1165-1166,1174-1175,1206,1363,1368,1373,1379-1380,1386,1392,1402,2001,2058,2062,2066,2072,2079,2084,2091,2098-2099,2185-2187,2235-2237,2243-2245,2285,2365-2366` | public homepage decorative/fallback-room absolute coordinates | needs manual review; many are visual scene coordinates |
| `public/css/filament/public/home.css:571` | `margin-left: 0` | safe to convert -> `margin-inline-start: 0` |
| `public/css/filament/public/home.css:610,1833,1927,1948,2359` | `margin-right/left auto/0` | safe to convert -> logical `margin-inline-*` |
| `public/css/filament/public/home.css:1060,1148` | `translateX(-50%)` centering | needs manual review |
| `public/css/filament/public/home.css:1492` | `padding-left` | safe to convert -> `padding-inline-start` |
| `public/css/filament/public/home.css:2130` | `margin-right` | safe to convert -> `margin-inline-end` |
| `public/css/filament/shared/nationality-select.css:109,182,235` | `text-align: left` | safe to convert -> `text-align: start` |
| `public/css/filament/shared/nationality-select.css:151,216-217` | `left/right` dropdown inset | safe to convert -> `inset-inline-start/end` or `inset-inline: 0` |

Blade SVG coordinate hits:

- `resources/views/public/home.blade.php:222,224-230,246,251,256,261,264-268,281,286,291,296,299-303,316,321,326,331,334-338,351,356,361,366,369-373,412,415-416` are SVG path/circle coordinates. Classification: needs manual review, not logical CSS properties.

## 5. Navbar Toggle Placement

Current header/nav partial:

- File: `resources/views/partials/public-nav.blade.php`.
- Structure:
  - Line 1 skip link to `#main-content`.
  - Lines 3-8 header and logo link to `/home`.
  - Lines 10-15 desktop nav links.
  - Lines 17-21 desktop sign-in CTA.
  - Lines 23-36 hamburger button.
  - Lines 38-50 mobile nav menu.
  - Lines 53-75 noscript mobile fallback.
  - Line 77 loads `public/js/filament/public/public-nav.js`.
- Behavior from `public/js/filament/public/public-nav.js`:
  - Enhances `[data-public-nav]`.
  - Uses `(min-width: 1081px)` as desktop breakpoint.
  - Toggles `.is-menu-open`, `aria-expanded`, `aria-label`, and `hidden`.
  - Closes on outside pointer down, Escape, desktop breakpoint change, and mobile link clicks.
- CSS finding: `public/css/filament/public/home.css` contains nav placement rules. It includes `position: sticky` for `.tl-nav` in the shared public stylesheet and mobile menu positioning rules with directional coordinates.

Proposed EN/AR toggle insertion point:

- Desktop: insert after the desktop nav links block and before the desktop sign-in CTA; exact location after `resources/views/partials/public-nav.blade.php:15` and before line 17.
- Mobile: insert inside the mobile menu after `Contact Us` and before `Sign in`; exact location after `resources/views/partials/public-nav.blade.php:48` and before line 49.

Markup sketch only:

```blade
<a
    href="{{ $alternateLocaleUrl }}"
    class="tl-nav__locale-toggle"
    hreflang="{{ $alternateLocale }}"
    lang="{{ $alternateLocale }}"
    aria-label="{{ __('public/nav.switch_to_locale', ['locale' => $alternateLocaleLabel]) }}"
>
    {{ $alternateLocaleShortLabel }}
</a>
```

Behavior notes:

- Toggle must build the equivalent path in the other locale, preserving the current public page and fragment/query where applicable.
- It must not redirect all switches to Home.
- Examples after locale prefixes exist: `/en/about` -> `/ar/about`, `/ar/contact?x=1#form` -> `/en/contact?x=1#form`.
- Current `request()->is('home')`, `request()->is('about')`, etc. checks will need locale-aware matching after routes are prefixed.

## 6. Route Inventory

Current public routes from `routes/web.php`:

| Method | Path | Name | Handler |
| --- | --- | --- | --- |
| GET/HEAD | `/` | `home` | redirect to `/home` |
| GET/HEAD | `/home` | `public.home` | `PublicSite\HomeController` |
| GET/HEAD | `/about` | `about` | `Route::view('public.about')` |
| GET/HEAD | `/policies` | `policies` | `Route::view('public.policies')` |
| GET/HEAD | `/csrf-token` | `csrf-token` | `PublicSite\CsrfTokenController` |
| GET/HEAD | `/contact` | `contact.show` | `PublicSite\ContactController@show` |
| POST | `/contact` | `contact.store` | `PublicSite\ContactController@store` |
| POST | `/waiting-list` | `waiting-list.store` | `PublicSite\WaitingListController@store` |

Other public-adjacent/auth links referenced from public nav/footer/Home:

- `/login` linked in nav, footer, and final CTA.

References that need updating once a `{locale}` prefix is introduced:

- `routes/web.php:22` redirect target `/home`.
- `resources/views/partials/public-nav.blade.php:4,11-14,18,45-49` links and active-state checks.
- `resources/views/partials/public-footer.blade.php:5,10-14` links.
- `resources/views/public/home.blade.php:14,18,54` canonical/OG/schema Home URLs.
- `resources/views/public/home.blade.php:186,818,840,844` `/contact` and `/login` links.
- `resources/views/public/home.blade.php:190` `#features` same-page anchor should preserve locale path.
- `resources/views/public/home.blade.php:861,864` asset paths do not need locale prefixes, but must remain absolute/static.
- `resources/views/public/partials/waiting-list-section.blade.php:120` form action `route('waiting-list.store')`.
- `resources/views/public/partials/waiting-list-section.blade.php:126` CSRF token URL `route('csrf-token')`.
- `public/js/public-home.js:892` fallback `'/csrf-token'`.
- `app/Http/Controllers/PublicSite/WaitingListController.php:63,76` redirects to `route('public.home').'#waiting-list'`.
- `app/Providers/WaitingListServiceProvider.php:44` rate-limit redirect to `route('public.home').'#waiting-list'`.
- `resources/views/public/about.blade.php:60-61,258-259`, `resources/views/public/contact.blade.php:253`, and `resources/views/public/policies.blade.php:86,247-248` public links outside Home.
- `resources/views/public/about.blade.php:19,25`, `resources/views/public/contact.blade.php:13,19`, `resources/views/public/policies.blade.php:18,24` canonical/OG URLs for public pages.
- `public/sitemap.xml:4,9,14,19` static public URLs.

## 7. Font-Loading Pattern

Home Manrope setup:

- `resources/views/public/home.blade.php:29-30` preloads `{{ asset('fonts/manrope/manrope-latin-wght-normal.woff2') }}` with `as="font"`, `type="font/woff2"`, and `crossorigin`.
- `public/css/filament/public/home.css:4-11` declares:

```css
@font-face {
    font-family: 'Manrope';
    font-style: normal;
    font-weight: 200 800;
    font-display: swap;
    src: url('/fonts/manrope/manrope-latin-wght-normal.woff2') format('woff2');
}
```

- Font file path: `public/fonts/manrope/manrope-latin-wght-normal.woff2`.
- Format: `woff2`.
- Weight range: `200 800`.
- Display: `swap`.
- Used as the shared public font through `home.css`; `public-home.css` comments note the older Inter import is intentionally removed.

Inter setup present in repo:

- `public/fonts/filament/filament/inter/index.css` contains minified `@font-face` declarations for `font-family: Inter Variable`.
- Inter weight range: `100 900`.
- Inter style: normal.
- Inter display: swap.
- Inter format: `woff2-variations`.
- Current referenced files in `index.css`:
  - `inter-cyrillic-ext-wght-normal-IYF56FF6.woff2`
  - `inter-cyrillic-wght-normal-JEOLYBOO.woff2`
  - `inter-greek-ext-wght-normal-EOVOK2B5.woff2`
  - `inter-greek-wght-normal-IRE366VL.woff2`
  - `inter-vietnamese-wght-normal-CE5GGD3W.woff2`
  - `inter-latin-ext-wght-normal-HA22NDSG.woff2`
  - `inter-latin-wght-normal-NRMW37G5.woff2`
- Additional Inter WOFF2 files exist in the same folder but are not referenced by the current `index.css`.

Arabic font assets already present:

- `public/fonts/amiri/Amiri-Regular.ttf`
- `public/fonts/amiri/Amiri-Bold.ttf`

## 8. Numeric Content Inventory

Home/partials numeric content that will later need Arabic-Indic digit conversion:

- `resources/views/public/home.blade.php:58` `inLanguage: "en"` is not numeric but locale-bound.
- `resources/views/public/home.blade.php:99` `2000` millisecond fallback, not rendered.
- `resources/views/public/home.blade.php:160-161` image dimensions `1672`, `941`, not user-facing.
- `resources/views/public/home.blade.php:204-205` image dimensions `1672`, `941`, not user-facing.
- `resources/views/public/home.blade.php:230` SVG duration `3.2s`, not text but visible motion timing.
- `resources/views/public/home.blade.php:496` `data-feature-count="{{ count($homeFeatures) }}"`, machine-facing.
- `resources/views/public/home.blade.php:561-562` image dimensions `895`, `560`, not user-facing.
- `resources/views/public/home.blade.php:755-760` carousel duplication/star loop `[1, 2]`, `5 out of 5 stars`, and loop `0..4`; aria label is user-facing.
- `resources/views/public/home.blade.php:793,801,809` step badges `1`, `2`, `3`; user-facing.
- `resources/views/public/partials/waiting-list-section.blade.php:3-5` limits `120`, `30`, `254`; not directly rendered but used in validation/data attributes.
- `resources/views/public/partials/waiting-list-section.blade.php:14-15` success headline may include a name, no numeric unless name contains digits.
- `resources/views/public/partials/waiting-list-section.blade.php:37,89,105` `September 1, 2026`; user-facing.
- `resources/views/public/partials/waiting-list-section.blade.php:50` `Sep 1`; user-facing.
- `resources/views/public/partials/waiting-list-section.blade.php:123-126` max values in data attributes `120`, `30`, `254`; machine-facing but drive JS messages.
- `resources/views/public/partials/waiting-list-section.blade.php:142,143,183` `minlength="2"`, max lengths; browser validation/machine-facing.
- `resources/views/public/partials/waiting-list-section.blade.php:163` placeholder `+961 70 123 456`; user-facing.
- `resources/views/components/phone-country-input-static.blade.php:6` default placeholder `81 234 567`; user-facing when default prop is used.
- `resources/views/components/phone-country-input-static.blade.php:43,75` dial codes `+{{ dial }}`; user-facing.
- `resources/views/components/phone-country-input-static.blade.php:90` local phone maxlength `8`/`12`; machine-facing.
- `resources/views/partials/public-subscription-plans.blade.php:3,5,40-46` periods/default months `1`, `12`, labels like `1 mo`, `{{ $months }} mo`; user-facing in billing toggle.
- `resources/views/partials/public-subscription-plans.blade.php:80` `1 month` / `{{ $defaultMonths }} months`; user-facing.
- `resources/views/partials/public-subscription-plans.blade.php:85-93` plan price labels/supporting labels; user-facing, dynamic.
- `resources/views/partials/public-subscription-plans.blade.php:128` `Up to {{ number_format((int) $plan['max_patients']) }} patients · {{ $plan['max_storage_label'] }} storage`; user-facing.
- `resources/views/partials/public-footer.blade.php:19` default phone display `+961 81 995 013`; user-facing.
- `resources/views/partials/public-footer.blade.php:35` `{{ date('Y') }}`; user-facing copyright year.
- `public/js/public-home.js:224-225` `1 month` / `months`; user-facing JS-rendered text.
- `public/js/public-home.js:263-264` plan unavailable text includes selected month count; user-facing JS-rendered text.
- `public/js/public-home.js:287` `/ month`; user-facing JS-rendered text.
- `public/js/public-home.js:889-893` max values/default route, machine-facing but drive validation messages.
- `public/js/public-home.js:1004,1044` `September 1, 2026`; user-facing JS-rendered text.
- `public/js/public-home.js:1151` name max interpolation; user-facing JS-rendered validation.
- `public/js/shared/flag-searchable-select.js:258,393` `7 or 8 digits`; user-facing JS-rendered validation.

## 9. JS/Alpine Hardcoded Strings

These user-facing strings live in JS/Alpine paths and need a data/payload i18n path rather than direct Blade `__()` calls:

| File:line | Raw string |
| --- | --- |
| `public/js/filament/public/public-nav.js:14` | `Close navigation` |
| `public/js/filament/public/public-nav.js:14` | `Open navigation` |
| `public/js/public-home.js:224-225` | `1 month` / `months` |
| `public/js/public-home.js:256` | `Contact us` |
| `public/js/public-home.js:262` | `Not offered` |
| `public/js/public-home.js:263-264` | `This plan is not available for ... .` |
| `public/js/public-home.js:287` | `/ month` |
| `public/js/public-home.js:306` | `Active discount` |
| `public/js/public-home.js:893` | `Join waiting list` fallback submit label |
| `public/js/public-home.js:994` | `Close confirmation` |
| `public/js/public-home.js:996` | `Close confirmation` |
| `public/js/public-home.js:1002` | `Waitlist confirmed` |
| `public/js/public-home.js:1004` | `We'll message you soon so you're ready to start using TheraLink from September 1, 2026.` |
| `public/js/public-home.js:1005` | `Got it` |
| `public/js/public-home.js:1038-1040` | `You're on the list, {firstName}.` / `You're on the list.` |
| `public/js/public-home.js:1044` | `We'll message you soon so you're ready to start using TheraLink from September 1, 2026.` |
| `public/js/public-home.js:1063` | `Submitting…` |
| `public/js/public-home.js:1148` | `Enter your full name.` |
| `public/js/public-home.js:1151` | `Full name must be at most {nameMax} characters.` |
| `public/js/public-home.js:1158` | `Enter your phone number.` |
| `public/js/public-home.js:1161` | `Enter a phone number using normal international phone formatting.` |
| `public/js/public-home.js:1168` | `Enter a valid email address, or leave it blank.` |
| `public/js/public-home.js:1248` | `Your form session expired. Please try again.` |
| `public/js/public-home.js:1254,1260` | `We could not save your details right now. Please try again in a moment.` |
| `public/js/shared/flag-searchable-select.js:67` | `Select` fallback |
| `public/js/shared/flag-searchable-select.js:258` | `Lebanese numbers need 7 or 8 digits.` |
| `public/js/shared/flag-searchable-select.js:393` | `Lebanese numbers need 7 or 8 digits.` |

STOP GATE: End of Phase 1 recon. No lang files, CSS, routes, middleware, or navbar markup were created or changed. Awaiting Najdi's explicit sign-off before implementation.
