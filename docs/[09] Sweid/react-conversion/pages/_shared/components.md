# Shared components — Blade → React

**Phase 0.1 · Source of truth for `resources/js/spa/components/**`.**
Read from code on `play`, 2026-11-01. "Uses" = number of Blade files that use the component (approximate).

**Rule:** each React component outputs the **same markup and classes** as the Blade one (expanded), so the existing CSS styles it unchanged. Alpine state becomes React state; `wire:*` calls become API calls through the page.

---

## 1. Conventions every component follows today

| Convention | Today | React equivalent |
|---|---|---|
| Class merging | laralcn components merge classes with `TailwindMerge` (`gehrisandro/tailwind-merge-laravel`) | `tailwind-merge` (`twMerge`) + `clsx` → `cn()` helper. Same merge order: base, variant, size, caller `class` |
| Show/hide | Alpine `x-show` + `x-cloak` | conditional render or `hidden` attribute (keep the element when CSS relies on transitions) |
| Focus trap in modals | `x-trap.noscroll` | focus-trap hook + body scroll lock |
| Icons | Heroicons (`<x-heroicon-o-*>` ≈232 uses, `<x-filament::icon>` 21 uses) + `physio.icon` / `ui.icon` maps | Lucide (shadcn plan Phase 2). Import only from `@/components/common/icons` (never `lucide-react` directly), using the `*Icon` names (`PlusIcon`, `Trash2Icon`); filled "on" states as `*SolidIcon`. Size with `<Icon icon={X} size="sm|md|lg">`. Names chosen at runtime: `<UiIcon name>` / `resolveIcon()` (shell nav `item.icon`, keys are the Heroicons names). Heroicon → Lucide map: shadcn plan §2.4 |
| Pattern A forms | Alpine `*Submitting` flag, `$wire.*FromClient(payload)`, server validation errors via `@error` | React Hook Form + Zod; submit → API; 422 errors mapped to the same field keys |
| Client validation | `public/js/filament/form-modal-validation.js` (`TheraLinkFormValidator`: `hasError(field)`, `getError(field)`) | Zod schema per form, same messages |
| Drafts | `Alpine.store('formDrafts')` (Physio `panel-scripts`), cleared on navigation | `useFormDraft(key)` (in-memory, cleared on route change) |
| Unsaved-changes guard | `Alpine.store('unsavedChanges')` (`requestClose`, `requestAction`, `discardAndLeave`, `continueAfterSave`), `data-unsaved-key` on modals | `useUnsavedChanges()` + router blocker + confirm dialog |
| Page wrapper | `<x-filament::page>` (49 pages) → `.fi-page > .fi-page-header-main-ctn > .fi-page-main > .fi-page-content` | `<PageFrame>` rendering the same wrappers |

---

## 2. Modals (Pattern A)

### 2.1 `x-form-modal` — 81 uses · `resources/views/components/form-modal.blade.php` → `<FormModal>`
Props: `title`, `subtitle`, `titleHelp` (tap-to-reveal help panel, replaces subtitle), `dialogId` (default `form-modal`; title id = `{dialogId}-title`), `alpineShow` (open flag), `wireResetMethod` (default `resetCreateForm`, called on close), `lockWhen` (expression: blocks closing while true, disables ×, adds `tm-overlay--locked`), `alpineCloseMethod` (custom close), `alpineTitle` / `alpineSubtitle` (dynamic text), `overlayClass`, `modalClass`, `teleport` (render in body + `tl-modal-overlay`), `dirtyKey` (unsaved-changes guard key). Slots: default (body), `headerTrailing`.

Markup:
```
div.tm-overlay[.tl-modal-overlay][.is-open][.tm-overlay--locked] role=dialog aria-modal aria-labelledby={id}-title
└ div.tm-modal {modalClass}
  ├ div.tm-modal__header
  │ ├ div.tm-modal__heading[.tm-modal__heading--with-help]
  │ │ ├ div.tm-modal__title-row > h2#{id}-title.tm-modal__title [+ button.tm-modal__help-btn "?"]
  │ │ └ div#{id}-help.tm-modal__help-panel > p.tm-modal__help-text   |   p.tm-modal__subtitle
  │ └ div.tm-modal__header-trailing > {headerTrailing} + button.tm-modal__close (× svg 18px)
  └ div.tm-modal__body > {children}
```
Behavior: **always mounted** (open = `.is-open`); closes on overlay click (`click.self`), Esc, ×. All three are blocked by `lockWhen` and routed through the unsaved-changes guard when `dirtyKey` is set. Clicks inside the modal stop propagation.
CSS: `css/filament/form-modal.css` (+ `modal-overlay.css` on some Physio pages).

### 2.2 `x-confirm-modal` — 51 uses → `<ConfirmModal>`
Props: `title`, `subtitle`, `dialogId` (default `confirm-modal`), `alpineShow` (default `confirmModalOpen`), `lockWhen`, `variant` = `confirm | alert | celebration`, `alpineCloseMethod`, `overlayClass`, `teleport`.
Markup: same overlay; `div.tm-modal.tm-modal--confirm[.tm-modal--alert|.tm-modal--celebration]`. Alert shows `span.tm-modal__alert-icon` with `heroicon-o-no-symbol`; celebration shows `span.tm-modal__celebration-icon` 🎉 (header wrapped in `.tm-modal__header-main`). Default slot → `div.tm-confirm-body` (only rendered when not empty) holding text (`p.tm-confirm-text`, `strong.tm-confirm-name`, `p.tm-confirm-hint`). Slot `footer` → `div.tm-footer.tm-footer--confirm` holding the buttons (`button.tm-btn.tm-btn--cancel`, `button.tm-btn.tm-btn--primary` / `tm-btn--danger`).

### 2.3 Specialised confirm modals (wrap `x-confirm-modal`)
| Component | Uses | Props | Purpose |
|---|---|---|---|
| `x-settings-save-confirm-modal` | 3 | `dialogId`, `hint`, `timezoneHint` | "Save changes to **{pendingSectionLabel}**?" on Physio Settings |
| `x-settings-password-confirm-modal` | 2 | `dialogId`, `title`, `subtitle`, `body`, `hint`, `confirmMethod`, `cancelMethod` | password re-confirm before sensitive settings changes |
| `x-devices-revoke-confirm-modal` | 1 | `dialogId` | "Sign out **{pendingRevokeLabel}**?" (device sessions) |

### 2.4 `x-modal-draft-restored` — 18 uses → `<DraftRestoredNote>`
Props: `prefix`, `defaultMessage` ("Restored unsaved changes"). Renders `p.tm-modal-draft-restored` role=status **only when** `{prefix}DraftRestored` is true (uses `x-if`, so it is absent from the DOM otherwise). Text = `{prefix}DraftNote` or default.

### 2.5 `x-form-field-error` — 5 direct uses (many more inline `@error`) → `<FieldError>`
Props: `field`, `wireKey`. Renders `span#{FormFieldA11y::errorId(wireKey)}.tm-error role=alert` with the server error. Otherwise the same span is shown when the client validator reports `hasError(field)`. Inputs reference the error id through `FormFieldA11y::toHtml` (`aria-invalid`, `aria-describedby`) → React: `aria-invalid` + `aria-describedby` on the control.

---

## 3. Loading (`resources/views/components/loading/*`, CSS `css/filament/loading.css` + `page-loader.css`)

| Component | Uses | Props | Markup / behavior | React |
|---|---|---|---|---|
| `x-loading.busy-button` | 121 | `alpineBusy` or `wireTarget`, `idleLabel`, `busyLabel` ("Loading…"), `idleLabelAlpine` | `span.tl-loading-busy[aria-busy]` > `span.tl-loading-spinner.tl-loading-spinner--btn` (busy only) + `span.tl-loading-busy-label` idle (kept in layout, `hidden` while busy) + busy label | `<BusyLabel busy idle busyText>` inside the submit button; button also gets `disabled` |
| `x-loading.section-overlay` | 12 | `alpineShow`, `variant` = `spinner | pulse | skeleton | text`, `message`, `role` | `div.tl-loading-section[--pulse|--text]` role=status aria-live=polite; spinner = `x-loading.brand-mark size=sm`; skeleton = 3 `.tl-loading-skeleton__line` (medium, short) | `<SectionOverlay>` |
| `x-loading.table-overlay` | 10 | `target` (wire target) | `div.tl-loading-table-bar > .tl-loading-table-bar__inner` + `div.tl-loading-table-dim`, both while loading | `<TableOverlay show={isFetching}>` |
| `x-loading.upload-progress` | 6 | `uploadingLabel` ("Uploading…"), `successMessage` ("✓ File ready to upload"), `showSuccess` | wraps the file input; `div.tl-loading-upload-panel` with label, `%`, `.tl-loading-upload__track > .tl-loading-upload__fill` (width %), success line at 100%; reset on `attachments-reset` | `<UploadProgress progress>` fed by axios `onUploadProgress` (bar = shadcn `progress`, Phase 6) |
| `x-loading.css-gate` | 1 | — | `#tl-css-gate.tl-page-loader` full-page brand loader (FOUC gate + navigation loader) | `<CssGate>` in each shell |
| `x-loading.brand-mark` | 2 | `size` | `div.tl-brand-mark > .tl-brand-mark__frame` with `Images/Logo-dashboards.svg` (base + reveal images) | `<BrandMark>` |
| `x-loading.stat-card-skeleton` | 1 | — | `.tl-stat-skeleton-card` | `<StatCardSkeleton>` |
| `x-loading.stat-grid-skeleton` | 2 | `count` | grid of stat card skeletons, sr-only "Loading summary…" | `<StatGridSkeleton>` |
| `x-heartbeat-loader` | 9 | `size`, `variant` | `.tl-heartbeat-loader` SVG trace animation (CSS `css/heartbeat-loader.css`) | `<HeartbeatLoader>` |
| `x-logo-loader` | 1 | `size`, `overlay`, `variant` | `.tl-logo-loader` (CSS `css/logo-loader.css`) | `<LogoLoader>` |

Which loader to use for which case: see the loading table in `.cursor/rules/theralink.mdc`.

---

## 4. UI (`resources/views/components/ui/*`)

| Component | Uses | Props | Notes | React |
|---|---|---|---|---|
| `x-ui.empty-state` | 64 | `title`, `description`, `size` (`default|compact`), `icon` (attr: Heroicon short name) ; slots `icon`, `actions` | `div.tl-empty-state.tl-empty-state--{size}` role=status > `.tl-empty-state__icon-wrap` > icon, `h3.tl-empty-state__title`, `p.tl-empty-state__description`, `.tl-empty-state__actions`. Different copy for true-empty vs filtered-empty; no CTA while filters are active (guarded by `EmptyStateComponentGuardTest`). CSS `shared/empty-state.css` | `<EmptyState>` |
| `x-ui.admin-page-header` | 29 | `title`, `subtitle` (+ slots) | `.admin-page-header__main` / `__leading` / `__copy` / `__title-row` / `h1.__title` | `<AdminPageHeader>` |
| `x-ui.breadcrumb` | 15 | `items`, `truncate` | in-page breadcrumb (`.tl-breadcrumb`, links `wire:navigate`, current = `aria-current=page`). CSS `shared/breadcrumb.css`. Different from the shell's laralcn breadcrumb | `common/Breadcrumb` on shadcn `breadcrumb` (Phase 6); the shell `HeaderBreadcrumb` maps onto the same component with `maxVisible`, `currentOnlyBelowMd`, `truncate` |
| `x-ui.icon` | 21 | `name` | inline SVG icon set (own paths) | Lucide icon from `components/common/icons`, or `<UiIcon name>` when the name is dynamic |
| `x-ui.pagination-numbered` | 10 | `total`, `perPage`, `currentPage`, `lastPage`, `onPage`, `label`, `maxVisible`, `showSummary` | `nav.tl-pagination` > summary + `.tl-pagination__controls` with page buttons and chevron arrows | `<Pagination variant="numbered" onPage>` on shadcn `pagination` + `ui/button` (Phase 6; current page = `outline`) |
| `x-ui.pagination-footer` | 7 | `total`, `perPage`, `currentPage`, `hasMore`, `hasPrev`, `nextCursor`, `prevCursor`, `onNext`, `onPrev`, `label` | cursor pagination: "← Prev" / "Next →", summary "Showing **a–b** of **n** {label} · Page x of y"; hidden when only one page | `<Pagination variant="footer">` on shadcn `pagination` (Phase 6; Previous / Next with chevrons) |
| `x-ui.info-tip` | 4 | `label`, `id` | click/tap popover: `span.ui-info-tip > button.ui-info-tip__btn` (info svg 16px) + `span.ui-info-tip__pop` role=note; Esc and outside click close | `<InfoTip>` |
| `x-ui.char-limit-hint` | 4 | `value`, `max` | "n / max" counter | `<CharLimitHint>` |
| `x-ui.truncated-notes` | 4 | `text` | `.mh-notes-preview` with "show more" toggle (`.mh-notes-toggle`) when the text overflows | `<TruncatedNotes>` |
| `x-ui.animated-cover` | 3 | `src`, `srcExpr`, `altExpr`, `wrapperClass` | exercise cover that plays on hover (`tmAnimatedCover`, `js/filament/shared/animated-cover.js`, CSS `shared/animated-cover.css`) | `<AnimatedCover>` |
| `x-ui.comparison-table` | 1 | `tiers`, `rows`, `highlight`, `featureLabel` | plan comparison table (Tailwind utility classes, `.tl-status-check`) | `<ComparisonTable>` |
| `x-ui.system-activity-actor-filter` / `x-ui.system-activity-event` | 1 each | — | Admin System Activity only — document in that page's spec | page-local |

**Unused (do not port):** `ui.feedback.loader`, `ui.feedback.toast`, `ui.form.button`, `ui.form.field`, `ui.layout.card`, `ui.layout.page-header`, `ui.layout.section`, `ui.notification-icon`, `ui.overlay.confirm`, `ui.overlay.modal`, `layouts.app`.

---

## 5. Form inputs

Alpine data for these lives in `public/js/shared/flag-searchable-select.js` (`Alpine.data('phoneCountryInput')`, `'nationalitySelect'`, flag/timezone selects). Country data from `config/phone_countries.php`, `config/nationalities.php`; phone validation server-side with `giggsey/libphonenumber-for-php`.

| Component | Uses | Props | Notes | React |
|---|---|---|---|---|
| `x-phone-country-input` | 13 | `id`, `model`, `value`, `name`, `class`, `placeholder`, `blur`, `errorWireKey` | `.phone-country-input`: country flag/dial-code picker + local number, inline `p.phone-country-input__error`, writes E.164 into the Livewire model | `<PhoneCountryInput value onChange>` |
| `x-phone-country-input-static` | 2 | `id`, `name`, `value`, `class`, `placeholder`, `describedby`, `invalid` | same UI for plain HTML forms (no Livewire) | same component, uncontrolled mode |
| `x-nationality-select` | 3 | `id`, `model`, `value`, `buttonClass`, `placeholder` | searchable nationality dropdown with flags (`.nationality-select`, CSS `shared/nationality-select.css`) | `<NationalitySelect>` |
| `x-flag-searchable-select` | 2 | `options`, `selectedIso`, `renderDial`, `buttonClass`, `placeholder` | generic flag list (`.flag-select`, `.flag-select__trigger`) | `<FlagSelect>` |
| `x-timezone-searchable-select` | 1 | `options`, `selectedId`, `wireModel`, `buttonClass`, `placeholder`, `searchPlaceholder` | timezone picker using `.flag-select` chrome | `<TimezoneSelect>` |
| `x-practice-timezone-input` | 1 | `id`, `model`, `value`, `buttonClass`, `placeholder`, `searchPlaceholder` | Physio settings practice timezone (`.timezone-select.nationality-select`) | `<PracticeTimezoneInput>` |
| `x-therapist-active-toggle` | 3 | `isActive`, `wireTarget`, `activateLabel`, `deactivateLabel`, `reactiveState` | switch `.therapists-page__toggle-*` with inline loading state | `<ActiveToggle>` |
| `x-admin-masked-password-field` | 2 | `hasPassword` | shows "••••••••  Hidden from admins" or "—" | `<MaskedPasswordField>` |
| `x-turnstile-widget` + `x-turnstile-scripts` | 4 each | widget `appearance`; scripts `gate`, `timeout` | Cloudflare Turnstile (`.cf-turnstile`, site key `services.turnstile.site_key`), status texts from `lang/*/turnstile.php`; dummy test keys get `.turnstile-field--dummy-key` | `<Turnstile>` (public / auth / booking only) |

Name capitalization helpers: `js/shared/name-capitalize.js` (all panels) and `js/filament/physio/first-letter-capitalize.js` (Physio). See `scripts.md`.

---

## 6. Physio-specific components (`resources/views/components/physio/*`)

| Component | Uses | Props | Notes | React |
|---|---|---|---|---|
| `x-physio.icon` | 45 | `name` | maps short names to Heroicons (`calendar-event` → `heroicon-o-calendar-days`, …) | The Lucide icon from `components/common/icons` (Heroicon → Lucide map in the shadcn plan §2.4). `PhysioIcon` was deleted in Phase 2 (no callers) |
| `x-physio.export-form` | 6 | `route`, `fields`, `buttonClass` (default `pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit`), `icon`, `label` ("Export"), `title`, `ariaLabel`, `compact`, `iconOnly`, `iconComponent`, `queuedTitle`, `queuedBody` | POST form to an export route; submit goes through `window.__theralinkQueueExportForm` (queues the export, shows a "{label} queued" toast; download arrives later as a notification) | `<ExportButton>` calling the export endpoint + toast |
| `x-physio.push-pin` | 2 | — | pushpin SVG (pinned patients) | `<PushPinIcon>` |
| `x-appointment-reminder-preview` | 1 | — | WhatsApp reminder phone mockup (English + Arabic halves), Physio Settings › Reminders | page-local component |

---

## 7. laralcn primitives (`resources/views/components/laralcn/*`, tokens `resources/css/laralcn-tokens.css`)

shadcn/ui-style components built with Alpine. The React versions should output the same markup (React shadcn components are close but **not identical**, so port from the Blade).

| Blade | React | Notes |
|---|---|---|
| `sidebar/index` (`side`, `collapsible` = `icon|offcanvas`, `open`) | `<Sidebar>` | desktop: `div.group.peer` with `data-state`, `data-collapsible`, `data-side`, `data-variant=sidebar` → gap div (width transitions) + fixed `.laralcn-sidebar-panel` → `.laralcn-sidebar-panel__inner[data-sidebar=sidebar]`; plus a mobile drawer |
| `sidebar/header`, `content`, `footer`, `group`, `group-label`, `group-content`, `group-action`, `menu`, `menu-item`, `menu-button` (`variant`, `size` = `default|sm|lg`, `isActive`, `href`, `tooltip`), `menu-action`, `menu-badge`, `menu-sub`, `menu-sub-item`, `menu-sub-button`, `menu-skeleton`, `separator`, `inset`, `provider`, `rail`, `trigger` | `<Sidebar.*>` | `menu-button` renders `<a>` (with `wire:navigate` unless external) or `<button>`, `data-sidebar=menu-button`, `data-size`, `data-active`; tooltip is a CSS-only sibling shown when collapsed. Trigger and rail call `toggleSidebar()` |
| `dropdown-menu` (`align` = `start|center|end`; slot `trigger`) | `<DropdownMenu>` | `div.relative.inline-block` > trigger wrapper (`aria-haspopup=menu`, `aria-expanded`) + menu `role=menu` (`absolute z-50 mt-2 min-w-[8rem] rounded-md border bg-popover p-1 shadow-md`); Esc / outside click closes |
| `collapsible/index` (`open`, `persistKey`, `forceOpen`), `collapsible/trigger`, `collapsible/content` | `<Collapsible>` on the Radix shadcn `collapsible` (Phase 6) | `data-state=open|closed`, open state persisted in localStorage under `persistKey` (`useCollapsiblePersist`); a closed group unmounts its content |
| `breadcrumb/*` (`index`, `list`, `item`, `link`, `page`, `separator`, `ellipsis`) | `<Breadcrumb.*>` | shell breadcrumb |
| `avatar` (`src`, `alt`, `fallback`, `fallbackClass`) | `<Avatar>` | `span.relative.flex.size-8.rounded-full` > `img.aspect-square.size-full.object-cover` or fallback initial |
| `button` (`variant` = `default|destructive|outline|secondary|ghost|link`, `size` = `sm|md|lg|icon`, `type`) | `<Button>` | |
| `separator`, `skeleton` | `<Separator>`, `<Skeleton>` | skeleton = `animate-pulse rounded-md bg-accent` |

---

## 8. Charts, calendar, surveys, misc

| Blade | Uses | Notes | React |
|---|---|---|---|
| `x-chart-js-script` (`async`, `defer`, `dataAttributes`) | 4 | loads self-hosted Chart.js **4.4.1** (`config('vendor-assets.chart_js')` → `public/js/vendor/chart.js/4.4.1/chart.umd.js`); canvases use `wire:ignore`; domain code supplies series | `chart.js@4.4.1` npm + `<ChartCanvas config>` |
| `x-survey-js-assets` | 1 | lazy loader `window.theralinkEnsureSurveyJsAssets()` for self-hosted SurveyJS **3.0.2** (`public/js/vendor/survey-js/3.0.2/`), CSS `Physio/Pages/surveyjs-physio.css` | `survey-core` / `survey-react-ui` **3.0.2** (+ creator if used), loaded lazily per route |
| FullCalendar 6 | — | `resources/js/filament/appointments-calendar.js` (Vite), CSS `Physio/Pages/appointments-fullcalendar.css` | `@fullcalendar/react` 6 |
| `x-csp-bootstrap` | 7 | exposes the per-request CSP nonce + Chart.js path to dynamic loaders | SPA host view sets the nonce; Vite tags get it automatically |
| `x-blog-*` (`blog-seo-head`, `blog-json-ld`, `blog-article-json-ld`, `blog-collection-json-ld`, `blog-image`) | 1–3 | public blog SEO | stays Blade if blog stays Blade (plan Phase 6 decision) |

---

## 9. Filament components used directly in views

Their markup comes from `vendor/filament/*/resources/views/components/**`. Copy the rendered markup from there.

| Component | Uses | Notes |
|---|---|---|
| `<x-filament::page>` | 49 | page wrapper → `.fi-page`, `.fi-page-header-main-ctn`, `.fi-page-main`, `.fi-page-content` |
| `<x-filament::icon>` | 21 | Heroicon renderer |
| `<x-filament::button>` | 7 | `.fi-btn` variants |
| `<x-filament::icon-button>` | 6 | `.fi-icon-btn` |
| `<x-filament::dropdown>` / `.list` / `.list.item` / `.header` | 2 / 6 / 1 / 2 | `.fi-dropdown*` |
| `<x-filament::badge>`, `<x-filament::link>` | 2 each | |
| `<x-filament-actions::modals>` | 2 | only in the overridden vendor topbar/sidebar views — not ported |
| `<x-filament-panels::page>` | 2 | same page wrapper as `<x-filament::page>`; used by Physio Appointments and the shared Notifications page |
| other `x-filament-panels::*` (user-menu, topbar.item, tenant-menu, logo, avatar.user, theme-switcher, sidebar.*) | 1–3 | only inside the overridden vendor views (`resources/views/vendor/filament-panels/**`) and the dead `admin/sidebar-footer`; topbar and Filament navigation are off, so not ported |
| Filament **Toasts** (`Notification::make()->…->send()`, ≈252 calls) | — | rendered by `@livewire(Filament\Livewire\Notifications)`; restyled by `shared/filament-toast.css` → React `toast()` with the same markup |
| Filament **Resources** (Blog posts / categories) | — | generated forms and tables; see the Blog pages' specs |
