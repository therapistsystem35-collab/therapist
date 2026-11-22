# FX3: page fixes

## Files changed
- pages/admin/Leads.tsx: new `mobile` render (name, source and Ltr contact in meta, stage badge plus overdue badge in `status`, row opens the lead drawer; AdminCheckbox beside the row for bulk select). Desktop inline editors untouched.
- pages/admin/Dashboard.tsx: Needs attention uses `Grid columns={2} gap="3"` (one column below 640px) instead of StatGrid auto, so badges and helper copy are not clipped.
- pages/admin/Therapists.tsx: "Add therapist" moved from the filter row to PageHeader `actions` (primary). Mobile row now also shows email and phone in Ltr.
- pages/admin/Admins.tsx: mobile row now shows Created (was missing from the phone list).
- pages/admin/BlogPosts.tsx: mobile row now shows thumbnail, Published and Updated dates (were missing).
- pages/admin/ContactSubmissions.tsx: stat label uses new key.
- pages/shared/exercises/ExercisesPage.tsx (admin-only file; Physio has its own page): header menu and Add exercise sit in one `Cluster`; the four chip styles become two: StatusBadge for state, neutral Badge for Default/Custom, body area, difficulty and muscle.
- pages/shared/templates/TemplatesPage.tsx (`TemplateLibrary` is the admin library only; Physio uses its own): `gridClass(count)` picks columns from the card count.
- lang/en/admin.php and lang/ar/admin.php: `contact_submissions.submissions_stat` = "Submissions", `leads.select_lead` = "Select :name".

## Parity
Data inventory unchanged. Patients mobile already complete (case and account badges, Ltr phone and email); no change. Lead status, follow-up and notes stay editable through the drawer Edit button (full form); desktop inline selects unchanged.

## Relabels
- Contact submissions stat: "submissions" to "Submissions". The old key stays for the pager label ("of 18 submissions").

## Needs from FX1
- The Therapists, Admins, Blog posts, Patients and Leads `mobile` renders only show below 1024 once DataTable `mobileBelow` is `lg` for the admin appearance. I did not set `mobileBelow` per page.
- Leads mobile: the bulk-select checkbox is in the row `actions` slot, so it is 44px only if the shared checkbox hit area applies.
- Dashboard stat label still uses `truncate` inside StatCard (single column avoids the clip).

## Checks
- `tsc --noEmit`: no errors in my files (pre-existing errors in physio/exercises.ts, booking/mobile.test.ts, LocationFormModal.tsx).
- vitest: 7 admin page tests, pages/shared, Physio exercises: 14 files, 147 tests pass. Wider run of pages/physio showed 9 failures in physio Appointments, IncomeStatement and Patients tests, none in files I touched.
- php -l both lang files OK; i18n:export OK.
- Guard filter: still 5 failed / 3 passed (same as before my work); my files add no new violations (remaining entries on TemplatesPage `@container`/`contents` are in the Physio half, pre-existing).
