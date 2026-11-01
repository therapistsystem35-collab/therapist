# Global scripts and client behaviors

**Phase 0.1 · What runs in the browser today, outside individual pages, and what replaces it in React.**
Read from code on `play`, 2026-11-01.

Loaded through panel render hooks (see `shells.md` §1.2). Most are tagged `data-navigate-once` (run once per full page load, survive `wire:navigate`).

---

## 1. Loaded on every panel page

| Script | Loaded by | What it does | React replacement |
|---|---|---|---|
| `public/js/filament/loading-actions.js` (498 lines) | `filament/shared/loading-scripts` (+ referenced by `css-gate-critical`) | `window.tlPageLoader = { show, hide, hideNow }`: drives the `#tl-css-gate` full-page loader on `livewire:navigate` / `navigated` / `navigate-error` / `popstate` / `pageshow`, syncs gate size on resize, removes `html.tl-css-pending` once CSS is ready. Helpers `window.tlRunWire(ctx, flag, cb)`, `tlRunFilterApply(ctx, cb)`, `tlRunFilterClear(ctx, cb)`: set an Alpine busy flag, run a `$wire` call, clear the flag | `<CssGate>` + router navigation state (`useNavigation()`); busy flags = React Query `isPending` |
| `public/js/filament/web-vitals-rum.js` (225) | `filament/shared/web-vitals-rum` | LCP / CLS / INP / TTFB via `PerformanceObserver` → POST `/rum/web-vitals` (`WebVitalsBeaconController`); re-arms after SPA navigation; gated by `config('theralink.rum.enabled')` + sample rate | same module, re-armed on route change |
| `public/js/shared/flag-searchable-select.js` (867) | `filament/shared/flag-searchable-select-scripts` | registers Alpine data `phoneCountryInput`, `nationalitySelect`, flag/timezone selects (also used on public pages via `partials/public-i18n-script`) | `<PhoneCountryInput>`, `<NationalitySelect>`, `<FlagSelect>`, `<TimezoneSelect>` |
| `public/js/shared/name-capitalize.js` (66) | same partial | `x-name-capitalize` directive + `nameCapitalize` data: on **blur**, capitalizes the first letter of each word (after space, `-`, `'`) in name fields; `window.theralinkNameCapitalize(text)` | `capitalizeName()` util on blur of name inputs |
| `resources/js/filament/filament-realtime.js` (Vite) | `filament/shared/filament-realtime-echo` (auth only) | **Realtime** (see §3) + export queue helpers: `window.__theralinkQueueExportForm(form, {title, body})` (POSTs the export form with `fetch`, shows a "queued" toast immediately), `window.__theralinkShowClientToast()` | `lib/realtime/echo.ts` + `lib/exports.ts` |
| `App\Livewire\ExportAutoDownload` | same partial | listens `export-ready-auto-download {id}` → triggers the file download when an export finishes | export-ready handler in `lib/realtime` |
| Collapsed-groups seed | `filament/shared/laralcn/collapsed-groups-script` | seeds Filament's legacy `localStorage.collapsedGroups` from groups marked collapsed. The laralcn sidebar uses its own keys (`laralcn.navGroup.*`), so this is effectively legacy | not needed |
| Page search | `filament/shared/panel-page-search-scripts` (Admin, Physio, Patient hooks) | `Alpine.data('panelPageSearch')`: search over the nav index, Ctrl/⌘ + K, arrow keys, Enter, Esc, mobile collapse | `<PanelPageSearch>` |
| `css-gate-critical` inline script | HEAD_START | adds `html.tl-css-pending`, safety timeout removes it if `loading-actions.js` never boots | inline in SPA host view |
| `csp-bootstrap` inline script | HEAD_START | exposes the CSP nonce + Chart.js path for dynamic loaders | SPA host view |

## 2. Panel-specific

### Admin
| Script | When | What |
|---|---|---|
| `public/js/filament/form-modal-validation.js` (169) | every Admin page (`filament/shared/form-modal-scripts`) | `TheraLinkFormValidator` for Alpine modals: `hasError(field)`, `getError(field)`, used by `x-form-field-error` |
| `public/js/filament/Therapist/therapist-create-form.js` (539) | only when `AdminScriptRegistry::needsTherapistCreateScript()` | Add-therapist modal client validation (mirrors `Therapists.php` rules), reads the hidden E.164 from `x-phone-country-input` |
| `public/js/filament/shared/exercise-library-list.js`, `admin/admin-exercises-list.js`, `admin/admin-exercise-details.js`, `shared/animated-cover.js` | HEAD, only when `AdminScriptRegistry::needsExerciseScripts()` | exercise card library (Pattern B1: Alpine → JSON fetch `/admin-api/exercises`), exercise detail page, hover-play covers |
| `public/js/filament/Therapist/therapist-plan-subscription-form.js` (459) | Therapist details › subscription tab (`admin/livewire/admin-therapist-subscription-tab`) | assign-plan modal client validation |

### Physio
| Script | What | React replacement |
|---|---|---|
| `filament/physio/sidebar-store-script` (inline, 129 lines) | `Alpine.store('physioSidebar')` + `window.theralinkPhysioSidebarScope()`: sidebar open/mobile state kept in a store so the persisted sidebar and the re-rendered inset share it; Ctrl/⌘ + B; media query | shell-level `useSidebar()` context |
| `filament/physio/theme-bootstrap` (inline) | `window.theralinkPhysioTheme` (see `shells.md` §3) | `useTheme()` |
| `public/js/filament/physio-ui-prefs.js` (123) via `ui-prefs-script` | per-user UI memory. localStorage booleans: `theralink.physio.patientProfile.{infoOpen,casesOpen}`, `theralink.physio.caseDetail.{dischargeOpen,referralOpen,sessionsOpen,activeTab,templatesOpen,documentsOpen,showReferral,showPainProgression}`, `theralink.physio.sessionPanel.{infoOpen,exercisesOpen,showTreatment,showExercises,showTemplates}`; cookies (1 year): `physio_calendar_view`, `physio_default_period` | `useUiPref(key, default)` with the **same keys** (users keep their settings) |
| `filament/physio/panel-scripts` (inline, 396 lines) | `Alpine.store('formDrafts')` (`save/get/clear/clearAll`, cleared on `livewire:navigating`); `Alpine.store('unsavedChanges')` (`entries`, `markDirty/markClean/isDirty/dirtyKeys/register`, `requestAction`, `requestClose`, `keepEditing`, `discardModal`, `discardAndLeave`, `continueAfterSave`), snapshot/compare of modal form fields via `data-unsaved-key`, blocks `livewire:navigate` while dirty and shows a "leave without saving?" prompt | `useFormDraft()`, `useUnsavedChanges()` + router blocker |
| `public/js/filament/physio/first-letter-capitalize.js` (165) via `first-letter-capitalize-scripts` | one delegated `focusout` listener: when a text field loses focus and its first character is a lowercase letter, uppercase it (whole Physio panel) | same delegated listener in `PhysioShell` |
| `filament/shared/form-modal-scripts` | not hooked in Physio (only Admin hooks it) | — |

### Patient
Only the shared scripts in §1 (no form-modal validation, no ui-prefs, no drafts store).

## 3. Realtime (Reverb + Echo)

| Item | Detail |
|---|---|
| Private inbox channel | `App.Domains.Users.Models.User.{id}` (`routes/channels.php`: only the owner) |
| Event | `.notification.inbox.updated` — `App\Domains\Notifications\Events\NotificationInboxUpdated` (`ShouldBroadcastNow`) |
| On event | builds a toast from `payload.notification` (title fallback "New notification"); `Livewire.dispatch('notification-inbox-unread', {count})` → nav badge; `Livewire.dispatch('refresh-sidebar')`; on a `/notifications` page also `Livewire.dispatch('notification-inbox-updated', payload)` |
| Presence channel | `online` (returns `{ role }`), joined with `.here/.joining/.leaving`; fires window event `theralink:presence-online` (consumed by the Admin dashboard "Live" users card) |
| Export ready | `download-notification-export` window event and `export-ready-auto-download` → auto download |

React: one `echo.ts` (Laravel Echo + Pusher protocol to Reverb, same `VITE_REVERB_*` env), a `useInbox()` hook that updates the unread-count query and shows the toast, and a `usePresence()` hook for the Admin dashboard.

## 4. Page-scoped scripts (documented again in each page spec)

| Script | Page |
|---|---|
| `resources/js/filament/appointments-calendar.js` (Vite) | Physio Appointments: FullCalendar 6 wiring; drag/resize with "Save anyway?" confirmation when online booking counts the slot as full (`Appointments::CALENDAR_MOVE_NEEDS_CONFIRM`) |
| `public/js/filament/physio/template-builder.js` (719) | Physio template editor: `Alpine.data('templateBuilderDraft')` |
| `public/js/filament/physio/template-questions-sortable.js` (355) | template editor: pointer-drag question reorder with FLIP animation |
| `public/js/filament/physio/template-responses-charts.js` (192) | template editor › responses: Chart.js cards |
| `public/js/filament/physio/template-survey-preview.js` (1950) | SurveyJS preview / fill-out (identical copies also at `public/js/filament/Physio/…` and `resources/js/filament/physio/…`; the Vite one is the build entry) |
| `public/js/filament/filament/modal-draft.js` (634) via `filament/physio/partials/modal-draft-js` (included by 14 Physio views) | modal draft persistence (`Alpine.store('formDrafts')` fallback), `window.theralinkBodyScrollLock`, `window.theralinkAppointmentBookingWire`, `window.theralinkCaseDetailScrollPreserve` (keeps scroll position on case detail re-renders) |
| `public/js/filament/filament/exercises.js` (1299) via `filament/physio/partials/exercises-js` | `window.physioExercisesPage` (Physio exercise library), `window.theralinkModalDraftMixin`, `window.theralinkSyncMappedFormToWire` |
| `public/js/filament/filament/patients.js` (149) + `patients-pin-sortable.js` (256) | Physio Patients list: list helpers + `window.theralinkBindPinnedPatientSortable` (drag-reorder pinned patients) |
| `public/js/shared/geolocate.js` (81) via `filament/physio/partials/geolocate-js` | `window.theralinkCaptureCoordinates()`: one-shot browser location for the clinic map pin (Settings › Locations); always resolves |
| `public/js/filament/shared/exercise-library-list.js` + `animated-cover.js` via `filament/physio/partials/exercises-js` | Physio Exercises / Exercise details |
| `public/js/vendor/chart.js/4.4.1/chart.umd.js` | Physio Analysis, Income statement, Case detail |
| `public/js/vendor/survey-js/3.0.2/*` (lazy via `window.theralinkEnsureSurveyJsAssets()`) | template editor, case detail (assigned templates) |

## 5. Outside the panels

| Script | Page | What |
|---|---|---|
| `public/js/login.js` (222) | login | double-submit protection (sessionStorage + button state), clears error styling on input, password show/hide, collects device signals |
| `public/js/auth-submit.js` (77) | verify OTP, verify email, confirm password | submit loading for `[data-auth-submit]` forms |
| `resources/js/booking-public.js` (Vite) | public booking | progressive enhancement: 6-box OTP input (`[data-otp]`: auto-advance, backspace, arrows, paste), resend countdown (`[data-resend]`), … — every page works without it |
| `public/js/filament/public/public-nav.js` | public site + booking layout | public navigation menu |
| `public/js/public-home.js` (1572) | home | home page interactions |
| `public/js/filament/public/about-connection-map.js`, `contact.js` | about, contact | page interactions |
| `public/js/blog.js` | blog layout | small blog helpers |
| Turnstile (`x-turnstile-scripts`) | login, contact, booking | Cloudflare widget with status texts and timeout gate |

Unreferenced files (do not port): `public/js/filament/public/home-connected.js`, `home-interactions.js`, `policies.js`, `public/js/filament/filament/sidebar-footer.js`, `public/js/awcodes/curator/*`.

Note: `public/js/filament/filament/` mixes Filament's own published assets (`app.js`, `echo.js`) with **our** files (`modal-draft.js`, `exercises.js`, `patients.js`, `patients-pin-sortable.js`). The other folders under `public/js/filament/{actions,forms,tables,notifications,schemas,support,widgets}` are Filament's.
