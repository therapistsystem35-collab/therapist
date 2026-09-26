# SEO / AEO / GEO Audit — Public Marketing Site

**Phase:** 1 — Recon only (no code changes)  
**Date:** 2026-09-13  
**Scope:** `/home`, `/about`, `/contact`, `/policies`; `resources/views/public/`; `routes/web.php` public group; related lang files and static assets.

**Note:** No `app/Filament/Public/` directory exists in this repository. Public UI lives under `resources/views/public/` and static assets under `public/css/filament/public/`.

---

## Home (`/en/home`, `/ar/home`)

| Check | EN | AR |
|-------|----|----|
| **1. Meta title** | Present. Source: `lang/en/public/seo.php` → `title`. Value: `Physiotherapy Practice Management Software \| TheraLink`. **54 chars** (within ~50–60 guideline). Unique vs other pages. | Present. Source: `lang/ar/public/seo.php` → `title`. Value: `برنامج إدارة عيادات العلاج الفيزيائي \| TheraLink`. **48 chars**. Unique vs other pages. |
| **1. Meta description** | Present. Source: `lang/en/public/seo.php` → `description`. Value: `Physiotherapy practice management software for clinics in Lebanon. TheraLink organises patient records, appointments, sessions, and progress in one connected workspace.` **168 chars** (exceeds common 155–160 SERP truncation threshold). Not duplicated on other pages. | Present. Source: `lang/ar/public/seo.php` → `description`. **140 chars**. Not duplicated on other pages. |
| **2. Canonical** | Present in `resources/views/public/home.blade.php:19`. Resolves to `{APP_URL}/en/home` via `url('/'.($locale ?? 'en').'/home')`. Correct per locale when `APP_URL` matches deployment host. | Present. Same blade. Resolves to `{APP_URL}/ar/home`. |
| **3. Hreflang** | Present in `home.blade.php:20–22`. `en` → `/en/home`, `ar` → `/ar/home`, `x-default` → `/en/home`. Reciprocal pairs match sitemap. | Same tags on both locale responses (standard pattern). |
| **4. Open Graph / Twitter** | Present. OG: `type=website`, title/description from `public/seo.og_*`, `url` = canonical, `locale=en_US`, alternate `ar_SA`, `site_name=config('app.name','TheraLink')`, image `Images/homepage.webp` (1672×941). Twitter: `summary_large_image`, title/description/image mirror OG. | Same structure; `og:locale=ar_SA`, alternate `en_US`. Title/description from AR `seo.php` (localized). Image same as EN. |
| **5. JSON-LD** | **SoftwareApplication** (`home.blade.php:81–91`): `name` = `TheraLink` (via `seo.schema_name`), `url` = locale home URL, `description`, `applicationCategory=MedicalApplication`, `operatingSystem=Web`, `inLanguage` = locale. **Organization** (`home.blade.php:93–102`): `name` = `TheraLink`, `url` = `config('app.url')`, `logo` = `Images/Logo-dashboards.webp`, **`sameAs`: `[]` (empty)**. | Same schema types; `inLanguage` = `ar`; copy from AR lang file. **`sameAs`: `[]` (empty)**. |
| **6. robots.txt** | Site-wide — see [Section: robots.txt](#robotstxt). Public `/en/home` and `/ar/home` are **not** disallowed. AI crawlers listed; public pages allowed. | Same. |
| **7. sitemap.xml** | Site-wide — see [Section: sitemap.xml](#sitemapxml). Home URLs included (2 of 8). **Hardcoded** `https://theralink.cloud`; not generated from Laravel routes. | Same. |
| **9. FAQPage schema** | **Absent** on Home. | **Absent** on Home. |

**View:** `resources/views/public/home.blade.php`  
**Route:** `Route::get('/home', HomeController::class)->name('public.home')` in `routes/web.php:40`

---

## About (`/en/about`, `/ar/about`)

| Check | EN | AR |
|-------|----|----|
| **1. Meta title** | Present. `lang/en/public/about.php` → `meta_title`: `About TheraLink \| Physiotherapy Practice Management Software`. **60 chars** (at upper limit). Unique. | Present. `lang/ar/public/about.php` → `meta_title`: `عن TheraLink \| برنامج إدارة عيادات العلاج الفيزيائي`. **51 chars**. Unique. |
| **1. Meta description** | Present. **161 chars** (slightly over 160). Includes Lebanon + physiotherapy context. Unique. | Present. **157 chars**. Unique. |
| **2. Canonical** | Present `about.blade.php:34`. `{APP_URL}/en/about`. | Present. `{APP_URL}/ar/about`. |
| **3. Hreflang** | Present `about.blade.php:35–37`. Reciprocal `en`/`ar`, `x-default` → EN. Matches sitemap. | Same. |
| **4. Open Graph / Twitter** | Present. Same image (`homepage.webp`), localized title/description from `about.og_*` / `twitter_*`. | Present. Localized AR og/twitter title/description. |
| **5. JSON-LD** | **Organization** only (`about.blade.php:38–47`): `name`: `"TheraLink"` (hardcoded), `url`, `logo`, **`sameAs`: `[]` (empty)**. No SoftwareApplication. | Same. **`sameAs`: `[]` (empty)**. |
| **6. robots.txt** | Not disallowed. | Not disallowed. |
| **7. sitemap.xml** | Included (`/en/about`, `/ar/about`). Hardcoded domain. | Same. |
| **9. FAQPage schema** | **Absent**. | **Absent**. |

**View:** `resources/views/public/about.blade.php`  
**Route:** `Route::view('/about', 'public.about')->name('about')` in `routes/web.php:41`

---

## Contact (`/en/contact`, `/ar/contact`)

| Check | EN | AR |
|-------|----|----|
| **1. Meta title** | Present. `Contact Us \| TheraLink`. **22 chars** (short; no category/disambiguation in title). Unique. | Present. `اتصل بنا \| TheraLink`. **20 chars**. Unique vs EN. |
| **1. Meta description** | Present. **112 chars**. Mentions “Contact TheraLink about…” — no Lebanon/physiotherapy disambiguation. Unique. | Present. **138 chars**. Unique. |
| **2. Canonical** | Present `contact.blade.php:28`. `{APP_URL}/en/contact`. | Present. `{APP_URL}/ar/contact`. |
| **3. Hreflang** | Present `contact.blade.php:29–31`. Reciprocal + `x-default` → EN. | Same. |
| **4. Open Graph / Twitter** | Present. Localized via `contact.og_*` / `twitter_*` (EN strings). | **Issue:** `lang/ar/public/contact.php` lines 7–10 keep **`og_title` / `twitter_title` as English** `Contact Us \| TheraLink` while `meta_title` is Arabic. OG/twitter descriptions are Arabic. Image: `homepage.webp`. |
| **5. JSON-LD** | **Organization** only (`contact.blade.php:32–41`): `name`: `"TheraLink"`, **`sameAs`: `[]` (empty)**. | Same. **`sameAs`: `[]` (empty)**. |
| **6. robots.txt** | Not disallowed. | Not disallowed. |
| **7. sitemap.xml** | Included. Hardcoded domain. | Same. |
| **9. FAQPage schema** | **Absent**. | **Absent**. |

**View:** `resources/views/public/contact.blade.php`  
**Route:** `Route::get('/contact', [ContactController::class, 'show'])->name('contact.show')` in `routes/web.php:43`

---

## Policies (`/en/policies`, `/ar/policies`)

| Check | EN | AR |
|-------|----|----|
| **1. Meta title** | Present. `Policies & Legal \| TheraLink`. **28 chars**. Unique vs Home/About/Contact. | Present. **Same English string** `Policies & Legal \| TheraLink` in `lang/ar/public/policies.php:5` — **not localized** for AR `<title>`. |
| **1. Meta description** | Present. **117 chars**. Unique. | Present. **111 chars** (Arabic). Unique. |
| **2. Canonical** | Present `policies.blade.php:33`. `{APP_URL}/en/policies`. | Present. `{APP_URL}/ar/policies`. |
| **3. Hreflang** | Present `policies.blade.php:34–36`. Reciprocal + `x-default`. | Same. |
| **4. Open Graph / Twitter** | Present. Localized EN strings. | **Issue:** `og_title`, `twitter_title`, `og_description`, `twitter_description` in `lang/ar/public/policies.php:7–10` are **English** (same as EN file), while `meta_description` is Arabic. |
| **5. JSON-LD** | **Organization** in `<head>` (`policies.blade.php:37–46`): **`sameAs`: `[]` (empty)**. **FAQPage** in body (`policies.blade.php:189–227`): 4 Question/Answer pairs from `public/policies.faq_*` keys. | Same schema; FAQ Q&A text from AR lang file. **`sameAs`: `[]` (empty)**. |
| **6. robots.txt** | Not disallowed. | Not disallowed. |
| **7. sitemap.xml** | Included. Hardcoded domain. | Same. |
| **9. FAQPage schema** | **Present** — 4 Q&A pairs (see [Section 10](#10-faqpage-schema)). | **Present** — same 4 keys, localized answers. |

**View:** `resources/views/public/policies.blade.php`  
**Route:** `Route::view('/policies', 'public.policies')->name('policies')` in `routes/web.php:42`

---

## 8. Google Search Console / Bing Webmaster verification

| Provider | Meta tag in Blade/views | Verification file in `public/` | Result |
|----------|-------------------------|----------------------------------|--------|
| Google Search Console | **Not found** — no `google-site-verification` in `resources/` or PHP lang files | **Not found** — no `google*.html` in `public/` | **Absent** |
| Bing Webmaster | **Not found** — no `msvalidate.01` or `bing-site-verification` | **Not found** | **Absent** |

Repo-wide search (`*.php`, `*.blade.php`, `*.html`, `*.txt`, `*.xml`) returned no verification strings.

---

## 10. FAQPage schema (detail)

| Page | Locale | Present? | Q&A count | Source |
|------|--------|----------|-----------|--------|
| Home | EN / AR | No | 0 | — |
| About | EN / AR | No | 0 | — |
| Contact | EN / AR | No | 0 | — |
| Policies | EN | Yes | **4** | `resources/views/public/policies.blade.php:189–227` |
| Policies | AR | Yes | **4** | Same block; questions/answers from `lang/ar/public/policies.php` `faq_*` keys |

**Questions (EN keys):**

1. `faq_1_question` — Lost or stolen device  
2. `faq_2_question` — Forgotten password  
3. `faq_3_question` — A lapsed subscription  
4. `faq_4_question` — Leaving TheraLink  

FAQ JSON-LD is emitted in the **page body** (not `<head>`), below the “Common situations” heading.

---

## 11. llms.txt and AI-crawler-facing files

| File | Location checked | Result |
|------|------------------|--------|
| `llms.txt` | Project root, `public/` | **Not found** |
| `ai.txt` | Project root, `public/` | **Not found** |
| Other AI-facing manifest | — | **None** |

---

## robots.txt

**Path:** `public/robots.txt` (static file)

```
User-agent: *
Disallow: /admin-dashboard
Disallow: /physio-dashboard
Disallow: /patient-dashboard
Disallow: /login
Disallow: /forgot-password
Disallow: /reset-password
Disallow: /activate
Disallow: /livewire
Disallow: /physio-api

User-agent: Googlebot
Disallow: /admin-dashboard
Disallow: /physio-dashboard
Disallow: /patient-dashboard
Disallow: /login
Disallow: /forgot-password
Disallow: /reset-password
Disallow: /activate
Disallow: /livewire
Disallow: /physio-api

User-agent: Google-Extended
Disallow: /admin-dashboard
Disallow: /physio-dashboard
Disallow: /patient-dashboard
Disallow: /login
Disallow: /forgot-password
Disallow: /reset-password
Disallow: /activate
Disallow: /livewire
Disallow: /physio-api

User-agent: GPTBot
Disallow: /admin-dashboard
Disallow: /physio-dashboard
Disallow: /patient-dashboard
Disallow: /login
Disallow: /forgot-password
Disallow: /reset-password
Disallow: /activate
Disallow: /livewire
Disallow: /physio-api

User-agent: OAI-SearchBot
Disallow: /admin-dashboard
Disallow: /physio-dashboard
Disallow: /patient-dashboard
Disallow: /login
Disallow: /forgot-password
Disallow: /reset-password
Disallow: /activate
Disallow: /livewire
Disallow: /physio-api

User-agent: ClaudeBot
Disallow: /admin-dashboard
Disallow: /physio-dashboard
Disallow: /patient-dashboard
Disallow: /login
Disallow: /forgot-password
Disallow: /reset-password
Disallow: /activate
Disallow: /livewire
Disallow: /physio-api

User-agent: PerplexityBot
Disallow: /admin-dashboard
Disallow: /physio-dashboard
Disallow: /patient-dashboard
Disallow: /login
Disallow: /forgot-password
Disallow: /reset-password
Disallow: /activate
Disallow: /livewire
Disallow: /physio-api

Sitemap: https://theralink.cloud/sitemap.xml
```

**Blocked (all user-agents):** `/admin-dashboard`, `/physio-dashboard`, `/patient-dashboard`, `/login`, `/forgot-password`, `/reset-password`, `/activate`, `/livewire`, `/physio-api`

**Allowed (implicit):** `/en/home`, `/ar/home`, `/en/about`, `/ar/about`, `/en/contact`, `/ar/contact`, `/en/policies`, `/ar/policies`, static assets, etc.

**AI crawlers:** `Google-Extended`, `GPTBot`, `OAI-SearchBot`, `ClaudeBot`, `PerplexityBot` are **present** with the **same disallow list** as Googlebot — they do **not** block public marketing paths.

**Not listed in robots.txt:** `/admin-api`, `/patient-dashboard` subpaths beyond prefix (covered by prefix), `/verify-reset-otp`, `/two-factor-challenge`, `/confirm-password`, `/verify-email`, `/waiting-list`, `/whish/*`, `/csrf-token`.

---

## sitemap.xml

**Path:** `public/sitemap.xml`  
**Generation:** **Static / hardcoded** — no Laravel route, controller, or artisan command generates this file.  
**URL count:** **8** (`<loc>` entries): 4 pages × 2 locales.  
**Domain:** Hardcoded **`https://theralink.cloud`** on every `<loc>` and `hreflang` link.  
**Production match:** Matches intended production host; **does not** read `config('app.url')` or `APP_URL` (default in `.env.example` is `http://localhost:8080`).

**Pages included:** home, about, contact, policies (EN + AR each).  
**Pages omitted:** auth, dashboards, API, waiting-list POST, whish callbacks — expected.

---

## 12. Literal “TheraLink” in public-facing copy

Below: every occurrence in public Blade views, JSON-LD, meta/OG tags (via lang keys), and shared public partials. Subsection **A** lists occurrences **without** a nearby disambiguating phrase such as “for Lebanon”, “physiotherapy practice management”, “physiotherapy clinics in Lebanon”, or “practice-management software” in the **same string**.

### A. Unqualified “TheraLink” (standalone or minimal context)

| File | Line | String / context |
|------|------|------------------|
| `lang/en/public/seo.php` | 5 | Title suffix: `\| TheraLink` |
| `lang/en/public/seo.php` | 11 | `schema_name` => `'TheraLink'` |
| `lang/en/public/seo.php` | 16 | `organization_name` => `'TheraLink'` |
| `lang/ar/public/seo.php` | 5 | Title suffix: `\| TheraLink` |
| `lang/ar/public/seo.php` | 11 | `schema_name` => `'TheraLink'` |
| `lang/ar/public/seo.php` | 16 | `organization_name` => `'TheraLink'` |
| `lang/en/public/nav.php` | 5 | `logo_alt` => `'TheraLink'` |
| `lang/ar/public/nav.php` | 5 | `logo_alt` => `'TheraLink'` |
| `lang/en/public/footer.php` | 5 | `brand_name` => `'TheraLink'` |
| `lang/en/public/footer.php` | 14 | `copyright` => `'© :year TheraLink. All rights reserved.'` |
| `lang/ar/public/footer.php` | 5 | `brand_name` => `'TheraLink'` |
| `lang/ar/public/footer.php` | 14 | `copyright` => `'© :year TheraLink. جميع الحقوق محفوظة.'` |
| `lang/en/public/hero.php` | 18 | `'TheraLink helps therapists organize appointments...'` |
| `lang/ar/public/hero.php` | 18 | `'يساعد TheraLink المعالجين على تنظيم المواعيد...'` |
| `lang/en/public/contact.php` | 5–10 | Meta/OG/Twitter titles: `Contact Us \| TheraLink`; descriptions start with `Contact TheraLink about...` |
| `lang/ar/public/contact.php` | 5–10 | `meta_title`: `اتصل بنا \| TheraLink`; OG/twitter titles still `Contact Us \| TheraLink` |
| `lang/en/public/policies.php` | 5–10 | Titles: `Policies & Legal \| TheraLink`; descriptions start with `TheraLink privacy...` |
| `lang/ar/public/policies.php` | 5–10 | Same English titles as EN; descriptions mention `TheraLink` |
| `lang/en/public/policies.php` | 14 | `'How TheraLink handles your data...'` |
| `lang/ar/public/policies.php` | 14 | `'كيف يتعامل TheraLink مع بياناتك...'` |
| `lang/en/public/policies.php` | 28 | `'How TheraLink protects data'` (aria-label) |
| `lang/ar/public/policies.php` | 28 | `'How TheraLink protects data'` (English in AR file) |
| `lang/en/public/policies.php` | 44 | FAQ answer: `'TheraLink runs in the browser...'` |
| `lang/ar/public/policies.php` | 44 | FAQ answer: `'يعمل TheraLink داخل المتصفح...'` |
| `lang/en/public/policies.php` | 49 | FAQ question: `'Leaving TheraLink'` |
| `lang/ar/public/policies.php` | 49 | FAQ question: `'مغادرة TheraLink'` |
| `lang/en/public/policies.php` | 58 | `'Contact the TheraLink team...'` |
| `lang/ar/public/policies.php` | 58 | `'تواصل مع فريق TheraLink...'` |
| `lang/en/public/about.php` | 11 | `eyebrow` => `'About TheraLink'` |
| `lang/en/public/about.php` | 13 | `'TheraLink brings the essential parts of a therapy practice...'` |
| `lang/en/public/about.php` | 16 | `'TheraLink connects the patient and therapist...'` |
| `lang/en/public/about.php` | 23 | `'What TheraLink organizes'` |
| `lang/en/public/about.php` | 39 | `'The name TheraLink represents...'` |
| `lang/en/public/about.php` | 57 | `'Want to learn more about TheraLink?'` |
| `lang/ar/public/about.php` | 11 | `'عن <span dir="ltr">TheraLink</span>'` |
| `lang/ar/public/about.php` | 13 | `TheraLink` in hero_lead |
| `lang/ar/public/about.php` | 23 | `TheraLink` in capabilities_eyebrow |
| `lang/ar/public/about.php` | 39 | `TheraLink` in trust_lead |
| `lang/ar/public/about.php` | 57–58 | `TheraLink` in final_heading / final_copy |
| `lang/en/public/features.php` | 27 | `screenshot_alt`: `':title in TheraLink'` |
| `lang/en/public/features.php` | 33 | `'With TheraLink'` |
| `lang/en/public/features.php` | 101 | `'Discuss the :name plan with TheraLink'` |
| `lang/en/public/features.php` | 107 | `'We design and build a TheraLink system...'` |
| `lang/en/public/features.php` | 113 | `'Contact TheraLink about a custom clinic system'` |
| `lang/ar/public/features.php` | 27 | `':title في TheraLink'` |
| `lang/ar/public/features.php` | 33 | `'مع TheraLink'` |
| `lang/ar/public/features.php` | 101 | `'ناقش باقة :name مع TheraLink'` |
| `lang/ar/public/features.php` | 107 | `'نظام TheraLink'` |
| `lang/ar/public/features.php` | 113 | `'تواصل مع TheraLink بخصوص نظام مخصّص'` |
| `lang/en/public/waitlist.php` | 7 | `'Join the TheraLink waiting list'` |
| `lang/en/public/waitlist.php` | 12 | `'Join the TheraLink waiting list'` (modal) |
| `lang/en/public/waitlist.php` | 14 | `'...start using TheraLink from September 1, 2026.'` |
| `lang/ar/public/waitlist.php` | 7, 12, 14 | Arabic strings containing `TheraLink` |
| `lang/en/public/contact.php` | 46 | Success: `'...received by the TheraLink team.'` |
| `lang/ar/public/contact.php` | 46 | Success message with `TheraLink` |
| `resources/views/public/home.blade.php` | 29 | `og:site_name` fallback `'TheraLink'` |
| `resources/views/public/home.blade.php` | 85, 97 | JSON-LD `name` via `seo.schema_name` / `organization_name` → `TheraLink` |
| `resources/views/public/about.blade.php` | 26, 42 | `og:site_name` fallback; JSON-LD `"name": "TheraLink"` |
| `resources/views/public/contact.blade.php` | 20, 36 | `og:site_name` fallback; JSON-LD `"name": "TheraLink"` |
| `resources/views/public/policies.blade.php` | 25, 41 | `og:site_name` fallback; JSON-LD `"name": "TheraLink"` |
| `resources/views/partials/public-subscription-plans.blade.php` | 179 | HTML comment: `custom-built TheraLink systems` |

### B. Qualified “TheraLink” (disambiguation present in same string)

| File | Line | Note |
|------|------|------|
| `lang/en/public/seo.php` | 5–10 | Title/description include “Physiotherapy practice management software” and/or “Lebanon” |
| `lang/ar/public/seo.php` | 5–10 | Arabic equivalent with Lebanon / physiotherapy clinic context |
| `lang/en/public/about.php` | 5–10 | Meta/OG include “Physiotherapy Practice Management Software” and/or Lebanon |
| `lang/ar/public/about.php` | 5–10 | Arabic meta with physiotherapy clinic / Lebanon context |
| `lang/en/public/policies.php` | 20 | `'TheraLink is practice-management software, not a healthcare provider.'` |
| `lang/ar/public/policies.php` | 20 | Arabic equivalent with “برنامج لإدارة العيادات” |

---

## 13. Index exclusion (dashboards, auth, Livewire, API) and SEO-related tests

### Index exclusion

| Surface | robots.txt | `<meta robots>` / `X-Robots-Tag` | sitemap.xml |
|---------|------------|----------------------------------|-------------|
| `/admin-dashboard` | Disallowed | **No** meta noindex on Filament HTML (relies on robots + `no-store` cache) | Excluded |
| `/physio-dashboard` | Disallowed | **No** meta noindex on Filament HTML | Excluded |
| `/patient-dashboard` | Disallowed | **No** meta noindex on Filament HTML | Excluded |
| `/login` | Disallowed | **Yes** — `meta noindex,nofollow` in `auth/login.blade.php:7`; **Yes** — `X-Robots-Tag` via `PreventSensitiveResponseCaching` | Excluded |
| `/forgot-password` | Disallowed | **Yes** — blade + middleware | Excluded |
| `/reset-password` | Disallowed | **Yes** — blade + middleware | Excluded |
| `/activate` | Disallowed | **Yes** — blade + middleware | Excluded |
| `/verify-reset-otp` | **Not** in robots.txt | **Yes** — blade meta noindex; middleware `AUTH_NOINDEX_PATHS` | Excluded |
| `/livewire` (incl. `/livewire/update`) | Disallowed | **No** `X-Robots-Tag` on Livewire POST (test confirms null) | Excluded |
| `/physio-api` | Disallowed | **No** robots meta (JSON API) | Excluded |
| `/admin-api` | **Not** disallowed in robots.txt | **No** | Excluded from sitemap |
| Auth: `two-factor-challenge`, `confirm-password`, `verify-email` | **Not** in robots.txt | **Yes** — `meta noindex,nofollow` in respective auth blades | Excluded |

**Public marketing pages:** No `noindex`; intentionally indexable.

### SEO-related tests

| Test file | What it asserts (SEO-related) |
|-----------|-------------------------------|
| `tests/Feature/Public/PublicPagesI18nTest.php` | Public pages render; `dir` ltr/rtl; locale redirects; **translation key parity** includes `'seo'` section (keys only — **not** meta content, canonical, or schema). |
| `tests/Feature/Public/HomeI18nTest.php` | Arabic home renders; **translation key parity** for `'seo'` section (keys only). |
| `tests/Feature/Public/HomepageTest.php` | Plan cards, hero copy, public access — **no SEO tag assertions**. |
| `tests/Feature/Public/AboutPageTest.php` | Sees `meta_title` string in body (incidental — title is in `<head>`, not body; test uses `assertSee` on translation value). **No** canonical/schema/hreflang tests. |
| `tests/Feature/Public/PoliciesPageTest.php` | Sees `meta_title` in output; content structure — **no** FAQPage or schema tests. |
| `tests/Feature/Security/PreventSensitiveResponseCachingTest.php` | **`X-Robots-Tag: noindex, nofollow`** on `/login`, `/forgot-password`, `/activate/*`; **null** `X-Robots-Tag` on public `/en/about` and `/ar/policies`; cache headers on public pages. |

**No tests** assert: canonical URLs, hreflang, Open Graph, Twitter cards, JSON-LD payloads, sitemap contents, robots.txt, FAQPage schema, or Search Console verification.

---

## Gaps (missing or broken — no recommendations)

1. **`sameAs` is empty (`[]`)** on every Organization JSON-LD block (Home, About, Contact, Policies).
2. **No Google Search Console or Bing Webmaster verification** meta tag or HTML file anywhere in the codebase.
3. **No `llms.txt` or `ai.txt`** (or equivalent AI-facing manifest).
4. **Sitemap is static and hardcoded** to `https://theralink.cloud` — not generated from app URL or routes; will be wrong on non-production hosts.
5. **Canonical/hreflang/OG URLs use `url()` / `APP_URL`** while sitemap uses hardcoded production domain — potential mismatch across environments.
6. **EN home meta description is 168 characters** — likely truncated in SERPs.
7. **EN about meta description is 161 characters** — slightly over common limits.
8. **AR policies `<title>` and AR policies OG/Twitter titles/descriptions** use **English** strings (`Policies & Legal | TheraLink`) while page body is Arabic.
9. **AR contact OG/Twitter titles** remain **English** (`Contact Us | TheraLink`) while `meta_title` is Arabic.
10. **FAQPage schema exists only on Policies** — not on Home, About, or Contact.
11. **Only 4 FAQ Q&A pairs** total in structured data.
12. **No dedicated SEO/feature tests** for canonical, hreflang, schema, sitemap, or robots.
13. **Filament dashboard panels** excluded via `robots.txt` only — **no** `<meta name="robots">` or `X-Robots-Tag` on dashboard HTML responses.
14. **`/admin-api` not listed** in `robots.txt` (unlike `/physio-api`).
15. **Some auth paths** (`two-factor-challenge`, `confirm-password`, `verify-email`) have meta noindex but are **not** in `robots.txt` Disallow list.
16. **`app/Filament/Public/` panel directory does not exist** — no Filament-layer public SEO abstractions.
17. **All four pages share one OG/Twitter image** (`Images/homepage.webp`) — no page-specific social images.
18. **Organization schema `name` is hardcoded `"TheraLink"`** on About/Contact/Policies (not i18n-driven), while Home uses translation keys.
19. **FAQ JSON-LD is in document body**, not `<head>` (valid JSON-LD, but inconsistent with other schema placement).
20. **Many public copy strings use unqualified “TheraLink”** without Lebanon/physiotherapy disambiguation (see Section 12A).
21. **Referenced audit doc** `docs/[08] Sweid/[16] Public Pages/[01] public-pages-cdn-seo-performance-audit.md` cited elsewhere in repo **does not exist**.
22. **Small indexable surface** — only 4 marketing URLs in sitemap; no blog, docs, or knowledge-base pages.

---

*End of Phase 1 recon. Ready for review.*
