# SEO/GEO/AEO Technical Recon - 2026-08-22

## A. Crawlability

### 1. `public/robots.txt`

Found: `public/robots.txt` exists.

Full contents (`public/robots.txt:1-4`):

```txt
User-agent: *
Disallow:

Sitemap: https://theralink.app/sitemap.xml
```

Bot handling:

- Googlebot: silent by name; covered only by `User-agent: *`.
- Google-Extended: silent by name; covered only by `User-agent: *`.
- GPTBot: silent by name; covered only by `User-agent: *`.
- OAI-SearchBot: silent by name; covered only by `User-agent: *`.
- ClaudeBot: silent by name; covered only by `User-agent: *`.
- PerplexityBot: silent by name; covered only by `User-agent: *`.

### 2. `public/sitemap.xml`

Found: `public/sitemap.xml` exists as a static file.

Listed public routes:

- `https://theralink.app/home` (`public/sitemap.xml:3-7`)
- `https://theralink.app/about` (`public/sitemap.xml:8-12`)
- `https://theralink.app/contact` (`public/sitemap.xml:13-17`)
- `https://theralink.app/policies` (`public/sitemap.xml:18-22`)

Missing from sitemap, compared with public routes in `routes/web.php`:

- `/` redirect route is not listed (`routes/web.php:20-22`).
- `POST /contact` is not listed (`routes/web.php:34-36`).
- `POST /waiting-list` is not listed (`routes/web.php:38-40`).

### 3. Public route middleware and crawler blocking

Found: public marketing page routes are not behind `auth` middleware or a `verified` gate in `routes/web.php`.

Public route definitions:

- `GET /` redirects to `/home` (`routes/web.php:20-22`).
- `GET /home` uses `HomeController` (`routes/web.php:28-29`).
- `GET /about` renders `public.about` (`routes/web.php:28-30`).
- `GET /policies` renders `public.policies` (`routes/web.php:28-31`).
- `GET /contact` uses `ContactController@show` (`routes/web.php:28-33`).
- `POST /contact` uses `ContactController@store` plus `ProtectContactForm` and `throttle:contact` (`routes/web.php:34-36`).
- `POST /waiting-list` uses `WaitingListController@store` plus `throttle:waiting-list` (`routes/web.php:38-40`).

Expanded middleware stack observed with `php artisan route:list -vv` for public routes:

- `GET /`: `ForceHttpsUrls`, `EncryptCookies`, `AddQueuedCookiesToResponse`, `StartSession`, `ShareErrorsFromSession`, `ValidateCsrfToken`, `SubstituteBindings`, `AssignCspNonce`, `ApplyContentSecurityPolicy`, `PreventSensitiveResponseCaching`, `RejectSoftDeletedAuthenticatedUser`, `RejectExpiredTherapistSubscription`.
- `GET /home`: same stack as `GET /`.
- `GET /about`: same stack as `GET /`.
- `GET /policies`: same stack as `GET /`.
- `GET /contact`: same stack as `GET /`.
- `POST /contact`: same stack as `GET /`, plus `ThrottleRequests:contact` and `ProtectContactForm`.
- `POST /waiting-list`: same stack as `GET /`, plus `ThrottleRequests:waiting-list`.

Not found: no `auth` middleware or `verified` gate on the public marketing GET routes in scope.

### 4. Homepage content requiring client-side rendering

Found: core homepage hero text is present directly in server-rendered Blade:

- Hero feature-card content is defined in PHP arrays in the view (`resources/views/public/home.blade.php:101-139`).
- Hero eyebrow, H1, support copy, and CTAs are direct Blade/HTML (`resources/views/public/home.blade.php:162-183`).

Found: feature descriptions are present in server-rendered Blade data and output:

- Feature titles/copy are defined in `$homeFeatures` (`resources/views/public/home.blade.php:417-475`).
- Feature tabs and captions are rendered in Blade loops (`resources/views/public/home.blade.php:507-573`).

Found: plan preview data is built server-side in `HomeController` and passed to the view (`app/Http/Controllers/PublicSite/HomeController.php:14-19`). The homepage includes a Blade partial for plans (`resources/views/public/home.blade.php:765-768`).

Not found in the scoped homepage Blade: `x-data` or `wire:` usage indicating Alpine/Livewire-only homepage content. The scoped view uses `data-*` attributes for JS behavior, while the text evidence above is already present in Blade.

Scope note: the plan-rendering partial named at `resources/views/public/home.blade.php:768` is `partials.public-subscription-plans`, which is outside the requested `resources/views/public/**` path, so its internal markup was not inspected in this recon.

## B. Metadata

### 5. Titles and meta descriptions per public route

Found:

- `/`: no page metadata on this route; it redirects to `/home` (`routes/web.php:20-22`).
- `/home`: unique `<title>` and unique description are set directly in `resources/views/public/home.blade.php:7-10`.
- `/about`: unique `<title>` and unique description are set directly in `resources/views/public/about.blade.php:7-12`.
- `/policies`: unique `<title>` and unique description are set directly in `resources/views/public/policies.blade.php:7-10`.
- `/contact`: unique `<title>` and unique description are set directly in `resources/views/public/contact.blade.php:7-9`.

Not found: a shared public layout default supplying identical titles/descriptions across these pages. The inspected public pages are standalone HTML documents with per-page metadata.

### 6. Open Graph and Twitter Card tags

Found: Open Graph tags are present per page:

- `/home`: `og:type`, `og:title`, `og:description`, `og:url` (`resources/views/public/home.blade.php:15-18`).
- `/about`: `og:type`, `og:title`, `og:description`, `og:url` (`resources/views/public/about.blade.php:13-19`).
- `/policies`: `og:type`, `og:title`, `og:description`, `og:url` (`resources/views/public/policies.blade.php:12-18`).
- `/contact`: `og:type`, `og:title`, `og:description`, `og:url` (`resources/views/public/contact.blade.php:10-13`).

Not found: `og:image` in `resources/views/public/**`.

Not found: Twitter Card tags in `resources/views/public/**`.

### 7. Canonical URL and redirect handling

Found: canonical tags are present on the inspected public pages:

- `/home`: `<link rel="canonical" href="{{ url('/home') }}">` (`resources/views/public/home.blade.php:14`).
- `/about`: `<link rel="canonical" href="{{ url('/about') }}">` (`resources/views/public/about.blade.php:20`).
- `/policies`: `<link rel="canonical" href="{{ url('/policies') }}">` (`resources/views/public/policies.blade.php:19`).
- `/contact`: `<link rel="canonical" href="{{ url('/contact') }}">` (`resources/views/public/contact.blade.php:14`).

Found: canonical and `og:url` values depend on Laravel `url()`, which uses `APP_URL` via `config/app.php:69`.

Found: `/` redirects to `/home` (`routes/web.php:20-22`).

Not found: explicit `www` to non-`www` redirect handling in `routes/web.php`, `resources/views/public/**`, or `config/app.php`.

Not found: explicit trailing-slash redirect handling in `routes/web.php`, `resources/views/public/**`, or `config/app.php`.

## C. Structured Data (schema.org)

### 8. JSON-LD or microdata in `resources/views/public/**`

Found: JSON-LD is present on the homepage (`resources/views/public/home.blade.php:49-62`):

```blade
{{-- Structured data — SoftwareApplication (TheraLink is practice-management
     software, not a healthcare provider; per the Policies page's own wording). --}}
<script type="application/ld+json" nonce="{{ $cspNonce }}">
{
    "@@context": "https://schema.org",
    "@@type": "SoftwareApplication",
    "name": "TheraLink",
    "url": "{{ url('/home') }}",
    "description": "Physiotherapy practice management software that organises patient records, appointments, sessions, and progress in one connected workspace.",
    "applicationCategory": "MedicalApplication",
    "operatingSystem": "Web",
    "inLanguage": "en"
}
</script>
```

Schema type found: `SoftwareApplication`.

Not found: microdata attributes such as `itemscope`, `itemtype`, or `itemprop` in `resources/views/public/**`.

### 9. Specific schema types in scope

- `Organization`: none found.
- `SoftwareApplication`: found on homepage JSON-LD (`resources/views/public/home.blade.php:49-62`).
- `Product`: none found.
- `FAQPage`: none found.
- `BreadcrumbList`: none found.

## D. Existing FAQ/Q&A Content

### 10. FAQ-style content in scope

Found: informal FAQ-style policy disclosure content exists on the Policies page:

`resources/views/public/policies.blade.php:147-166`:

```blade
<div class="tl-policy-section-heading">
    <h3>Common situations, straight answers</h3>
</div>
<div class="tl-scenario-accordion" aria-label="Security and account situations">
    <details class="tl-scenario-disclosure">
        <summary>Lost or stolen device</summary>
        <p>Nothing is stored on the device. TheraLink runs in the browser, so a lost device exposes nothing on its own. Log in from another machine and, if you&apos;re worried, reset your password — that automatically signs out every other active session.</p>
    </details>
    <details class="tl-scenario-disclosure">
        <summary>Forgotten password</summary>
        <p>Reset via a one-time code sent to your phone or email. Once you set a new password, every other session is signed out automatically.</p>
    </details>
    <details class="tl-scenario-disclosure">
        <summary>A lapsed subscription</summary>
        <p>Your data isn&apos;t touched. Access narrows to your subscription and settings pages until you renew, and you can still request a full export at any time. Nothing is deleted for non-payment.</p>
    </details>
    <details class="tl-scenario-disclosure">
        <summary>Leaving TheraLink</summary>
        <p>You can request a full data export before closing your account. We&apos;ll confirm the right next steps with you so your records are handled clearly and nothing important is lost.</p>
    </details>
</div>
```

Found: question-style headings also appear in scope:

- `resources/views/public/contact.blade.php:36`: `<h1 id="contact-form-heading" class="tl-contact-page-title">How can we help?</h1>`
- `resources/views/public/policies.blade.php:187-188`: `<h2 id="policies-contact-title">Questions about these policies?</h2>` followed by `<p>Contact the TheraLink team with questions about privacy, platform use, or your account.</p>`

Not found: FAQ schema marking any of the FAQ-style content.

## Gaps Summary

- Named AI/search crawler directives are absent from `public/robots.txt`; only `User-agent: *` is present.
- Sitemap omits `/`; it lists `/home` as the homepage destination instead.
- Sitemap does not list public POST endpoints `/contact` and `/waiting-list`.
- `app/Filament/Public/Pages/Home.php` was not found in the running app container.
- The plan preview partial referenced by the homepage is outside the requested `resources/views/public/**` scope and was not inspected.
- No `og:image` tags found in public views.
- No Twitter Card tags found in public views.
- No explicit `www` or trailing-slash redirect handling found in the scoped route/config/view files.
- No `Organization`, `Product`, `FAQPage`, or `BreadcrumbList` schema found in public views.
- Existing FAQ-style content is not marked with FAQ schema.
