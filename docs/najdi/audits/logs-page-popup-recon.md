# Logs Page Pop-up Blocked — Recon (Phase 1, read-only)

Date: 2026-07-22 · Scope: Admin **Logs** nav item → `/admin-dashboard/logs` → LogBull UI open behavior.
Phase 2 fix is **blocked** pending Najdi approval at STOP GATE 1.

Symptom reported: Firefox shows *"Firefox prevented this site from opening a pop-up window"* when clicking **Logs** in the Admin sidebar. Page content area is blank.

---

## 1. Component map

| Piece | Location |
|-------|----------|
| Filament page class | `app/Filament/Admin/Pages/LogsAccess.php` |
| Livewire/Filament route | `GET /admin-dashboard/logs` (`protected static ?string $slug = 'logs'`) |
| Blade view | `resources/views/filament/admin/pages/logs-access.blade.php` |
| Feature tests | `tests/Feature/Filament/Admin/LogsAccessTest.php` |
| Dashboard quick link | `resources/views/filament/admin/pages/dashboard.blade.php` (links to launcher page, not LogBull directly) |
| URL config | `config/logging.php` → `logging.channels.logbull.ui_url` (`LOGBULL_UI_URL` env) |
| Ops docs | `docs/logbull-fly-access.md`, `docs/[04] Main/TheraLink-Project-Flows.md` §12 |

`LogsAccess` is a thin Filament `Page` — no Actions, no business logic, no iframe/embed. `mount()` only checks `LOGBULL_PROJECT_ID` is set (`isUiAvailable()`).

---

## 2. How LogBull is opened today

### Navigation entry points

Both entry points land on the **internal launcher page**, not LogBull directly:

1. **Sidebar "Logs"** — `LogsAccess::getNavigationItems()` → `url(LogsAccess::getUrl())` → `/admin-dashboard/logs`
2. **Dashboard "Check logs"** — `<a href="{{ LogsAccess::getUrl() }}">` (no `target="_blank"`)

### Launcher page behavior (`logs-access.blade.php`)

On page render, Alpine `x-init` runs (not on click):

```blade
<form id="logbull-launcher" action="{{ LogsAccess::getLogBullUiUrl() }}" method="GET" target="_blank"></form>

<div x-data="{}" x-init="
    $nextTick(() => {
        document.getElementById('logbull-launcher').submit();
        window.location.replace(@js(Dashboard::getUrl()));
    });
"></div>
```

Sequence when user clicks sidebar **Logs**:

1. Browser navigates to `/admin-dashboard/logs` (Filament/Livewire; may use `wire:navigate` SPA morph).
2. Page mounts with **blank visible content** (`getHeading()` / `getSubheading()` return `null`; only sr-only status text + hidden form).
3. After `$nextTick`, JS **programmatically submits** the hidden form with `target="_blank"`.
4. JS calls `window.location.replace()` back to admin dashboard.

There is **no** `window.open()` call in the current launcher blade. Earlier iterations (same session) used `window.open()` in `x-init` and a `mount()` HTTP redirect to LogBull — both replaced by the form-submit launcher, which Firefox still treats as a blocked pop-up.

### Root-cause classification

| Case | Applies? | Evidence |
|------|----------|----------|
| **3a — mount/render auto-open** | **Yes (primary)** | `x-init` + `$nextTick` fires on page load/morph, not on user click. Hidden form `submit()` to `target="_blank"` is a scripted new-tab open outside the click event stack. |
| **3b — Livewire async callback** | **Partially** | Sidebar click may complete a Livewire/`wire:navigate` round-trip before `x-init` runs, further breaking the user-gesture chain even if form submit were otherwise tolerated. |
| **3c — synchronous onclick `window.open`** | **No** | No plain `onclick` / native anchor to LogBull exists on this page today. |

**Verdict:** Pop-up blocking is expected browser behavior for the current launcher design (3a, with possible 3b amplification). Not a misconfigured URL scheme or mixed-content issue.

---

## 3. Target URL logic

`LogsAccess::getLogBullUiUrl()`:

```php
$url = config('logging.channels.logbull.ui_url'); // LOGBULL_UI_URL
if (! filled($url)) {
    $url = 'http://127.0.0.1:4005';
}
return rtrim((string) $url, '/').'/';
```

| Environment | Typical `LOGBULL_UI_URL` | Browser target | Notes |
|-------------|-------------------------|----------------|-------|
| Local Docker Compose | `http://localhost:4005` (documented in `config/logging.php` comments) | Reachable from host when Compose exposes port 4005 | Configurable — not hardcoded in blade |
| Fly production | **Unset intentionally** | Falls back to `http://127.0.0.1:4005/` | Operator must run `fly proxy 4005:4005 -a thera-link-logbull` on workstation (`docs/logbull-fly-access.md`) |
| Tests | Set per-test, e.g. `https://logs.example.test` | N/A | `LogsAccessTest` |

**Flag:** Fallback `127.0.0.1:4005` is **dev/proxy-only by design**, not a public routable LogBull hostname. This is documented ops posture (Task 22: no in-app reverse proxy). Even when the pop-up succeeds, LogBull is unreachable without local proxy or `LOGBULL_UI_URL` — separate from pop-up blocking but explains blank/broken destination when proxy is not running.

Ingestion URL (`LOGBULL_URL` / `host`) is a different config key (`http://logbull:4005` in Compose, `http://thera-link-logbull.internal:4005` on Fly) — not used for browser UI.

No LogBull auth tokens are embedded in the launcher; LogBull has its own UI login (`admin` + Fly secret `LOGBULL_ADMIN_PASSWORD` on `thera-link-logbull`).

---

## 4. Intended product behavior

From `TheraLink-Project-Flows.md` §12 and `logbull-fly-access.md`:

- **No inline log viewer** — no iframe, no Filament table over `audit_logs` for ops logs.
- **Business audit trail** stays in `audit_logs` / dashboard activity feed.
- **Operational observability** (exceptions, slow queries, failed jobs, etc.) lives in external LogBull.
- **Designed UX:** admin clicks **Logs** → LogBull UI opens externally (new tab) while TheraLink admin stays usable.

The launcher page exists solely to work around pop-up blocking; it was not meant to be a permanent blank intermediate screen. Current implementation still auto-opens and fails that goal in Firefox.

---

## 5. Test coverage today

`tests/Feature/Filament/Admin/LogsAccessTest.php` asserts:

- Sidebar nav URL is internal `/admin-dashboard/logs`
- Launcher page contains hidden form + Alpine `getElementById('logbull-launcher').submit()`
- Dashboard quick link points to launcher page

Tests **encode the broken pattern** (JS-triggered form submit), not a native anchor to LogBull.

`PanelNavigationSearchIndexBuilderTest` excludes **Logs** from in-app search (comment still says "external LogBull URL (new tab)" though nav now points internal).

---

## 6. Recommended Phase 2 direction (pending approval)

**Do not** auto-open on mount. Replace scripted open with a **native user click**:

1. Remove Alpine auto-submit + `window.location.replace()` from `logs-access.blade.php`.
2. Render a visible launcher UI with a real anchor:
   ```blade
   <a href="{{ LogsAccess::getLogBullUiUrl() }}" target="_blank" rel="noopener noreferrer">Open LogBull</a>
   ```
   Optional secondary link back to dashboard.
3. Consider pointing **sidebar** directly at LogBull with `NavigationItem::url($logBullUrl, shouldOpenInNewTab: true)` so one click opens LogBull without visiting the launcher — **only if** Najdi confirms sidebar native `target="_blank"` is acceptable (Filament supports this; prior same-tab issues may have been from mount redirect, not from anchor semantics).
4. **URL config:** keep existing `LOGBULL_UI_URL` / `127.0.0.1:4005` fallback — do not invent new URLs; document proxy requirement on the launcher page when fallback is in use.
5. Update `LogsAccessTest` to assert a real `<a href="…" target="_blank">` (or sidebar external link), not JS submit.

**Out of scope for this task:** reminder feature/tests, modal work, 27 known pre-existing failures, renaming typo columns.

---

## STOP GATE 1 — Summary for Najdi

| Question | Answer |
|----------|--------|
| Root cause | **3a mount-time scripted open** (hidden form submit in Alpine `x-init`); possibly worsened by **3b** Livewire/`wire:navigate` delay |
| Current mechanism | Not `window.open()` today — `form.submit()` + `target="_blank"` on page load |
| Target URL | `LOGBULL_UI_URL` when set; else **`http://127.0.0.1:4005/`** (local `fly proxy` / Compose — not public) |
| Inline content intended? | **No** — external LogBull only; launcher page is a workaround, should show explicit click-to-open UI |
| Proposed fix | Native `<a target="_blank">`; remove auto-open-on-load |

**Awaiting approval before Phase 2 implementation.**
