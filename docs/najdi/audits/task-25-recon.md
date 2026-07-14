# Task 25 Recon — `X-Content-Type-Options: nosniff` Coverage

**Scope:** Where `nosniff` is set, which route groups/panels/file endpoints receive it, nginx vs Laravel layering.  
**Date:** 2026-07-14  
**Mode:** Read-only recon (facts only, no fix recommendations).

---

## Summary

| Item | Finding |
|---|---|
| **Laravel sets `nosniff`?** | **No** — zero matches in `app/` middleware, controllers, or service providers |
| **Package / middleware class?** | **None** — no `secure-headers`, `SecurityHeaders`, or similar in `composer.json` or `app/Http/Middleware/` |
| **Where it is set** | **nginx only** — `docker/nginx/default.conf` lines 9–10 (server block) |
| **`/up` source (Task 22)** | **nginx**, not Laravel — `/up` is outside the `web` group; live probe showed `Server: nginx/1.27.5` + `X-Content-Type-Options: nosniff` |
| **Docker deployment** | nginx fronts all HTTP on port 8080 (`docker-compose.yml` lines 44–55) |
| **App-proxied downloads/PDFs** | Inherit nginx `nosniff` on the Laravel response (Laravel does not set or strip it) |
| **R2 signed-URL file bytes** | **Do not** pass through app nginx — client fetches directly from Cloudflare R2 |
| **Non-Docker runtimes** | **`php artisan serve`** (see `composer.json` `dev` script) has **no** nginx layer → **no `nosniff`** from this config |

---

## 1. Grep / Search Results

### Patterns searched

| Pattern | Matches in app/config/docker |
|---|---|
| `nosniff` | `docker/nginx/default.conf:10` only (plus prior audit docs) |
| `X-Content-Type-Options` | Same |
| `SecurityHeaders` / `secure-headers` / `security-headers` | **None** in application code |
| Laravel framework vendor | **No** built-in `nosniff` middleware |

### Middleware inventory (`app/Http/Middleware/` + auth middleware)

| File | Sets `nosniff`? |
|---|---|
| `ApplyContentSecurityPolicy.php` | No — sets CSP only |
| `AssignCspNonce.php` | No |
| `PreventSensitiveResponseCaching.php` | No — sets `Cache-Control` / `Pragma` / `Expires` only |
| All `app/Core/Auth/Middleware/*` | No |

### Other config files

| File | Security headers |
|---|---|
| `bootstrap/app.php` | No header middleware registered globally |
| `app/Http/Kernel.php` | **Does not exist** (Laravel 12 bootstrap pattern) |
| `public/.htaccess` | Rewrite rules only — **no** `nosniff` |
| `docker/nginx/default.conf` | **Only nginx config in repo** — sets `X-Frame-Options` + `X-Content-Type-Options` |

---

## 2. nginx Layer (Primary Source)

**File:** `/home/user/myproject/docker/nginx/default.conf`

```nginx
server {
    listen 80;
    ...
    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";
    ...
    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }
    location ~ \.php$ {
        fastcgi_pass app:9000;
        ...
    }
}
```

### Facts

- Headers are at **server block** level — not inside individual `location` blocks.
- No location block defines its own `add_header`, so server-level headers apply to all locations in this block.
- **No** `always` parameter on `add_header`.
- Per nginx default behavior (without `always`), `add_header` applies to response codes **200, 201, 204, 206, 301, 302, 303, 304, 307, 308** — not necessarily to upstream **4xx/5xx** from PHP-FPM.
- Mounted in Docker: `docker-compose.yml` line 51 → `/etc/nginx/conf.d/default.conf:ro`.
- **No** `docker-compose.prod.yml` or alternate nginx configs found.

### Duplicates / conflicts

- Laravel application code **never** sets `X-Content-Type-Options` → **no duplicate** header values from app + nginx.
- Laravel responses that set other headers (`Content-Type`, `Content-Disposition`, CSP) do **not** omit or override `nosniff`; nginx adds it on the outbound response when applicable.

---

## 3. Laravel Middleware Registration

**File:** `/home/user/myproject/bootstrap/app.php`

### Global / `web` group (lines 34–40)

Appended to `web` only:

1. `AssignCspNonce`
2. `ApplyContentSecurityPolicy`
3. `PreventSensitiveResponseCaching`
4. `RejectSoftDeletedAuthenticatedUser`
5. `RejectExpiredTherapistSubscription`

**None set `nosniff`.**

### Routes **outside** `web` middleware

| Route | Middleware | Laravel `nosniff`? | nginx `nosniff` (Docker)? |
|---|---|---|---|
| `GET /up` | **None** (framework default) | No | Yes (200 OK — Task 22 live probe) |
| `GET /` → redirect `/login` | Default route middleware | No | Yes (302) |
| `POST /csp-violation-report` | Default | No | Yes |

**`/up` trace (Task 22):** Registered in `vendor/laravel/framework/.../ApplicationBuilder.php` (lines 218–237) **without** `Route::middleware('web')`. Observed headers on `GET http://localhost:8080/up` included `Server: nginx/1.27.5` and `X-Content-Type-Options: nosniff` — confirming nginx as source.

---

## 4. Filament Panels — Middleware Stacks

Filament panels define **their own** middleware arrays — they do **not** use the Laravel `web` group alias, but replicate equivalent session/CSRF middleware plus app CSP/cache middleware.

### Admin (`admin-dashboard`)

**File:** `app/Providers/Filament/AdminPanelProvider.php` lines 70–83

| Middleware | Sets `nosniff`? |
|---|---|
| EncryptCookies, StartSession, VerifyCsrfToken, etc. | No |
| AssignCspNonce, ApplyContentSecurityPolicy | No |
| PreventSensitiveResponseCaching | No |

### Physio (`physio-dashboard`)

**File:** `app/Providers/Filament/PhysioPanelProvider.php` lines 80–93 — same pattern.

### Patient (`patient-dashboard`)

**File:** `app/Providers/Filament/PatientPanelProvider.php` lines 50–63 — same pattern.

**Panel coverage conclusion:** All three panels rely on **nginx** for `nosniff`; no panel middleware adds it.

---

## 5. Other Route Groups

| Route group | Path prefix | Middleware | Laravel `nosniff` | nginx (Docker) |
|---|---|---|---|---|
| Fortify login/password | `/login`, `/forgot-password`, etc. | `web` + Turnstile + auth redirects + idempotency (`config/fortify.php:104-109`) | No | Yes |
| Activation | `/activate/{token}` | `web` (`routes/web.php:20-27`) | No | Yes |
| Physio JSON API | `/physio-api/exercises` | `web`, `auth`, `EnsureUserIsPhysioTherapist` (`routes/web.php:53-57`) | No | Yes |
| Livewire update | `POST /livewire/update` | `web` (Livewire default) | No | Yes |
| Livewire upload | `POST /livewire/upload-file` | `web` (Livewire `FileUploadController`) | No | Yes |
| Livewire preview | `GET /livewire/preview-file/{filename}` | `web` (signed URL temp files) | No | Yes |
| Laravel local disk serve | `GET /storage/{path}` | **No explicit middleware** (`FilesystemServiceProvider.php:98-104`; `local` disk `serve: true`) | No | Yes |
| Orphan Volt settings | `routes/settings.php` | **Not loaded** (`bootstrap/app.php` does not require it) | N/A | N/A |
| API routes file | `routes/api.php` | **File does not exist** | N/A | N/A |

---

## 6. File-Serving & Download Routes (HIGH PRIORITY)

### 6.1 Patient / injury documents — R2 signed URL (redirect, not app-proxied)

| Endpoint | Mechanism | App response headers set | `nosniff` on file bytes |
|---|---|---|---|
| Physio `PatientFiles::downloadDocument()` | `redirect()->away($signedUrl)` | Redirect only | **No** — R2 serves file |
| Physio `PatientCaseDetail::downloadCaseDocument()` | Same pattern | Redirect only | **No** — R2 serves file |

**Signed URL generation:**

- `app/Domains/Patients/Services/PatientDocumentService.php` lines 62–68 — `temporaryUrl()` with `ResponseContentDisposition: attachment`
- `app/Domains/Injuries/Services/InjuryDocumentService.php` lines 71–77 — same

**Storage:** `PatientDocumentStorage::DISK = 'r2'` (`config/filesystems.php` lines 64–74).

**Redirect response:** Passes through nginx → **gets nginx `nosniff` on the 302**.  
**Actual document GET:** Browser → Cloudflare R2 endpoint — **outside TheraLink nginx/Laravel**. App code does not set response headers on R2 objects. Prior audit (`docs/[05] Najdi/audits/security-recon-report.md:251`) noted the same.

### 6.2 DomPDF / export downloads — app-proxied (Livewire actions)

All use `response()->streamDownload()` or `response()->download()` with explicit `Content-Type` only — **no** `X-Content-Type-Options` in PHP.

| Panel | Method | File | Content-Type |
|---|---|---|---|
| Patient | `downloadCaseReport()` | `CaseDetail.php:93-112` | `application/pdf` |
| Patient | `downloadSessionReport()` | `CaseDetail.php:115-132` | `application/pdf` |
| Patient | Inline PDF view routes | `PatientPanelProvider.php:68-87` | `application/pdf` + `Content-Disposition: inline` |
| Physio | `exportRecord()` | `PatientProfile.php:702-735` | `application/pdf` |
| Physio | `exportCase()` | `PatientCaseDetail.php:461-490` | `application/pdf` |
| Physio | `exportPdf()` / `exportExcel()` / `exportInactivePatients()` | `Analysis.php:126-163+` | PDF / XLSX |
| Physio | `exportWeekSchedule()` / `exportDayPdf()` | `Appointments.php:1595+` | PDF |
| Physio | `exportPdf()` | `IncomeStatement.php:713-740` | `application/pdf` |
| Admin | `exportExcel()` | `Patients.php:697-705` → `AdminPatientsExport.php:40-44` | XLSX |

**Coverage:** When served via Docker nginx, these responses inherit **nginx `nosniff`** (Laravel does not strip it). Tests assert `Content-Type` / `Content-Disposition` but **never** assert `X-Content-Type-Options`.

### 6.3 Livewire temporary upload preview

- Route: `GET /livewire/preview-file/{filename}` — signed, `web` middleware
- Temp disk: `config/livewire.php:67` → `local`
- Serves staged uploads (including `svg` in `preview_mimes`) before permanent R2 upload
- **Coverage:** nginx adds `nosniff` on preview responses in Docker

### 6.4 Static public assets

- `public/build/*`, `public/js/*`, `public/css/*`, `public/Images/*`, `favicon.*`, `robots.txt`
- Served by nginx `try_files` (static) or PHP front controller
- **Coverage:** nginx server-level `add_header` applies

### 6.5 `public/storage` symlink

- `public` disk: `serve: false` — files symlinked to `public/storage`
- Served as static files by nginx when present
- **Coverage:** nginx `nosniff`

---

## 7. Coverage Table

| Surface | Served by | Laravel sets `nosniff`? | nginx sets `nosniff`? (Docker) | Notes |
|---|---|---|---|---|
| Admin panel pages | nginx → PHP-FPM | No | Yes (2xx/3xx per nginx rules) | Filament custom middleware stack |
| Physio panel pages | nginx → PHP-FPM | No | Yes | Same |
| Patient panel pages | nginx → PHP-FPM | No | Yes | Same |
| Fortify auth pages | nginx → PHP-FPM | No | Yes | `web` group |
| `GET /up` | nginx → PHP-FPM | No | Yes | Outside `web`; Task 22 confirmed |
| `POST /livewire/update` | nginx → PHP-FPM | No | Yes | Export/download actions invoked here |
| Physio API JSON | nginx → PHP-FPM | No | Yes | `web` + auth |
| App-proxied PDF/XLSX exports | nginx → PHP-FPM | No | Yes | Custom headers omit `nosniff`; nginx adds it |
| Patient inline PDF view routes | nginx → PHP-FPM | No | Yes | `PatientPanelProvider` authenticatedRoutes |
| Document download redirect (302) | nginx → PHP-FPM | No | Yes | On redirect response only |
| **R2 signed-URL file GET** | **Cloudflare R2 direct** | **No** | **No** | Bypasses app stack entirely |
| Livewire temp preview | nginx → PHP-FPM | No | Yes | Signed `/livewire/preview-file/...` |
| Laravel `/storage/{path}` (local disk) | nginx → PHP-FPM | No | Yes | Sets CSP sandbox headers, not `nosniff` |
| Static `public/*` assets | nginx static | No | Yes | |
| **`php artisan serve` (local dev)** | **PHP built-in server** | **No** | **No** | No nginx in `composer run dev` |
| Pest/CI tests | In-process HTTP kernel | No | No | No nginx in test harness |
| LogBull `:4005` | Separate container | N/A | N/A | Not TheraLink app |

---

## 8. Gaps & Edge Cases (Facts Only)

1. **Single point of enforcement:** `nosniff` exists in exactly one place — nginx `default.conf`. There is no application-layer fallback if nginx is absent or misconfigured.

2. **R2 document delivery:** User-uploaded patient/injury documents are **not** streamed through Laravel. After `redirect()->away()`, header coverage depends entirely on R2/Cloudflare response headers, not TheraLink nginx.

3. **nginx `add_header` without `always`:** Error responses (4xx/5xx) from PHP-FPM may **not** receive nginx-added `nosniff` under default nginx behavior.

4. **No Laravel middleware on `/up`:** Task 22 established `/up` lacks CSP and cache middleware; same for `nosniff` at app layer — yet nginx still adds it for 200 responses.

5. **Custom download responses do not explicitly include `nosniff`:** All audited `streamDownload()` / `response()` / `response()->download()` calls set `Content-Type` (and sometimes `Content-Disposition`) only. They do not actively add or remove `X-Content-Type-Options`.

6. **No automated test coverage:** Zero test assertions for `X-Content-Type-Options` or `nosniff` in `tests/`.

7. **Prior audit alignment:** `docs/[05] Najdi/audits/security-recon-report.md` (lines 39, 251) recorded nginx global `nosniff` for app responses and noted R2 responses lack explicit app-level `nosniff`.

---

## 9. Explicit Confirmations

### File-download routes (patient documents, case documents)

- **Mechanism:** R2 presigned URL via `Storage::disk('r2')->temporaryUrl()` → browser redirect
- **App-proxied file stream:** **No**
- **App nginx `nosniff` on redirect:** **Yes** (Docker)
- **`nosniff` on actual file bytes:** **Not from TheraLink** — depends on R2

### DomPDF / report download routes

- **Mechanism:** App-proxied `StreamedResponse` / inline `response($pdf->output())`
- **Laravel sets `nosniff`:** **No**
- **nginx adds `nosniff` (Docker):** **Yes** for successful responses passing through nginx

### `/up` (Task 22 cross-reference)

- **Source:** nginx (`docker/nginx/default.conf:10`), confirmed by live response headers in Task 22 (`Server: nginx/1.27.5`, `X-Content-Type-Options: nosniff`)

---

## 10. Code References Index

| Location | Role |
|---|---|
| `docker/nginx/default.conf:9-10` | **Only** `nosniff` configuration in repo |
| `docker-compose.yml:44-55` | nginx service mounts config, exposes :8080 |
| `bootstrap/app.php:16,34-40` | `/up` route; `web` middleware append (no security header middleware) |
| `app/Http/Middleware/ApplyContentSecurityPolicy.php` | CSP only; skips PDF/octet-stream/CSV |
| `app/Http/Middleware/PreventSensitiveResponseCaching.php` | Cache headers only |
| `app/Providers/Filament/*PanelProvider.php` | Panel middleware — no `nosniff` |
| `app/Domains/Patients/Services/PatientDocumentService.php:62-68` | R2 signed URL (attachment) |
| `app/Filament/Physio/Patients/Pages/PatientFiles.php:259-278` | Document download redirect |
| `app/Filament/Patient/Pages/CaseDetail.php:93-132` | PDF stream downloads |
| `app/Providers/Filament/PatientPanelProvider.php:68-87` | Inline PDF view routes |
| `docs/najdi/audits/task-22-recon.md:104-119` | Live `/up` header observation |
| `vendor/laravel/framework/.../ApplicationBuilder.php:218-237` | `/up` registered outside `web` |
| `vendor/laravel/framework/.../FilesystemServiceProvider.php:98-104` | `/storage/{path}` serve route |
| `vendor/livewire/livewire/.../SupportFileUploads.php:33-37` | Livewire upload/preview routes |

---

## Verdict

**`X-Content-Type-Options: nosniff` is not applied globally by Laravel.** It is set **once**, at the **nginx server block** in the Docker stack. For the documented Docker deployment, **most** HTTP responses from the app (panels, auth, Livewire, `/up`, app-proxied PDFs/exports, static assets) receive `nosniff` from nginx — not from application middleware. **Exceptions:** (1) R2 signed-URL file delivery bypasses nginx for the actual file response; (2) runtimes without nginx (`php artisan serve`, in-process tests) receive **no** `nosniff` from this configuration; (3) nginx `add_header` without `always` may not attach the header to all error status codes.
