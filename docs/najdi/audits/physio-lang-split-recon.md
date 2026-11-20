# Physio lang split: recon

Read-only recon for splitting `lang/{en,ar}/physio.php` into part files behind a thin aggregator. Nothing has been changed except this file.

Measured on 2026-11-20 against the working tree. Both `physio.php` files had uncommitted changes then, so line numbers may shift by a few once those changes are committed. The key set will not.

## Summary

- **A `lang/en/physio/` subfolder breaks `npm run build`.** The exporter throws on any folder under a locale directory, and a test enforces this on purpose. The part files have to live somewhere else. The recommendation is `resources/lang-parts/{en,ar}/physio/`, which needs no build, Docker or test change. See §3 and §8.
- en and ar have the same 50 top-level keys in the same order, and the same 2,118 leaf keys. No key exists in only one locale.
- The proposed grouping has 11 part files per locale. The largest is 363 lines.
- One decision is needed from you: top-level key order (§8, Q1).

## 1. Top-level keys

Both files: UTF-8 without BOM, LF line endings, no comments between top-level blocks. Header: `<?php`, `declare(strict_types=1);`, then a docblock. The ar docblock has one extra line, "Arabic mirrors the English until the portals are translated.", which is why every ar range is one line later than en. `return [` is at en line 8 and ar line 9. `];` is the last line.

The blocks are consecutive, with no gaps. A range runs from the key line to the line before the next key.

| # | Key | en lines | ar lines | Count |
|---|-----|----------|----------|------:|
| 1 | analysis_page | 9–61 | 10–62 | 53 |
| 2 | appointments_page | 62–155 | 63–156 | 94 |
| 3 | dashboard_page | 156–204 | 157–205 | 49 |
| 4 | exercise_details | 205–261 | 206–262 | 57 |
| 5 | exercise_form | 262–268 | 263–269 | 7 |
| 6 | exercises | 269–336 | 270–337 | 68 |
| 7 | income_statement_page | 337–392 | 338–393 | 56 |
| 8 | patients | 393–482 | 394–483 | 90 |
| 9 | settings | 483–487 | 484–488 | 5 |
| 10 | subscription | 488–609 | 489–610 | 122 |
| 11 | template_editor_page | 610–639 | 611–640 | 30 |
| 12 | templates | 640–668 | 641–669 | 29 |
| 13 | patients_appointments_chain_page | 669–742 | 670–743 | 74 |
| 14 | patients_case_detail_page | 743–980 | 744–981 | 238 |
| 15 | patients_case_documents_page | 981–1025 | 982–1026 | 45 |
| 16 | patients_medical_history_page | 1026–1106 | 1027–1107 | 81 |
| 17 | health_profile_record | 1107–1144 | 1108–1145 | 38 |
| 18 | patient_global_files | 1145–1157 | 1146–1158 | 13 |
| 19 | patients_patient_cases_page | 1158–1162 | 1159–1163 | 5 |
| 20 | patients_patient_profile_page | 1163–1365 | 1164–1366 | 203 |
| 21 | patients_patient_record_nav | 1366–1374 | 1367–1375 | 9 |
| 22 | patients_patient_session_page | 1375–1378 | 1376–1379 | 4 |
| 23 | patients_subjective_info_page | 1379–1474 | 1380–1475 | 96 |
| 24 | settings_booking_tab | 1475–1520 | 1476–1521 | 46 |
| 25 | settings_categories_tab | 1521–1552 | 1522–1553 | 32 |
| 26 | settings_exercises_tab | 1553–1570 | 1554–1571 | 18 |
| 27 | settings_locations_panel | 1571–1607 | 1572–1608 | 37 |
| 28 | settings_practice_tab | 1608–1634 | 1609–1635 | 27 |
| 29 | settings_profile_tab | 1635–1670 | 1636–1671 | 36 |
| 30 | settings_reminders_tab | 1671–1683 | 1672–1684 | 13 |
| 31 | settings_security_tab | 1684–1709 | 1685–1710 | 26 |
| 32 | shell_physio_shell | 1710–1715 | 1711–1716 | 6 |
| 33 | shell_brief_usage_meter | 1716–1720 | 1717–1721 | 5 |
| 34 | shell_global_popups | 1721–1757 | 1722–1758 | 37 |
| 35 | appointment_status | 1758–1765 | 1759–1766 | 8 |
| 36 | appointment_detail | 1766–1795 | 1767–1796 | 30 |
| 37 | booking_strikes | 1796–1804 | 1797–1805 | 9 |
| 38 | case_export | 1805–1813 | 1806–1814 | 9 |
| 39 | practice_toasts | 1814–1837 | 1815–1838 | 24 |
| 40 | case_toasts | 1838–1861 | 1839–1862 | 24 |
| 41 | patient_record_toasts | 1862–1875 | 1863–1876 | 14 |
| 42 | case_brief_history | 1876–1897 | 1877–1898 | 22 |
| 43 | template_responses | 1898–1925 | 1899–1926 | 28 |
| 44 | reports_access | 1926–1930 | 1927–1931 | 5 |
| 45 | exercise_visibility | 1931–1954 | 1932–1955 | 24 |
| 46 | booking_block | 1955–1991 | 1956–1992 | 37 |
| 47 | analysis_charts | 1992–1997 | 1993–1998 | 6 |
| 48 | new_case_modal | 1998–2022 | 1999–2023 | 25 |
| 49 | case_session_panel | 2023–2206 | 2024–2207 | 184 |
| 50 | booking_fields | 2207–2227 | 2208–2228 | 21 |

**Locale differences:** none. Both locales have the same 50 top-level keys in the same order, and the same 2,118 leaf keys (flattened, no difference either way). `TranslationSourceGuardTest` already enforces this.

For information only: 1,307 of the 2,118 ar values are translated (they contain Arabic script and differ from en). The other 811 are English placeholders, which the ar header says is intended. 21 ar lines contain `|` plural strings with `{n}` or `[n,m]` ranges.

## 2. Proposed grouping

Each part file gets the same 3-line header the source has (`<?php`, blank line, `declare(strict_types=1);`) plus `return [` … `];`, so add about 6 lines to each body count. Blocks inside a part keep their original relative order.

| Part file | Top-level keys | Body lines |
|-----------|----------------|-----------:|
| `analytics.php` | analysis_page, income_statement_page, analysis_charts | 115 |
| `shell.php` | dashboard_page, shell_physio_shell, shell_brief_usage_meter, shell_global_popups, practice_toasts | 121 |
| `appointments.php` | appointments_page, patients_appointments_chain_page, appointment_status, appointment_detail, booking_block, booking_fields | 264 |
| `exercises.php` | exercise_details, exercise_form, exercises, exercise_visibility | 156 |
| `templates.php` | template_editor_page, templates, template_responses | 87 |
| `patients.php` | patients, patient_global_files, patients_patient_cases_page, patients_patient_profile_page, patients_patient_record_nav, patients_patient_session_page, booking_strikes, patient_record_toasts | 347 |
| `patient_health.php` | patients_medical_history_page, health_profile_record, patients_subjective_info_page, reports_access | 220 |
| `cases.php` | patients_case_detail_page, patients_case_documents_page, case_export, case_toasts, case_brief_history, new_case_modal | 363 |
| `sessions.php` | case_session_panel | 184 |
| `settings.php` | settings, settings_booking_tab, settings_categories_tab, settings_exercises_tab, settings_locations_panel, settings_practice_tab, settings_profile_tab, settings_reminders_tab, settings_security_tab | 240 |
| `subscription.php` | subscription | 122 |
| **Total** | 50 keys, each in exactly one file | 2,219 |

2,219 equals the body of `physio.php` (en lines 9–2227), so nothing is left over. All parts are under 400 lines.

Placement notes, based on where each key is used:
- `booking_strikes` is used by `BookingStrikesCard.tsx` and `patientProfile.ts`, which are on the patient profile, so it goes in `patients.php`.
- `reports_access` is used by `SubjectiveInfoPage.tsx` and `patientRecord.ts`, so it goes in `patient_health.php`.
- `practice_toasts` is used by the `templates.ts`, `patients.ts` and `income.ts` APIs. It is cross-cutting, so it goes in `shell.php`.
- `booking_block` and `booking_fields` are used by the calendar (`CalendarBookingFields.tsx`) and `PatientBookingModal.tsx`, so they go in `appointments.php`.
- Income is not a separate file because it is only 56 lines. It sits with analytics.
- Notifications is not a separate file because there are no notification keys in physio.

## 3. How `npm run i18n:build` works

- `package.json:9`: `"i18n:build": "php artisan i18n:export"`. `build` (line 7) runs it first.
- Command: `app/Console/Commands/I18nExportCommand.php`. It calls `TranslationJsonExporter::export(lang_path(), resource_path('js/generated/i18n'))`.
- Exporter: `app/Support/Localization/TranslationJsonExporter.php`.
  - Locales come from `glob(lang/*, GLOB_ONLYDIR)`, so every folder directly under `lang/` is treated as a locale.
  - For each locale, **`glob(lang/<locale>/*, GLOB_ONLYDIR)` throws `RuntimeException("Nested lang group folder [en/physio] is not exported. Move its keys into a top-level lang file.")`** for any subfolder.
  - Groups come from `glob(lang/<locale>/*.php)` (top-level files only). Both locales must have the same group set, or it throws "Lang groups differ".
  - Each group is loaded with Laravel's `FileLoader::load()`, which does a plain `require` of `lang/<locale>/<group>.php`. An aggregator that `require`s other files works.
  - The output is sorted with a recursive `ksort` and written to `resources/js/generated/i18n/<locale>/<group>.json`. The output folder is cleared first.
- `tests/Feature/I18n/I18nExportCommandTest.php:140` (`it refuses nested lang folders`) asserts the throw on purpose.

**So `lang/en/physio/` would fail** `npm run build`, the CI frontend job, the `Dockerfile.prod` frontend stage (line 82) and every export test. Other names inside `lang/` fail too: `lang/_parts/en/physio/` is treated as a locale `_parts` with a nested folder.

What does work without changes:
- **Folders outside `lang/`**, for example `resources/lang-parts/`. The exporter never looks there.
- **Hidden folders** such as `lang/en/.physio/`. PHP `glob('*')` skips dotfiles, which I checked. This gets around the nested-folder guard silently instead of respecting it, so it is not recommended.

Because the aggregator keeps the file name `physio.php`, the output stays `en/physio.json` and `ar/physio.json`, and no new generated files appear.

## 4. Laravel and anything else that lists `lang/`

- With the recommended layout, nothing new sits under `lang/`, so no `physio/<file>.<key>` addresses appear. If parts were placed in `lang/en/physio/`, Laravel would make them addressable as `physio/patients.x`, and the exporter would throw first.
- Things that scan `lang/`, all top-level `*.php` only, so all are unaffected by parts outside `lang/`:
  - `tests/Unit/Architecture/TranslationSourceGuardTest.php`: checks en/ar file and key parity with `glob(lang/<locale>/*.php)`, then `require` plus `Arr::dot`. Its `t('…')` key-existence check also `require`s `lang/<locale>/physio.php`. Both work through an aggregator.
  - `tests/Feature/I18n/I18nExportCommandTest.php:51`: `glob(lang_path('<locale>/*.php'))`.
  - `LanguageParityTest`, `HomeI18nTest` and `PublicPagesI18nTest` only touch the booking and public groups.
- There is no `lang:publish` step and no composer script that touches lang. CI (`.github/workflows/tests.yml`) reaches lang only through `npm run build`. The deploy workflows run `config:clear` and `view:clear` only.
- React: `resources/js/spa/lib/i18n/messages.ts:13` hard-codes the group list (including `physio`) for `import.meta.glob`. It is unchanged because the group name stays `physio`.

## 5. Existing split convention

None. `lang/` contains only `en/` and `ar/`, each with 19 flat files. No lang file uses `require`, `include` or `array_merge`. This would be the first aggregator, so the convention is set here.

## 6. Consumers of `physio.*` keys

| Type | Count | Notes |
|------|------:|-------|
| PHP `__()` / `trans()` | 1 | `PhysioCalendarController.php:275`, `physio.appointments_page.this_time_is_over_the_clinic_booking_capacity`. Other `'physio.…'` strings in `app/` are route or audit names, not translations. |
| Blade | 0 | There is no `resources/views`. |
| React `t('physio.…')` / `tChoice('physio.…')`, literal | 1,600 in 61 files | Full dotted key; `translator.ts` splits at the first dot into group `physio` and a path. |
| React template literals `` `physio.…${x}` `` | 41 in 30 files | For example `CaseOverviewTab.tsx`, `appointments.ts:279`, `sessionFormat.ts`. |
| Any `'physio.<key>'` string in TS/TSX | 1,697 in 85 files | Upper bound, including keys passed through helpers. |

Every consumer addresses `physio.<top_level_key>.…`. The split keeps the group name and every top-level key, so **no consumer changes**.

## 7. Caching and opcache

- Neither the Dockerfiles nor the deploy workflows run `config:cache`, `route:cache`, `view:cache` or `optimize`. The manual prod runbook (`docs/[11] Deployment/Deployment/process.md:79`) runs `php artisan optimize`. In Laravel that caches config, events, routes and views, **not translations**.
- Laravel has no translation cache. `FileLoader` `require`s the group file on first use in each process. There is no custom loader in `app/Providers`.
- Opcache (`docker/php/opcache.ini`, used in dev and prod): `validate_timestamps=1`, no preload, no file cache. Each part file is cached as its own script and revalidated by timestamp, so edits to a part file are picked up like edits to `physio.php` today.
- **The aggregator must use `require`, not `require_once`.** The translator can load the same group more than once in one process (tests, queue workers, the exporter). `require_once` would return `true` on the second load and break that locale.
- Docker: the prod frontend stage copies `lang` and `resources` (`Dockerfile.prod:61,63`), and the runtime stage does `COPY . .`. `.dockerignore` excludes only `resources/js/generated` under `resources`. `resources/lang-parts/` therefore reaches both stages. The dev container mounts the checkout.

## 8. Risks and open questions

**Q1. Top-level key order (needs your decision).** The 50 keys are interleaved by feature in the current file. For example, `settings` is #9 while `settings_*` are #24–31, and `appointments_page` is #2 while `appointment_detail` is #36. Merging 11 grouped parts in sequence cannot reproduce today's order. There are two ways to handle this:
- **(a) Recommended: accept that the order changes.** Nothing depends on it. The JSON export `ksort`s, so the generated output is identical either way. The guard tests compare key sets. The one PHP consumer reads one fixed key. The verification diff of sorted dumps stays empty, and I would also report the unsorted order change.
- (b) Keep the exact order. The aggregator merges the parts, then reorders using an explicit 50-key list. That is about 50 more lines, which repeat the key names and have to be kept up to date when keys are added. That partly defeats the purpose of the split.

**Q2. Folder name.** The recommendation is `resources/lang-parts/en/physio/*.php` and `resources/lang-parts/ar/physio/*.php`, with the same file names in both. The aggregator would use `require __DIR__.'/../../resources/lang-parts/en/physio/<part>.php'`, with `__DIR__` rather than `resource_path()` so that the unit-level guard test, which `require`s the file without booting the app, still works. Alternatives:
- `lang/en/.physio/`: no changes, but hidden, and it quietly gets around the exporter's nested-folder rule.
- `lang/en/physio/`: would need an exporter change and an edited test, which hard rule 4 rules out without your sign-off.

**Other risks**
- **Tailwind v4 automatic source scanning.** `@tailwindcss/vite` scans non-gitignored files, which currently includes `lang/`. Moving the strings to `resources/lang-parts/` keeps them scanned, because the `physio.css` `@source not` rules exclude only site, mail, print and renderer. Even so, if a translation string happens to match a utility class name, CSS output could change. In Phase 2 I will diff the built CSS before and after. A hidden folder could drop out of scanning, which is one more reason against it.
- **Placing ar parts by line offset.** The ar ranges are the en ranges plus 1. Each block will be cut by its key boundaries in each file, not by en line numbers, and checked with the resolved-array diff.
- **Docblocks.** Each aggregator keeps its existing docblock, including the ar "mirrors the English" line, plus one new comment line saying where the strings live.
- **Docs location for the layout note.** There is no README or CONTRIBUTING file. The only i18n docs are `docs/[09] Sweid/react-conversion/4-docker-build-deploy.md` (§ "Asset build needs PHP"), which is another author's plan folder. I would add the short section under `docs/najdi/` instead, for example `docs/najdi/translations.md`, unless you would rather extend the Sweid doc.
- **Phase 2 gate.** `lang/en/physio.php` and `lang/ar/physio.php` are still uncommitted. Phase 2 will not start until they are committed.
