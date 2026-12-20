# React full flow: Phase A1 recon (bugs)

Branch `work/from-play` @ `0f9f58ceb`. This is read-only recon. **Nothing was edited.** Four read-only agents ran in parallel, and I checked each root cause line myself.

## Summary and what I'll do in A2

| # | Bug | Real production bug? | Touches | Plan |
|---|---|---|---|---|
| 1 | Physio Appointments crashes in Arabic (React #185) | **Yes.** Every Arabic Physio user opening Appointments | Frontend only (`Calendar.tsx`) | **Fix in A2**, test first |
| 2 | "WhatsApp reminders" Physio sidebar item is English in Arabic | **Yes**, a cosmetic one | Frontend map plus `lang-parts` keys | **Fix in A2**, test first |
| 3 | Arabic 404 is English with no `dir` | **No. It is on purpose, to match production** (code, lang file and tests all say so) | Frontend, lang, tests. No backend: the cookie is honoured (§3.1) | **Not fixed.** It needs your decision, see §3 |
| 4.1 | `PhysioAssignedTemplatesTest` 500 | No. The test sends a list to a single `select` field. There is a backend gap: a 500 instead of a 422 for hand-made API calls | Test, or backend hardening | **Needs your OK** (test change, or backend) |
| 4.2 | `PhysioSessionExercisesTest` ×2 | No. The factory is missing and the exercises belong to another therapist | New factory plus test fixture | **Needs your OK** |
| 4.3 | `PhysioSettingsTest` | No. It mocks a `final` class | Test | **Needs your OK** |
| 4.4 | `LoginSpaTest` | No. The cached setting is never forgotten, and the expected text is wrong | Test | **Needs your OK** |

## 1. Physio Appointments crashes in Arabic (React #185)

**Reproduce:** sign in as a therapist, switch the UI to Arabic and open `/physio-dashboard/appointments`. The page throws "Maximum update depth exceeded". Batch 0 recorded it on all 16 Arabic default shots.

**Root cause:** `resources/js/spa/components/common/canvas/calendar/Calendar.tsx`
- `:96`: `fullCalendarArabic = () => (getActiveNumerals() === 'latn' ? { ...arLocale, code: intlLocale('ar') } : arLocale)`. Physio uses Latin digits, so the function builds a **new object on every call**.
- `:105`: `locale: arabic ? fullCalendarArabic() : 'en'` inside `calendarDefaults()`.
- `:139`: `calendarDefaults()` runs on every render. `:180` spreads it into `<FullCalendar>`.
- `@fullcalendar/react` calls `resetOptions(props)` in `componentDidUpdate`, and the options are compared by identity. A new `locale` object rebuilds the date environment, so `datesSet` fires again.
- `pages/physio/AppointmentsPage.tsx:394-398`: `datesSet` calls `setPeriod({...})` with a new object each time, so the page renders again, and the loop runs until React throws #185.
- **Why only Arabic Physio:** English passes the string `'en'`. Other Arabic panels pass the module constant `arLocale`.
- The FullCalendar step (`resetOptions` → `datesSet`) is inferred from its option diffing. The A2 test will prove it.

**Smallest fix:** build the `ar-u-nu-latn` locale object once and reuse it (module-level cache in `Calendar.tsx`). Optional second guard: `setPeriod` keeps the old state when the view, start and end are unchanged.

**What else it touches:** `Calendar` is used by `pages/physio/AppointmentsPage.tsx` and the dev-only `pages/_dev/ComponentsShowcase.tsx`. The showcase has no state-setting `datesSet`, so it doesn't loop. No other page uses the calendar or its hooks.

**Test that would have caught it:** in `Calendar.test.tsx`, set the language to Arabic with `latn` digits, call `calendarDefaults()` twice and expect the same `locale` object (code `ar-u-nu-latn`). Then render `<Calendar>` in Arabic with a `datesSet` that sets state, and expect no throw and a small number of `datesSet` calls.

## 2. "WhatsApp reminders" is English in the Arabic Physio sidebar

**Reproduce:** therapist, Arabic, any Physio page. The Account group shows "WhatsApp reminders". The collapsed-rail tooltip, the mobile "More" sheet and the search results show it too.

**Root cause:**
- `app/Core/Spa/SpaShellBuilder.php:326` sends the literal `'WhatsApp reminders'`. Every Physio label is a literal there, and the client translates them by path.
- `resources/js/spa/lib/shell/localizeShell.ts:12-23` `ITEM_KEYS` has no `'/reminders'` entry, so `translate()` returns the English label.
- `resources/lang-parts/{en,ar}/physio/shell.php` `shell_nav` has no `reminders` key.
- The translator returns the key itself when a line is missing (`lib/i18n/translator.ts:145-148`), so the map entry and the key must be added together.

**Every nav item, every portal:**
- **Physio:** 10 of 11 items are translated. Only `reminders` is missing. The group labels are translated.
- **Patient:** all 3 items (Home, Notifications, Profile) and the phone bar "العلاج" are translated, via `shells/patient/nav.ts`.
- **Admin:** English in Arabic **by decision** (admin phase 2 D2: mirror English in `ar`). 11 labels use mirrored `admin.shell.nav.*` keys, the rest are server literals. The group labels are raw English. No change.
- **Booking:** no nav list.

**Smallest fix:** add `'/reminders': 'reminders'` to `ITEM_KEYS`, plus `'reminders' => 'WhatsApp reminders'` (en) and `'reminders' => 'تذكيرات واتساب'` (ar) in `shell_nav`. Then rerun `i18n:export`. The Arabic is the reminders page title (`lang-parts/ar/physio/reminders.php:9`), and `settings.php:437` and `marketing.php:55` use the same text.

**Related, left alone:** when the item is plan-locked, the lock chip (`"<Plan> plan"`/"Locked", built in `SpaShellBuilder.php:363-370`) and the dialog title and body (`PhysioFeatureLock.php:78-85`) are English. That copy comes from the backend, which is frozen. Open item.

**Why existing tests missed it:**
- `I18nExportCommandTest` compares en and ar keys, and this key exists in neither.
- `TranslationSourceGuardTest` only matches literal `t('…')`. `localizeShell` uses a template literal.
- `localizeShell.test.ts` asserts that unknown labels stay English.

**Test that would have caught it:** a new Vitest test that feeds `localizeShell` the 11 real Physio paths and labels with the real Arabic catalog, and asserts that no item keeps its English label.

## 3. Arabic 404: English with no `dir` (on purpose)

**How it works today:**
- An unknown URL goes `bootstrap/app.php:121-125` → `app/Http/Errors/ErrorPageResponder.php:62-66` → `SitePage::make('errors.404', …)`, a live render. The locale comes from `app()->getLocale()` (`SitePage.php:218-221`).
- When the renderer is down, the fallback is the prerendered `public/build/errors/404.html` (`SitePage.php:125-129`). It is always English, because `resources/js/renderer/prerender.ts:89-90` hard-codes `en`/`ltr`.
- `resources/js/renderer/registry/errors.ts:23`: `document: { htmlDir: false }`, so the 404 never gets `dir`.
- **The copy is English on purpose.**
  - `lang/ar/errors.php:72`: "Production's 404 is English even on /ar/ URLs, so lang/ar holds the" English text.
  - `NotFoundPage.tsx:20` says the same.
  - `tests/Feature/Errors/ErrorPagesBuildTest.php:38-54` asserts `lang="en"` and no ` dir=`.
- **Possible second cause:** an unknown URL matches no route, so the `web` middleware group, which holds the cookie decryption and `ApplyLocaleFromCookie`, may not run. In that case `lang` is `en` even with the Arabic cookie. This will be checked at runtime when the screenshots are taken.

**What an Arabic 404 would need:**
1. About 20 real Arabic strings in `lang/ar/errors.php` `not_found.*`. They are English copies today. Keep the hand-filled Latin `:count`/`:seconds`.
2. Drop `htmlDir: false` (`errors.ts:23`). Optionally make the prerender write a `404.ar.html` too.
3. Change these physical CSS properties in `resources/js/spa/styles/site/not-found.css` to direction-neutral ones (start/end instead of left/right):
   - `.nf-card` padding `40px 48px 40px 40px` (`:109-119`) → `padding-inline`.
   - `.nf-game__tip-icon` `margin-right` (`:471`) → `margin-inline-end`.
   - `.nf-stretch__toggle` `margin-left: -6px` (`:653`) and the mobile `margin-left: 0` (`:1420`) → `margin-inline-start`.
   - `.nf-stretch__panel` `text-align: left` (`:676`) → `start`.
   - `.nf-card` and `.nf-stretch__stage` are grids, so they mirror by themselves. The SVG spine, the tray and the stretch figure do not mirror (correct, they are drawings). The Arabic step text must match the drawn side.
4. Backend, which is frozen. It is only needed if unknown URLs don't see the cookie:
   - set the locale in `ErrorPageResponder`;
   - pick a static Arabic file in `SitePage.php:126`.
5. Tests that lock in today's behaviour and would change: `ErrorPagesBuildTest.php:38-54` and `resources/js/renderer/prerender.test.ts:65`.

**Other error pages:**
- 400-429 (except 404) already follow the locale and `dir`.
- The prerendered 500/502/503 are English, and nginx serves them when PHP is down. nginx can't read the cookie, so Arabic there would be an infra change.

**Arabic preview screenshots (390/768/1024/1440):** to be added once the renderer is free after Phase 0 (§3.1).

### 3.1 Arabic 404 preview (runtime)
The shots are in `docs/najdi/audits/react-css-to-tailwind-screens/phase-a-404-preview/` (git-excluded). There are three sets at 390, 768, 1024 and 1440 px, plus the stretch panel open at 390 and 1440:
- `404__en__*`: the page as it is today.
- `404__ar-cookie__*`: the same unknown URL requested with the Arabic `tl_locale` cookie.
- `404__ar-injected__*`: `lang="ar" dir="rtl"` set on `<html>` before the shot.

**What the server sends:** with the Arabic cookie, an unknown URL returns 404 with `<html lang="ar" data-portal="site">`. There is no `dir`, and the body is all English ("This page pulled a muscle."). So the cookie is honoured on unknown URLs, and the "possible second cause" above is ruled out. **No backend change is needed for the locale.** Only the copy (on purpose) and `dir` are missing.

**With `dir="rtl"`:**
- No horizontal overflow at any width (`scrollWidth == clientWidth`).
- The 390 layout stacks correctly, and the stretch panel opens without overflow.

| Predicted problem | Result |
|---|---|
| `.nf-card` asymmetric padding doesn't flip | **Confirmed.** At 768 px it is 32 px left and 36 px right, the same in RTL. At 390 px it is symmetric, so no issue there |
| `.nf-game__tip-icon` `margin-right: 2px` | **Confirmed.** In RTL the gap is on the wrong side, and the icon looks glued to the text |
| `.nf-stretch__toggle` `margin-left: -6px` | **Confirmed** at 768 px and up. At 390 px it's 0, no issue |
| `.nf-stretch__panel` `text-align: left` | **Confirmed.** "Neck stretch", "Tilt right" and the instructions stay left-aligned in an RTL card |
| Card and stretch-stage grids | **Not a problem.** They mirror by themselves |
| SVG spine, tray and figure | **Not a problem.** They correctly don't mirror |

**Extra problems** from English copy under RTL. They go away with real Arabic strings:
- Sentence-final full stops jump to the start of the line (".This page pulled a muscle").
- "0 of 6 in place" renders as "of 6 in place 0". The counter needs a `<bdi>` or LTR wrapper even with Arabic copy, because the digits are Latin.

**Decision for you:** keep production parity (English), or ship an Arabic 404. If you want it in Arabic, I need the OK to change `ErrorPagesBuildTest` and, if needed, the backend locale step.

## 4. The 5 Pest Feature failures (diagnosis only)

All five are **test problems**. No real user hits them through the SPA today.

### 4.1 `PhysioAssignedTemplatesTest`: 500 "Array to string conversion"
- **Test:** `tests/Feature/Api/PhysioAssignedTemplatesTest.php:201-214`, "rejects a nested answer with 422 and still saves a flat multiselect array". Line 213 sends `['Left']` to the fixture field `optional`, which is `type => 'select'` (`:40-43`), not a multiselect.
- **Path:** `PhysioAssignedTemplateController::save` → `AssignTemplateRules::fillRules()` (`:32-38` accepts a flat list for any field type) → `FillAssignedTemplateAction:44-46` → `SurveyJsTemplateMapper::serializeSurveyValue`. Only Multiselect (`:596`) and Grid (`:600`) handle arrays. Everything else reaches `:620` `return (string) $raw;`.
- **Can a real therapist hit it today?** No.
  - It is the template **fill** endpoint, not the editor save. The editor posts to `/editor` (`lib/api/physio/templates.ts:167-176`).
  - The fill modals send SurveyJS `survey.data`. `select` renders as a dropdown or radio group (string), and `multiselect` as a checkbox (array).
  - Only a hand-made API client could send a list to a single-value field. That gets a 500 where it should get a 422: a backend robustness gap.
- **Fix options:**
  - (a) Test: add a real `multiselect` field to the fixture for line 213.
  - (b) Backend: make `fillRules` type-aware, so a list for a single-value field gets a 422.
  - Both need your OK.

### 4.2 `PhysioSessionExercisesTest` ×2
- **Missing factory:** `Exercise` uses `HasFactory`, but `database/factories/ExerciseFactory.php` doesn't exist. Only `SessionExerciseFactory.php` does, and it builds exercises inline. The test "only accepts exercises the therapist may assign" calls `Exercise::factory()`.
- **The 422:** "can switch the exercise on update and refuses a duplicate" (`:95-108`) switches to an exercise owned by a random therapist (`SessionExerciseFactory.php:28`, `is_default` false). `ExerciseRepository::isAssignableByPhysio` (`:498-503`) correctly refuses it. The earlier "duplicate" assertion (`:100-102`) passes for the wrong reason. This is inferred from the code; the failure output wasn't seen.
- **The SPA:** it sends ids from the physio's own assignable library (`lib/api/physio/caseSession.ts:223, 236`), so users are fine.
- **Fix:** add `ExerciseFactory`, with the same attributes as the inline create, and create the test exercises with `user_id => $owner->id`. Test and factory only. Needs your OK.

### 4.3 `PhysioSettingsTest`
- `tests/Feature/Api/PhysioSettingsTest.php:202-230` calls `partialMock(FeatureAccessService::class, …)`. The class is `final` (`app/Domains/Subscriptions/Services/FeatureAccessService.php:13`), so Mockery can't mock it.
- Other tests use the real service with a plan fixture (`AutomationFeatureGatingTest.php:710`).
- **Fix:** replace the mock with a subscription and plan that enables automation, and flush the plan cache. Test only. Needs your OK.

### 4.4 `LoginSpaTest`: maintenance notice is null
- `tests/Feature/Api/LoginSpaTest.php:184-196` turns maintenance on between two `GET /login` requests.
- `MaintenanceModeRepository` memoises `enabled` (`:17`) and is bound `scoped` (`SettingsServiceProvider.php:16`). The scope is not reset between two requests in one test, so the second request still sees `false`. Other tests call `app(IMaintenanceModeRepository::class)->forget()` (`MaintenanceModeLoginTest.php:25`).
- The expected text "The system is currently under maintenance. Please try again later." is wrong. The backend sends `MaintenanceModeService::BLOCKED_MESSAGE` = "TheraLink is under maintenance. Please try again later." (`:18`). The test's wording exists only in this test and in the `LoginPage.test.tsx:77` fixture.
- Users are unaffected: every production request is a fresh scope.
- **Fix:** add `->forget()` after each save, and expect `MaintenanceModeService::BLOCKED_MESSAGE`. This changes an assertion to match the real contract, so it needs your OK.

## Decisions needed from you
1. **404:** keep English (parity), or make it Arabic? If Arabic: may I change `ErrorPagesBuildTest`? No backend change is needed (§3.1).
2. **4.1:** test fixture fix, backend hardening (422), or both?
3. **4.2-4.4:** may I apply the test fixes described above?
4. **The plan-lock chip and dialog copy** (English, comes from the backend): translate it later or leave it?
