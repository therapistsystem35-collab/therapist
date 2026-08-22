# 2026-08-22 i18n Public Pages + Locale Persistence Recon

Phase 4 read-only recon for About, Contact, and Policies i18n expansion, plus persistent-locale design. Includes one applied fix: RTL nav logo clipping (Task 3).

**Scope:** `resources/views/public/about.blade.php`, `contact.blade.php`, `policies.blade.php`, related CSS/JS, routes, and locale middleware. Home lang files and `home.blade.php` were not modified in this pass.

---

## Task 1 — About, Contact, Policies Recon

### 1.1 View inventory

#### About (`resources/views/public/about.blade.php`)

| Partial / component | Path | Notes |
| --- | --- | --- |
| Favicon | `resources/views/partials/favicon.blade.php` | Shared |
| Nav | `resources/views/partials/public-nav.blade.php` | **Reused** — already localized via `lang/*/public/nav.php`; `$locale` defaults to `en` on unprefixed routes |
| Footer | `resources/views/partials/public-footer.blade.php` | **Reused** — already localized via `lang/*/public/footer.php` |
| Heroicons | Package components (`x-heroicon-o-*`) | Icon-only in connection map and cards |
| Page body | Inline in `about.blade.php` | All copy hardcoded English |

**Stylesheets:** `public/css/filament/public/home.css`, `public/css/filament/public/about.css`

**No page-specific JS.**

#### Contact (`resources/views/public/contact.blade.php`)

| Partial / component | Path | Notes |
| --- | --- | --- |
| Favicon | `resources/views/partials/favicon.blade.php` | Shared |
| Nav | `resources/views/partials/public-nav.blade.php` | Reused |
| Footer | `resources/views/partials/public-footer.blade.php` | Reused |
| Phone input | `resources/views/components/phone-country-input-static.blade.php` | Shared with waitlist; has own i18n keys in `waitlist.*` |
| Loader | `resources/views/components/heartbeat-loader.blade.php` | No user-facing strings |
| Heroicons | Package components | Icon-only |
| Page body | Inline in `contact.blade.php` | Hardcoded English |

**Stylesheets:** `home.css`, `contact.css`, `public/css/public/contact-phone-picker.css`

**JS:** `public/js/shared/flag-searchable-select.js` (shared), `public/js/filament/public/contact.js` (contact-only validation UX)

#### Policies (`resources/views/public/policies.blade.php`)

| Partial / component | Path | Notes |
| --- | --- | --- |
| Favicon | `resources/views/partials/favicon.blade.php` | Shared |
| Nav | `resources/views/partials/public-nav.blade.php` | Reused |
| Footer | `resources/views/partials/public-footer.blade.php` | Reused |
| Heroicons | Package components | Icon-only |
| Page body | Inline in `policies.blade.php` | Hardcoded English + embedded JSON-LD |

**Stylesheets:** `home.css`, `policies.css`

**No page-specific JS.**

---

### 1.2 String extraction

Keys below follow `lang/{locale}/public/{section}.php` with section prefix omitted in the “Proposed key” column (e.g. `about.hero_heading` → key `hero_heading` in `about.php`).

#### About — `resources/views/public/about.blade.php`

| Line(s) | Raw string | Proposed key |
| --- | --- | --- |
| 2 | `en` | `seo.html_lang` (reuse pattern from Home) or `about.html_lang` |
| 7 | `About TheraLink \| Physiotherapy Practice Management Software` | `about.meta_title` |
| 11 | `Learn why TheraLink was built…` (description) | `about.meta_description` |
| 14–17 | OG title/description (same as above) | `about.og_title`, `about.og_description` |
| 22–23 | Twitter title/description | `about.twitter_title`, `about.twitter_description` |
| 30 | `TheraLink` (JSON-LD) | Reuse `seo.organization_name` |
| 50 | `About TheraLink` | `about.eyebrow` |
| 51 | `Care works better when everything stays connected.` | `about.hero_heading` |
| 52–54 | Hero lead paragraph | `about.hero_lead` |
| 57 | Availability sentence (physiotherapy first…) | `about.availability_copy` |
| 60 | `Explore the platform` | `about.cta_explore_platform` |
| 61, 258 | `Contact Us` | **Reuse `nav.contact` or `footer.contact`** |
| 68 | Connection map `aria-label` | `about.connection_map_aria_label` |
| 100 | `Patient` | `about.map_patient` |
| 104 | `Therapist` | `about.map_therapist` |
| 107 | `TheraLink` (hub logo alt) | **Reuse `nav.logo_alt`** |
| 111 | `Appointments` | `about.map_appointments` |
| 115 | `Records` | `about.map_records` |
| 119 | `Sessions` | `about.map_sessions` |
| 123 | `Reports` | `about.map_reports` |
| 133 | `What TheraLink organizes` | `about.capabilities_eyebrow` |
| 134 | `The essentials of a practice…` | `about.capabilities_heading` |
| 139–160 | Six sticky-note titles + copy (Appointments, Patient records, Cases and sessions, Reports, Progress, Patient access) | `about.capability_{1..6}_title`, `about.capability_{1..6}_copy` |
| 170 | `Privacy and trust` | `about.trust_eyebrow` |
| 171 | `Technology should strengthen…` | `about.trust_heading` |
| 172–174 | Trust lead paragraph | `about.trust_lead` |
| 182–197 | Three trust cards (Private by design, Auditable activity, Clear permissions) | `about.trust_{1..3}_title`, `about.trust_{1..3}_copy` |
| 207 | `Who it's for` | `about.audience_eyebrow` |
| 208 | `One direction, beginning with physiotherapy.` | `about.audience_heading` |
| 216–231 | Three audience cards (Solo therapists, Growing practices, Multi-therapist clinics) | `about.audience_{1..3}_title`, `about.audience_{1..3}_copy` |
| 236 | `Current availability` | `about.availability_label` |
| 237 | Availability note paragraph | `about.availability_note` |
| 251 | `Start a conversation` | `about.final_eyebrow` |
| 252 | `Want to learn more about TheraLink?` | `about.final_heading` |
| 253–255 | Final copy paragraph | `about.final_copy` |
| 259 | `Back to Home` | `nav.back_to_home` (new shared key) |

#### Contact — `resources/views/public/contact.blade.php`

| Line(s) | Raw string | Proposed key |
| --- | --- | --- |
| 2 | `en` | `contact.html_lang` |
| 7 | `Contact Us \| TheraLink` | `contact.meta_title` |
| 9 | Meta description | `contact.meta_description` |
| 11–17 | OG/Twitter meta | `contact.og_*`, `contact.twitter_*` |
| 24 | `TheraLink` (JSON-LD) | Reuse `seo.organization_name` |
| 51 | `Contact` | `contact.eyebrow` |
| 52 | `How can we help?` | `contact.page_title` |
| 53 | Header lead | `contact.header_lead` |
| 70 | `Email {{ $contactEmail }}` (link prefix) | `contact.error_email_prefix` + dynamic email |
| 86 | `Please check the highlighted fields.` | `contact.validation_summary_heading` |
| 91–96 | Field labels in validation summary map | Reuse form label keys below |
| 113 | Honeypot `Leave this field empty` | `contact.honeypot_label` |
| 119 | `Name` | `contact.name_label` |
| 142 | `Email` | `contact.email_label` |
| 167 | `Phone number` | `contact.phone_label` |
| 167 | `Optional` | `contact.optional_label` |
| 185 | `Enquiry type` | `contact.enquiry_type_label` |
| 194 | `Choose an enquiry type` | `contact.enquiry_type_placeholder` |
| 196 | `{{ $label }}` from enum | See dynamic section — `ContactEnquiryType::label()` |
| 209 | `Subject` | `contact.subject_label` |
| 231 | `Message` | `contact.message_label` |
| 252–253 | Privacy note + `Privacy` link | `contact.privacy_note`, link text reuse `nav.policies` or `contact.privacy_link` |
| 260 | `Send message` | `contact.submit_label` |
| 267 | `Details` | `contact.aside_eyebrow` |
| 268 | `Also useful` | `contact.aside_heading` |
| 276 | `Email` | `contact.aside_email_title` |
| 286–287 | Account access block | `contact.aside_access_title`, `contact.aside_access_copy` |
| 296–297 | Response time block | `contact.aside_response_title`, `contact.aside_response_copy` |

**Contact — backend / request strings (not in Blade)**

| File:line | Raw string | Proposed key |
| --- | --- | --- |
| `ContactController.php:23` | Rate limit message | `contact.rate_limit_message` |
| `ContactController.php:27-28` | Send failure message (includes email) | `contact.failure_message` |
| `ContactController.php:76` | Success flash | `contact.success_message` |
| `ContactSubmissionRequest.php:46-51` | Custom validation messages | `contact.validation_*` |
| `ContactEnquiryType.php:18-28` | Eight enquiry type labels | `contact.enquiry_type_{value}` or enum-driven lang map |
| Laravel default validation | Required/min/max messages for name, email, etc. | `contact.validation_*` (override in FormRequest) |

**Contact — `public/js/filament/public/contact.js`**

| Line(s) | Raw string | Proposed key |
| --- | --- | --- |
| 8 | `Enter at least 2 characters for the name.` | `contact.js.name_min` |
| 15–16 | Email validation messages | `contact.js.email_required`, `contact.js.email_invalid` |
| 23 | Phone min digits | `contact.js.phone_min` |
| 30 | Enquiry type required | `contact.js.enquiry_type_required` |
| 37 | Subject min | `contact.js.subject_min` |
| 44 | Message min (20 chars) | `contact.js.message_min` |
| 71, 218 | `Send message` / `Sending…` | Reuse `contact.submit_label`, `contact.submitting` |
| 157 | `Looks good.` | `contact.js.field_valid` |

**Contact — shared phone component** (already keyed under `waitlist.*`; reuse or alias for contact context)

#### Policies — `resources/views/public/policies.blade.php`

Policies is long-form legal copy. Keys grouped by section; each bullet maps to one translation key unless noted.

| Line(s) | Content | Proposed key prefix |
| --- | --- | --- |
| 2, 7–23 | HTML lang + meta/OG/Twitter/canonical | `policies.meta_*`, `policies.html_lang` |
| 29 | JSON-LD `TheraLink` | Reuse `seo.organization_name` |
| 46 | Visually hidden H1 `Policies & Legal` | `policies.page_title` |
| 52–56 | At a glance eyebrow, heading, lead | `policies.glance_*` |
| 64–86 | Four glance cards (What we collect, How records are protected, Software not a provider, Privacy questions) | `policies.glance_{1..4}_title`, `policies.glance_{1..4}_copy` |
| 86 | `contact form` link text | Reuse `nav.contact` or `contact.page_title` |
| 95–99 | Security band eyebrow, heading, lead | `policies.security_*` |
| 104 | `How your data is protected` | `policies.protection_heading` |
| 106 | Protection list `aria-label` | `policies.protection_list_aria_label` |
| 112–159 | Six protection items (Isolation, Encryption…, Access and logging…, Private storage, Patient consent…, Full portability…) | `policies.protection_{1..6}_title`, `policies.protection_{1..6}_copy` |
| 164 | `Common situations, straight answers` | `policies.scenarios_heading` |
| 166–204 | FAQ JSON-LD (4 Q&A pairs) | Mirror keys `policies.faq_{1..4}_question`, `policies.faq_{1..4}_answer` |
| 206 | Accordion `aria-label` | `policies.scenarios_aria_label` |
| 208–221 | Four `<details>` summaries + bodies (same text as FAQ) | Same FAQ keys |
| 226 | `What we won't do` | `policies.wont_do_heading` |
| 229–232 | Four checklist items | `policies.wont_do_{1..4}` |
| 242–244 | Contact band eyebrow, heading, copy | `policies.contact_*` |
| 247 | `Contact Us` | **Reuse `nav.contact`** |
| 248 | `Back to Home` | **`nav.back_to_home`** (new shared key) |

---

### 1.3 Proposed translation files

| File | Approx. keys | Notes |
| --- | --- | --- |
| `lang/{locale}/public/about.php` | ~45 | Page SEO + all about body copy |
| `lang/{locale}/public/contact.php` | ~55 | Page SEO, form, aside, flash, validation, JS strings, enquiry types |
| `lang/{locale}/public/policies.php` | ~55 | Page SEO + all policy prose + FAQ |

**Reuse existing keys (do not duplicate):**

| String | Reuse |
| --- | --- |
| `Contact Us` | `nav.contact` / `footer.contact` |
| `TheraLink` (logo alt) | `nav.logo_alt` |
| `Home`, `About`, `Policies`, `Contact`, `Sign in` (nav/footer) | Already in `nav.php` / `footer.php` |
| Phone picker placeholders | `waitlist.country_select_placeholder`, etc. |
| Organization name in JSON-LD | `seo.organization_name` |

**New shared nav key recommended:** `nav.back_to_home` → used on About, Policies, and likely Contact error states.

**Enquiry types:** Either add eight keys to `contact.php` or teach `ContactEnquiryType::label()` to read from lang when on public site (Phase 5 decision).

---

### 1.4 CSS directional audit

Carried forward from Home recon (`2026-08-22-i18n-ar-en-recon.md` §4). Re-scanned page-specific files; classifications unchanged unless noted.

#### `public/css/filament/public/about.css`

| File:line | Hit | Classification |
| --- | --- | --- |
| 321, 325, 337, 349, 684, 694–695, 712, 716, 892, 896, 901, 905, 918 | `left`/`right` on connection-map nodes, decorative orbs, final CTA connector | **needs manual review** — absolute positions define diagram layout; mirroring may require paired RTL rules, not blind logical conversion |
| 331–332, 343–344, 355, 500, 506 | `left: 50%`, `translateX(-50%)` centering/rotation on map nodes and sticky notes | **needs manual review** — centering transforms; `translateX(-50%)` is symmetric but sticky rotation may look wrong in RTL |

No new hits beyond Home recon. About page diagram is the highest-risk RTL surface on these three pages.

#### `public/css/filament/public/contact.css`

| File:line | Hit | Classification |
| --- | --- | --- |
| 137 | `margin-left: 0.25rem` on `.tl-contact-optional` | **safe** → `margin-inline-start` |
| 167 | `padding-right: 2rem` on select | **safe** → `padding-inline-end` |
| 170 | `background-position: right 0.75rem center` (chevron) | **needs manual review** — may need `left` position or `scaleX(-1)` on icon in RTL |
| 289 | `left: -10000px` (honeypot/offscreen) | **needs manual review** — standard a11y offscreen pattern; logical `inset-inline-start` usually fine |
| 321, 328 | `border-left` on alerts | **safe** → `border-inline-start` |
| 351 | `padding-left: 1.1rem` on validation list | **safe** → `padding-inline-start` |

#### `public/css/filament/public/policies.css`

| File:line | Hit | Classification |
| --- | --- | --- |
| 121, 187, 1095, 1099, 1211 | `border-left` | **safe** → `border-inline-start` |
| 551 | `padding-left: 1.25rem` | **safe** → `padding-inline-start` |
| 684 | `right: 0.25rem` on accordion `summary::after` | **needs manual review** → `inset-inline-end` likely correct |
| 740 | `left: 0` | **needs manual review** — context-dependent anchor |
| 825 | `text-align: left` | **safe** → `text-align: start` |

All three pages also load `home.css` (nav/footer/shared tokens). Nav directional fixes from Home Phase 2 largely apply; Task 3 below adds RTL logo rules in `home.css`.

---

### 1.5 JS hardcoded strings

| File | Scope | User-facing strings |
| --- | --- | --- |
| `public/js/filament/public/contact.js` | Contact page only | 10 strings — see §1.2 table |
| `public/js/shared/flag-searchable-select.js` | Shared (contact + waitlist) | Already fed via `waitlist.*` / Home `TL_I18N` on waitlist; contact page needs its own injection or shared public i18n blob in Phase 5 |
| `public/js/filament/public/public-nav.js` | All public pages | Already uses `TL_I18N` on Home only; About/Contact/Policies do not inject `TL_I18N` today |

**No dedicated JS for About or Policies.**

---

### 1.6 Dynamic / DB / config-driven content

| Source | Where used | i18n treatment |
| --- | --- | --- |
| `config('contact.to_email')` | Contact error/success, policies mailto links, footer | **Stay untranslated** (email address) |
| `config('contact.phone_e164')`, `phone_display` | Footer (via partial) | **Stay untranslated** |
| `config('contact.instagram_url')` | Footer | URL untranslated; label already in `footer.instagram` |
| `$contactEmail` from `ContactPageData` | Contact blade | Same as config email |
| `ContactEnquiryType::options()` | Contact `<select>` | Labels need translation (enum today) |
| `$errors->first()` / session flashes | Contact form | Server messages need lang keys |
| Session `contact_success`, `contact_error` | ContactController | Need lang keys |
| Hardcoded canonical/OG URLs | All three pages | Phase 5: locale-prefixed URLs |

No subscription-plan-style DB content on these pages.

---

### 1.7 Numeric content inventory

| Location | Numeric content | Eastern-Indic treatment |
| --- | --- | --- |
| Contact form | `minlength`/`maxlength` attrs: 2, 120, 254, 30, 3, 150, 20, 5000 | Validation messages interpolating limits → `PublicTranslator` when implemented for contact |
| Contact aside | “two business days” | Static prose in translation file — write with Eastern-Indic digits in AR copy |
| Contact JS | “2 characters”, “7 digits”, “3 characters”, “20 characters” | Client-side: mirror Home `tlConvertDigits()` when contact gets `TL_I18N` |
| About / Policies | Step numbers, counts in prose | Minimal; mostly static English words (“four checklist items”) — no dynamic `:max` placeholders today |
| Phone placeholders | `+961…`, `81 234 567` | **Western digits only** (same precedent as Home waitlist) |

---

### 1.8 Route inventory

**Current routes** (`routes/web.php`):

| Path | Name | Middleware | Locale |
| --- | --- | --- | --- |
| `/` | `home` | — | 301 → `/en/home` |
| `/home` | — | — | 301 → `/en/home` |
| `/{locale}/home` | `public.home` | `SetPublicLocale` | `en\|ar` |
| `/about` | `about` | `web` | None — always default locale |
| `/policies` | `policies` | `web` | None |
| `/contact` GET | `contact.show` | `web` | None |
| `/contact` POST | `contact.store` | `web`, `ProtectContactForm`, throttle | None |

**Internal references needing locale prefix in Phase 5:**

| File | References |
| --- | --- |
| `partials/public-nav.blade.php:24–26, 67–69` | `url('/about')`, `url('/policies')`, `url('/contact')` |
| `partials/public-footer.blade.php:15–17` | Same |
| `public/home.blade.php` | `url('/contact')` (hero, getting started, CTA) |
| `partials/public-subscription-plans.blade.php` | `url('/contact')` |
| `public/about.blade.php:60–61, 258–259` | `url('/home')`, `url('/contact')` — `/home` redirects to `/en/home` today |
| `public/contact.blade.php:253` | `url('/policies')#privacy` |
| `public/policies.blade.php:86, 247–248` | `url('/contact')`, `url('/home')` |
| `resources/views/auth/login.blade.php:27, 150` | `url('/home')`, `route('contact.show')` |
| `public/sitemap.xml` | `/home`, `/about`, `/contact`, `/policies` (legacy unprefixed URLs) |

**Active-state checks** in nav use `request()->is('about')` etc. — will need `routeIs` or locale-aware patterns after prefixing.

**Nav locale toggle** (`public-nav.blade.php:7–10`) builds URL from `route('public.home', ['locale' => $alternateLocale])` only — on About/Contact/Policies it always toggles to the other locale’s **Home**, not the equivalent page. Phase 5 should preserve path when switching locale.

---

## Task 2 — Persistent Locale (proposal only)

### 2.1 Current locale determination (file:line)

| Step | Behavior | Location |
| --- | --- | --- |
| Root entry | `GET /` → 301 redirect to `/en/home` | `routes/web.php:22–24` |
| Legacy home | `GET /home` → 301 redirect to `/en/home` | `routes/web.php:26` |
| Locale route group | Prefix `{locale}` where `locale` ∈ `en\|ar` | `routes/web.php:33–38` |
| Middleware | Reads `$request->route('locale')`, aborts 404 if unsupported, `App::setLocale($locale)`, shares `$locale` + `$direction` with views | `SetPublicLocale.php:18–29` |
| Home only | Only `/{locale}/home` uses `SetPublicLocale` today | `routes/web.php:37` |
| Nav toggle | Swaps `en↔ar`, links to `route('public.home', ['locale' => $alternateLocale])` + query string | `public-nav.blade.php:2–10, 29–36` |
| About/Contact/Policies | No locale segment; `app()->getLocale()` stays default (`en` from `config/app.php`) | Routes outside locale group |
| Blade on Home | `dir="{{ $direction }}"`, `lang="{{ __('public/seo.html_lang') }}"` | `home.blade.php` (not modified here) |

### 2.2 Gap

Locale is **URL-only** on Home. There is **no cookie, session, or Accept-Language** persistence. A user who switches to Arabic on `/ar/home` and later visits `/`, `/about`, or an unprefixed bookmark gets English again. About/Contact/Policies never receive Arabic copy even if nav strings were translated, because those routes do not run `SetPublicLocale`.

### 2.3 Proposed mechanism (implementation deferred)

**Cookie:** `tl_locale` (explicit name; no collision with Laravel session cookie `{app-name}-session` from `config/session.php:130–132`).

| Property | Value |
| --- | --- |
| Set when | Any request resolves to a supported locale via URL `{locale}` segment; **overwritten** when user clicks nav locale toggle |
| Value | `en` or `ar` |
| Expiry | 1 year (`Max-Age=31536000` or `expires`) |
| Path | `/` |
| HttpOnly | `false` not required for locale; `SameSite=Lax` |
| Secure | `true` in production |

**Redirect logic for locale-less entry points:**

1. Request hits `/`, `/home`, `/about`, `/contact`, `/policies`, or other legacy unprefixed public paths.
2. Middleware (see placement below) reads `tl_locale` cookie; if valid (`en|ar`), 301/302 to `/{cookie-locale}{path}` (e.g. `/about` → `/ar/about`).
3. If no cookie, fall back to `en` (matches current `/` → `/en/home` behavior).

**Explicit locale in URL stays authoritative:**

- `GET /ar/home` always serves Arabic regardless of cookie.
- After response, set/update `tl_locale=ar` so the *next* locale-less visit follows Arabic.

**Nav toggle:** Continue to set cookie explicitly when user chooses a locale (same value as target URL segment).

**Where to implement:**

- **Option A (recommended):** Extend `SetPublicLocale` into two responsibilities split across middleware:
  - `ResolvePublicLocale` (early, global web stack): cookie read + redirect for locale-less public paths.
  - `SetPublicLocale` (route group): validate segment, set app locale, write cookie.
- **Option B:** Single middleware on all public routes with internal branching.

Register redirect middleware **before** route resolution for bare paths, or as dedicated routes that only redirect.

**Filament / auth interaction:** No naming collision with `{app-name}-session`. Locale cookie is public-site only; Filament panels use separate paths (`admin-dashboard`, `physio-dashboard`) and should **not** read `tl_locale`. Confirm no global middleware applies locale to panel routes.

**Caching implications:**

- `PreventSensitiveResponseCaching` applies `Cache-Control: no-store, no-cache…` to `public.home` route, `/home`, `/contact`, `/csrf-token`, and sensitive dashboards (`PreventSensitiveResponseCaching.php:38–84`).
- About and Policies are **not** in `PUBLIC_FORM_PATHS`; they may be cached by browsers/CDN unless headers added later.
- **Risk:** If a CDN caches a **301 from `/` → `/en/home`** without `Vary: Cookie`, users with `tl_locale=ar` could get wrong redirect. Mitigation: include `Vary: Cookie` on locale-redirect responses, or use **302** for cookie-driven redirects; keep **301** only for canonical locale-less → default-English if product accepts that.
- Home waiting-list test confirms no-store on localized home (`WaitingListFormTest`); contact show likely inherits contact path rule if added to middleware list in Phase 5.

---

## Task 3 — RTL nav logo fix (applied)

### 3.1 Location

- Markup: `resources/views/partials/public-nav.blade.php:16–19` — `.tl-nav__logo` > `.tl-nav__logo-crop` > `.tl-nav__logo-img`
- CSS: `public/css/filament/public/home.css:531–577` (desktop), `:2381–2390` (mobile `@media`)

### 3.2 Root cause

The logo image is **scaled 2×** inside a fixed-width crop box with `overflow: hidden`:

```css
.tl-nav__logo-crop { width: 10.75rem; overflow: hidden; }
.tl-nav__logo-img { transform: scale(2.1); transform-origin: left center; }
```

`transform-origin: left center` anchors scaling to the **physical left** edge of the image. In LTR this reveals the intended portion of the wide logo asset. In RTL (`dir="rtl"` on `<html>` from Home), the nav places the logo on the inline-start (right) side, but the transform still expands toward the physical left — clipping the visible mark inside `.tl-nav__logo-crop`.

Contributing factor: `.tl-nav__logo-crop { justify-content: flex-start }` aligns content to physical start of the flex container; in RTL the scaled image grows away from the visible window.

**Not** caused by: `/home` → `/en/home` redirect (Task 1 Phase 2 item was cache headers, unrelated).

### 3.3 Fix applied (CSS only)

**File:** `public/css/filament/public/home.css`

```diff
 .tl-nav__logo-img {
     transform: scale(2.1);
     transform-origin: left center;
 }

+html[dir="rtl"] .tl-nav__logo-crop {
+    justify-content: flex-end;
+}
+
+html[dir="rtl"] .tl-nav__logo-img {
+    transform-origin: right center;
+}

 @media (...) {
     .tl-nav__logo-img {
         transform: scale(2);
         transform-origin: left center;
     }
+
+    html[dir="rtl"] .tl-nav__logo-img {
+        transform-origin: right center;
+    }
 }
```

### 3.4 Verification

- **Code review:** RTL rules mirror LTR scaling anchor to the inline-start edge of the crop box.
- **Automated:** `tests/Feature/Public/HomeI18nTest.php` — `it renders real arabic copy on the arabic public home route` asserts `/ar/home` returns 200 with `dir="rtl"` and Arabic nav copy (`الرئيسية`). Passes after fix.
- **CSS presence:** Confirmed `html[dir="rtl"] .tl-nav__logo-img` rules present in deployed `home.css` inside container.

Manual visual check on `/ar/home` recommended in browser for Najdi sign-off (no HTTP server in CLI test environment).

---

## STOP GATE — Phase 5 prerequisites

| Item | Status |
| --- | --- |
| About/Contact/Policies recon | Complete (this doc) |
| Persistent locale proposal | Complete (§2.3 — not implemented) |
| RTL nav logo fix | **Applied** in `home.css` |
| About/Contact/Policies lang files | **Not created** — awaiting sign-off |
| Route `{locale}` prefixes for three pages | **Not implemented** |
| Persistent locale middleware/cookie | **Not implemented** |

**Awaiting Najdi sign-off** before Phase 5 implementation.
