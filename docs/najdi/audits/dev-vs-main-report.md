# dev vs main: what is in dev and not yet in main

Date: 2026-11-01
Compared: `main` at `5cc6abfb` and `dev` at `96d9fbd2` (both match `origin`).

## Summary

- `main..dev` holds 16 commits: 13 normal commits and 3 merges.
- 4 of the 13 commits are the WhatsApp Meta work. They are listed at the end.
- The other 9 commits group into 6 features, 3 bug fixes, and some docs-only and deploy changes.
- None of the non-Meta work adds a migration, a config file, or an env key.
- No file is changed by both the Meta work and the non-Meta work.
- dev merges into main cleanly. A test merge gave no conflicts.
- main has 4 commits that dev does not: the PR #6 and #7 merges and two copies of "ci: drop unsupported compose run --no-build on staging deploy". dev already has the same fix as `c20a2665`, so nothing is lost.

## Features (non-Meta)

### 1. Patient files in one place (global documents modal)

Commit: `444f1b06` (2026-10-19)

- **What it does:** On a patient's profile, the therapist gets a "Global documents" button. It opens one window with all of that patient's files, grouped into General plus one group per case. From there the therapist can upload into General or into an open case, and download or delete files. Closed cases are read-only.
- **Touches:** Physio panel, patient profile.
- **Migrations:** none. It uses the existing patient document and case document tables.
- **Env/config:** none. It uses the existing R2 storage disk.
- **Tests:** 1 new test file, 5 tests (`PatientGlobalDocumentsModalTest`).
- **Status:** finished. No TODOs or disabled code. The design notes are in `docs/[09] Sweid/`.
- **Risk:** medium. It is new code that uploads and deletes patient files. Ownership checks are present (patient ownership, case belongs to this therapist, and the uploader for general files), but the tests do not try another therapist's patient or document ids.

### 2. Daily briefing opens like the case AI brief

Commit: `cb05033b` (2026-10-24)

- **What it does:** The briefing shown to the therapist after login now opens its sheet first and then loads the data, the same way the case AI brief works. Before, it loaded everything on page load. The look was also redone to match the AI brief.
- **Touches:** Physio panel, the briefing sheet on the dashboard and header.
- **Migrations:** none.
- **Env/config:** none.
- **Tests:** 6 existing tests in `DailyBriefingTest` were updated. 2 tests in `PhysioAnalyticsPlanGatingTest` were updated for the new `loadForOpen` method.
- **Status:** finished.
- **Risk:** low. The change is in the timing of the open and the UI only. It also makes login lighter because nothing is prefetched.

### 3. Finance categories moved to Settings

Commit: `cb05033b` (2026-10-24)

- **What it does:** Income and expense categories are now managed under Physio Settings > Categories instead of inside the Income Statement page. The Income Statement links to the new tab. The Income Statement page itself also got a UI clean-up (quick entry card, layout).
- **Touches:** Physio panel, Settings and Finance > Income Statement.
- **Migrations:** none.
- **Env/config:** none.
- **Tests:** 1 new file with 5 tests (`PhysioSettingsCategoriesTest`). 3 category tests were moved out of `IncomeStatementPageTest`, which went from 14 to 11 tests. The cross-tenant security tests now target the new tab.
- **Status:** finished.
- **Risk:** low to medium. Moving a screen that therapists use often will surprise people who look for categories in the old place. The data and logic are the same.

### 4. Template responses: picker, paging and charts

Commits: `cb05033b` (2026-10-24), `6a3792d5` (2026-10-24)

- **What it does:** On a published template's Responses tab, the therapist can choose whose submission to view, step through submissions with arrows, and view one question at a time. The overview shows a chart per question, with the chart type chosen from the question type.
- **Touches:** Physio panel, template editor (Responses tab).
- **Migrations:** none.
- **Env/config:** none. It uses the Chart.js component that main already has, plus a new local script `public/js/filament/physio/template-responses-charts.js`.
- **Tests:** 5 feature tests in `EditTemplateResponsesTest` and 2 unit tests in `TemplateResponseServiceTest`, all updated. 1 browser smoke test was adjusted.
- **Status:** finished. Note: these template tests skip themselves while `TemplateManagementHold::active()` returns true. It returns false today, so they run.
- **Risk:** low to medium. Most of the change is UI and JS. The picker is capped at 200 submissions, so a template with more than 200 responses will not show the older ones in the picker.

### 5. Subscription page tabs

Commit: `2f05933d` (2026-10-19)

- **What it does:** The therapist's Subscription page is split into two tabs, "Plan" and "Subscription history". The spacing was also cleaned up.
- **Touches:** Physio panel, Subscription page.
- **Migrations:** none.
- **Env/config:** none.
- **Tests:** none added. The existing subscription tests are unchanged.
- **Status:** finished. The change is Blade and CSS only.
- **Risk:** low. The change is visual and has no backend effect.

### 6. Exercises page style tweak

Commit: `b045fa82` (2026-10-19)

- **What it does:** A one-line CSS change on the Physio exercises page.
- **Touches:** Physio panel, Exercises.
- **Migrations, env, tests:** none.
- **Status:** finished.
- **Risk:** low.

### Deploy and docs-only changes

- **Pull fresh PHP base images on deploy** (`b018f888`, `e850ab7f`): adds `pull: true` to the Docker build in `deploy-staging.yml` and `deploy.yml`, so builds pick up PHP 8.4.27 or later and not a cached vulnerable layer (CVE-2026-109618 / CVE-2026-109619). The notes are in `docs/[11] Deployment/php-8.4.27-security-patch.md`. Risk: low. Builds get a little slower and stay secure.
- **Stop tracking production database dumps** (`347869bf` on dev, `37e2ee2b` on the Meta branch; the content is the same): removes `theralink-prod-20260926-184725.sql` and `theralink-prod-20260926-185045.json` from the repo and adds them to `.gitignore`. **These dumps are still tracked on main today and are still in git history on every branch.** Merging this into main removes them from the current files only. Removing them from history needs a separate rewrite. Risk: low to merge. Leaving main as it is carries a high risk, because production data is sitting in the repo.
- **Docs only:** the UI and user-flow reference (`docs/[01] Checkpoints/ui-user-flow-reference/`, 15 files), the updated performance audit report, the coloring docs moved to the Done folder, and a QA note for the income statement. These have no runtime effect.

## Bug fixes

- `7493ae97` Fix CI AppointmentClock zone assertion: the unit test expected `US/Eastern`, which newer tzdata on GitHub runners no longer loads. It now expects `America/New_York`. This was why the Unit job failed on the 2026-10-25 dev pushes.
- `e850ab7f` (test part): after the categories move in feature 3, `CrossTenantIdorProtectionTest` and `IncomeStatementPageTest` still called category methods on the Income Statement page. They now target the Settings categories tab.
- `cb05033b` (test part): the browser test login helper (`tests/Browser/Support/AuthBrowser.php`) and two browser smoke tests were updated to match the new UI.

All three fix tests only. No production bug fix is in this set.

## Dependencies with the Meta work

- **In code:** none found. No file is changed by both. The Meta work does not call the global documents, briefing, categories, template responses or subscription code, and none of these call the Meta code.
- **In branch history:** the Meta branch was cut from dev at `7493ae97`, so it contains all of the non-Meta work underneath it. Merging `dev` into main ships everything, Meta included. To ship only the non-Meta work, merge `347869bf` into main. It holds all of the non-Meta work plus the dump removal and no Meta code. (`7493ae97` is the same minus the dump removal.)
- **Shared file, separate edits:** both sides change `.gitignore` the same way for the dumps. This merges without conflict.

## WhatsApp Meta work (listed separately)

| Commit | Date | What |
|---|---|---|
| `d9255c94` | 2026-10-31 | Meta WhatsApp Cloud API: templates, webhook, map and contact links for appointments, one log for outbound messages. The default provider stays `twilio`. |
| `37e2ee2b` | 2026-11-01 | Stop tracking production dumps (the same change as `347869bf`, not Meta code) |
| `2622fa49` | 2026-11-01 | Template checks, test-phone allowlist, parameters that are safe for right-to-left text |
| `e512df8a` | 2026-11-01 | Sending safety layer: shared send budget, deferral and backoff, recipient window, quality alerts |
| `b9b33600`, `96d9fbd2` | 2026-11-01 | Merges of the above into dev |

- **Migrations (4):**
  - `2026_10_31_000002_create_appointment_link_codes_table`: new table, adds only.
  - `2026_11_01_000001_add_meta_columns_to_outbound_messages_table`: adds columns, and existing rows get `provider = twilio`. It also changes the existing column `provider_sid` to nullable. Existing data is kept, but the existing schema changes.
  - `2026_11_02_000001_add_recipient_hash_to_outbound_messages_table`: adds a column and an index. On a large `outbound_messages` table, the index build takes time.
  - `2026_11_02_000002_add_whatsapp_account_state_to_admin_settings_table`: adds nullable columns only.
- **New config files:** `config/appointment_links.php`, `config/whatsapp.php`, and new entries in `config/services.php`.
- **New env keys:** `WHATSAPP_PROVIDER` (default `twilio`), `WHATSAPP_TEST_PHONES`, `META_WA_ACCESS_TOKEN`, `META_WA_PHONE_NUMBER_ID`, `META_WA_WABA_ID`, `META_WA_API_VERSION`, `META_WA_VERIFY_TOKEN`, `META_APP_SECRET`.
- **Tests:** 21 new test files. CI passed on both Meta merges into dev.
- With `WHATSAPP_PROVIDER=twilio`, sending stays on Twilio. The migrations and the new public routes (webhook and appointment links) still ship as soon as the code is deployed.

## Recommendation

**Ready for main now:**

- Stop tracking production dumps. Do this first, then plan a history rewrite.
- Pull fresh PHP base images on deploy. This is a security fix.
- Subscription page tabs, the exercises tweak, and the docs.
- The daily briefing change and the template responses change. Both are UI-heavy, tested, and finished.
- Finance categories moved to Settings. It is ready, but tell therapists where categories went.

**Ready, with one check first:**

- Global documents modal. Add one or two tests where a therapist tries another therapist's patient id or document id, then ship it.

**Should wait:**

- The WhatsApp Meta work. It is the largest change (about 10,700 lines), alters `outbound_messages` in production, and needs the Meta env keys and webhook set up on the server. Ship it on its own after the items above are on main and staging has been tested with `WHATSAPP_PROVIDER=meta` and test phones.

**Way to do it:** merge `347869bf` into main for everything except Meta. Merge `dev` later, when Meta is ready.
