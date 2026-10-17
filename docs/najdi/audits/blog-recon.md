# Blog feature — Phase 1 reconnaissance

Date: 2026-10-17  
Requested target branch: `blog`  
Inspected checkout: `play` (`origin/play`), with a pre-existing modified `.gitignore`

## Scope and branch caveat

This is a read-only code reconnaissance. No Blog implementation was started. The only repository write made for this phase is this report.

There is no local or remote `blog` branch in the currently available refs. Because the checkout was on `play` and already contained an unrelated `.gitignore` modification, the branch was not changed. Findings therefore describe the current `play` snapshot, not a distinct `blog` ref. Before Phase 2, create or check out the intended `blog` branch and re-check drift from this snapshot.

## Executive findings

- The localized public site is plain Blade, but it has **no shared public page layout/head component**. Each page owns its complete document and repeats SEO tags, font preloads, CSS links, nav, and footer includes.
- Public URLs are locale-prefixed (`/en/...`, `/ar/...`). Locale-less marketing URLs redirect through middleware. Blog URLs must participate in the same routing and locale-switching rules.
- Existing SEO is stronger than a blank slate: localized titles/descriptions, canonical and hreflang links, Open Graph/Twitter tags, Organization JSON-LD, page-specific schema, static `robots.txt`, and a static sitemap. There is no `llms.txt` and no dynamic sitemap generator.
- No existing table, model, controller, route, or domain named Blog/Post/Article/News was found.
- R2 is private and document-oriented. Current uploads preserve the detected/original extension and bytes; they are not resized or converted to WebP. Public blog images need a deliberate public-delivery strategy rather than reusing signed five-minute document URLs in indexable HTML.
- There are no Filament `Resource` classes in any panel. Admin CRUD is implemented with custom Filament `Page` classes and domain layers. `CompanyExpenses` is the cleanest compact reference for Action → Service → repository contract/implementation → provider binding.
- No `RichEditor` or `MarkdownEditor` is used in application code. Consequently there is no established front-end rich-text rendering/sanitization pipeline to inherit.
- Scheduled tasks are registered in `routes/console.php`; production must run Laravel's scheduler. Scheduled publishing should follow the named, idempotent, `withoutOverlapping()`/`onOneServer()` convention.

## 1. Public site structure

### Routing and localization

Primary route file: `routes/web.php`.

- `ResolvePublicLocale` handles locale-less `/`, `/home`, `/about`, `/contact`, and `/policies` and is expected to redirect.
- Localized marketing routes are grouped under `/{locale}` constrained to `en|ar`, with `SetPublicLocale` middleware.
- Current pages:
  - `GET /{locale}/home` → invokable `App\Http\Controllers\PublicSite\HomeController` → `resources/views/public/home.blade.php`
  - `GET /{locale}/about` → direct `Route::view()` → `resources/views/public/about.blade.php`
  - `GET /{locale}/policies` → direct `Route::view()` → `resources/views/public/policies.blade.php`
  - `GET /{locale}/contact` → `ContactController::show()` → `resources/views/public/contact.blade.php`
  - `POST /{locale}/contact` → `ContactController::store()`
- `HomeController` only assembles subscription-preview and waiting-list data. `ContactController` uses `ContactPageData` plus `ContactSubmissionService`. About and Policies have no controllers.
- `bootstrap/app.php` registers `routes/web.php` and globally appends CSP/security/cache/auth-related web middleware. Blog responses will inherit CSP and public response-cache behavior.

Blog implications:

- Add both locale-less redirect paths (`blog`, and likely `blog/{slug}` handling) and locale-prefixed routes.
- Extend the route allowlist in `resources/views/partials/public-nav.blade.php`; its locale switcher currently recognizes only `public.home`, `about`, `policies`, and `contact.show`. An unrecognized Blog route currently sends the alternate-locale link back to Home.
- A translated post needs a reliable mapping to the corresponding slug in the other locale; simply retaining the same route parameters will not work if translated slugs differ.

### Layouts and shared partials

There is no shared marketing layout. All four marketing Blade files begin with `<!DOCTYPE html>`, define their own `<html>`, `<head>`, and `<body>`, and include common pieces manually.

Shared public partials:

- `resources/views/partials/public-nav.blade.php` — desktop/mobile nav, locale URLs, sign-in link, and its JS include.
- `resources/views/partials/public-footer.blade.php` — site links/contact information.
- `resources/views/partials/public-locale-switcher.blade.php`
- `resources/views/partials/public-i18n-script.blade.php`
- `resources/views/partials/public-subscription-plans.blade.php`
- `resources/views/partials/favicon.blade.php`
- `resources/views/public/partials/site-verification.blade.php`
- `resources/views/public/partials/organization-json-ld.blade.php`
- Home-only public partials: `clinical-record`, `closing-cta`, and `waiting-list-section`.

The nav and footer do not currently link to a Blog. Both must be updated for crawl discovery. Public translations live under `lang/en/public/...` and `lang/ar/public/...` (and existing public page keys are accessed through `__()`).

### Titles and meta descriptions today

Titles and descriptions are hard-coded structurally in each page head but localized through translation keys:

- Home: `public/seo.title`, `public/seo.description`
- About: `public/about.meta_title`, `public/about.meta_description`
- Contact: `public/contact.meta_title`, `public/contact.meta_description`
- Policies: `public/policies.meta_title`, `public/policies.meta_description`

Canonical URLs are assembled inside each Blade view with `url('/'.($locale ?? 'en').'/...')`. OG/Twitter values likewise come from translation keys. There is no SEO DTO/view model or reusable meta partial. A Blog should not add a fifth and sixth copy of this head logic; Phase 2 should extract a backwards-compatible public layout or an SEO head component first.

## 2. Existing SEO, AEO, and GEO setup

### Present

- Per-page `<title>` and meta description on the four marketing pages.
- Canonical links on Home, About, Contact, and Policies.
- Reciprocal `hreflang="en"`, `hreflang="ar"`, and `x-default` links.
- Open Graph: type, title, description, URL, locale/alternate locale, site name, image, and image dimensions.
- Twitter large-card tags: title, description, and image.
- Search verification partial for Google and Bing, configured from `config/services.php`.
- Shared Organization JSON-LD in `resources/views/public/partials/organization-json-ld.blade.php`.
- Home SoftwareApplication JSON-LD and additional page-local structured data.
- About page-local JSON-LD.
- Policies FAQPage JSON-LD.
- Exercise-share pages explicitly use `noindex, nofollow`.
- `public/robots.txt` is static. It blocks dashboards/auth/API paths for general and named AI/search crawlers and points to `https://theralink.cloud/sitemap.xml`. Public marketing content is allowed.
- `public/sitemap.xml` is a static XML file with all EN/AR Home, About, Contact, and Policies URLs and alternate-language links.

### Missing or weak

- No `llms.txt` exists in the project root or `public/`.
- Sitemap XML is not generated; its production host and URLs are hard-coded. Dynamic Blog posts cannot safely be maintained this way at scale.
- There are no current tests covering canonical/hreflang/OG/schema/sitemap/robots behavior (also noted by the earlier `docs/najdi/audits/seo-aeo-geo-audit.md`).
- Repeated per-view heads invite metadata drift.
- All marketing pages use the same social image (`Images/homepage.webp`). Blog posts need post-specific social images and accessible alt text.
- Organization schema is appropriate globally, but post detail pages need `BlogPosting`/`Article` schema, list pages may use `CollectionPage`/`ItemList`, and breadcrumb markup should use `BreadcrumbList`.

Recommendation: serve a dynamic sitemap (or sitemap index plus Blog sitemap) from application data, include only published/non-noindex posts, emit `lastmod`, and retain the static `robots.txt` pointer. Treat `llms.txt` as optional documentation/discovery, not a ranking mechanism; if added, generate or test it so links cannot go stale.

## 3. Existing Blog-like data/code

No matching Blog/Post/Article/News persistence or feature code was found:

- no migrations creating blog/post/article/news tables;
- no models with those feature names;
- no public/admin controllers or routes for them;
- no meaningful `blog_posts`, `blog_categories`, `blog_tags`, `articles`, or `news_posts` references.

Incidental uses of HTML `<article>`, HTTP POST, and phrases such as “post-expiry” are unrelated.

This means naming and schema are free of direct collisions. Generic names such as `Post` should still be avoided in favor of `BlogPost` to keep logs, policies, and route-model binding unambiguous.

## 4. Cloudflare R2 image upload behavior

### Current disk and delivery model

- `config/filesystems.php` defines `r2` using the S3 driver and `CLOUDFLARE_R2_*` credentials.
- Bucket default: `theralink-documents`; visibility: `private`; exceptions enabled.
- `.env.staging.example` sets both `FILESYSTEM_DISK` and `FILESYSTEM_CLOUD` to `r2`; `.env.example` defaults the general disk to `local` but contains R2 configuration.
- Filament's independent default disk is `public` (`config/filament.php`), so a bare Filament upload component would **not** automatically follow the application's established R2 pipeline.
- `App\Domains\Storage\Support\PatientDocumentStorage::DISK` hard-codes `r2` and returns that filesystem.
- Existing downloads/previews use temporary signed URLs. The disk has no public base URL configured.

### Service/pipeline and naming

The reusable document flow is:

1. Domain upload Action (for example `UploadExerciseDocumentFileAction`).
2. `DocumentFileUploader`: validation, byte hashing, duplicate resolution, DB persistence, file-usage ledger, and audit log.
3. `DocumentUploadPipeline`: rate/quota reservation, private R2 write, rollback delete on failure, persistence callback, and quota/cache notification.
4. `PatientDocumentStorage`: disk access and legacy URL-to-key normalization.
5. `R2PathBuilder`: object naming.

Names are UUID-based and preserve an extension. Examples:

- `patients/{therapistId}/{patientId}/{uuid}.{ext}`
- `cases/{therapistId}/{patientId}/{caseId}/{uuid}.{ext}`
- `exercises/{therapistUserId}/{exerciseId}/{uuid}.{ext}`
- `exercises/library/{exerciseId}/{uuid}.{ext}`
- exports and backups have their own prefixes.

There is no Blog/media naming method.

### Resizing and WebP conversion

Uploaded image bytes are not resized, recompressed, stripped, or converted. `HashedUploadBytes` reads the upload; the resolved extension is retained; `DocumentUploadPipeline` writes those bytes directly. PNG/JPEG/WebP are accepted in existing document contexts. No Intervention Image or comparable image-processing dependency is present.

The repository does contain pre-generated WebP/AVIF static assets, and Exercise Share can convert animated WebP to GIF for browser delivery, but that is a separate media compatibility path—not an upload optimization pipeline.

Blog recommendation:

- Add a dedicated Blog media service and an `R2PathBuilder::blogImagePath(...)` convention such as `blog/{postUuid}/{imageUuid}/{variant}.webp`.
- Decide public delivery before implementation: a public R2/custom CDN domain is preferable for indexable Blog images. Long-lived signed URLs embedded in HTML will expire and are unsuitable for OG cards/crawlers.
- Validate MIME by content; cap pixel dimensions/file size; auto-orient and strip metadata; create bounded WebP variants (for example card and hero) while retaining an original only if required.
- Store width, height, MIME, byte size, alt text, object key, and optionally focal point. Do not overload the patient/therapist quota ledger unless Blog media is intentionally part of that accounting.

## 5. Admin panel reference pattern

### Important correction: there are no Filament Resources

No classes under an `app/Filament/**/Resources` path exist. The Admin panel is composed of custom `Filament\Pages\Page` classes plus Blade/Livewire UI. Phase 2 should either follow that established custom Page convention or consciously introduce the project's first Filament Resource. Calling the latter “the existing Resource pattern” would be inaccurate.

### Recommended reference: Company Expenses

`CompanyExpenses` is the cleanest compact CRUD/domain example. It demonstrates authorization, DTO validation, Action orchestration, a Service, repository contracts/implementations, policies, a provider binding, migrations, Blade UI, and focused tests.

Files:

- Admin surface:
  - `app/Filament/Admin/Pages/CompanyExpenses.php`
  - `resources/views/filament/admin/pages/company-expenses.blade.php`
- Actions:
  - `app/Domains/CompanyExpenses/Actions/CreateCompanyExpenseAction.php`
  - `app/Domains/CompanyExpenses/Actions/UpdateCompanyExpenseAction.php`
  - `app/Domains/CompanyExpenses/Actions/DeleteCompanyExpenseAction.php`
  - `app/Domains/CompanyExpenses/Actions/CreateExpenseCategoryAction.php`
  - `app/Domains/CompanyExpenses/Actions/UpdateExpenseCategoryAction.php`
- Service:
  - `app/Domains/CompanyExpenses/Services/CompanyExpenseService.php`
- Repository contracts and implementations:
  - `app/Domains/CompanyExpenses/Repositories/Contracts/ICompanyExpenseRepository.php`
  - `app/Domains/CompanyExpenses/Repositories/CompanyExpenseRepository.php`
  - `app/Domains/CompanyExpenses/Repositories/Contracts/IExpenseCategoryRepository.php`
  - `app/Domains/CompanyExpenses/Repositories/ExpenseCategoryRepository.php`
- DTOs/support:
  - `CompanyExpenseData.php`, `CompanyExpenseFilterData.php`, `ExpenseCategoryData.php`
  - `app/Domains/CompanyExpenses/Support/ExpenseCategorySlug.php`
- Models/policies:
  - `CompanyExpense.php`, `ExpenseCategory.php`
  - `CompanyExpensePolicy.php`, `ExpenseCategoryPolicy.php`
- Binding/registration:
  - `app/Providers/CompanyExpensesServiceProvider.php`
  - registered in `bootstrap/providers.php`
- Schema/seeding:
  - `database/migrations/2026_09_13_000001_create_expense_categories_table.php`
  - `database/migrations/2026_09_13_000002_create_company_expenses_table.php`
  - later cleanup migrations for that feature
  - `app/Domains/CompanyExpenses/Database/Seeders/ExpenseCategorySeeder.php`
- Tests:
  - `tests/Feature/Domains/CompanyExpenses/CompanyExpenseActionsTest.php`
  - `tests/Feature/Filament/Admin/CompanyExpensesPageTest.php`

For Blog, keep the layered domain pattern, but a native Filament Resource is reasonable because Blog CRUD benefits from built-in forms/tables and relation managers. If used, document it as a new UI convention and keep persistence/business rules in Actions/Services rather than Filament callbacks.

## 6. Rich text

Application searches found no `RichEditor::make(...)` or `MarkdownEditor::make(...)` usage. There is therefore no existing Filament editor choice to copy.

The front end renders ordinary translated strings escaped with `{{ }}` and a small number of repository-owned translation fragments raw with `{!! !!}`. That is not a safe precedent for administrator-authored HTML. No HTML Purifier/sanitizer package or Blog-style allowlist renderer exists.

Recommendation:

- Prefer Filament 4 `RichEditor` if the content team needs visual editing and its stored document/HTML format is stable for this version; otherwise Markdown offers simpler sanitization and diffs but a less friendly authoring experience. Confirm the exact Filament 4 serialization behavior in a Phase 2 spike before locking the DB type.
- Sanitize at write time with an explicit server-side allowlist and again/defensively at render boundaries. Disallow scripts, event attributes, inline styles unless deliberately supported, iframes by default, unsafe URL schemes, and arbitrary embeds.
- Render through a dedicated Blog-content component/service, never direct `{!! $post->body !!}` from unsanitized storage.
- Add semantic heading/link/image rules and require image alt text for SEO/accessibility.
- CSP may block editor-generated embeds/styles; keep the allowed content format aligned with `ApplyContentSecurityPolicy`.

## 7. Scheduler

Laravel 12 scheduling is declared directly in `routes/console.php` with `Illuminate\Support\Facades\Schedule`. Existing events use commands, jobs, and closures. Distributed/important jobs commonly use:

- a stable `->name(...)`;
- `->withoutOverlapping()`;
- `->onOneServer()`;
- an explicit cadence;
- explicit `->timezone('Asia/Beirut')` when business-date semantics matter.

Proposed Blog flow:

- Add an idempotent `theralink:publish-scheduled-blog-posts` command that atomically promotes rows with `status = scheduled` and `published_at <= now()` to `published` (or use a single `visible_at` rule and avoid mutation; see schema below).
- Register every minute in `routes/console.php`, named, `withoutOverlapping()`, and `onOneServer()`.
- Store instants in UTC and show/edit them in `Asia/Beirut`; avoid storing ambiguous local wall-clock values around DST.
- Use a transaction plus `lockForUpdate()`/bounded batches if doing status transitions, clear Blog/sitemap caches after a successful batch, and make reruns harmless.
- Add a scheduler-registration test modeled on existing subscription/analytics schedule assertions.

## 8. Public-site performance basics

### Existing positives

- Fonts are self-hosted WOFF2 with `font-display: swap` in `public/css/filament/public/home.css`.
- Manrope and IBM Plex Sans Arabic are preloaded on marketing pages.
- Homepage LCP image is WebP, only about 52 KB, has `width`/`height`, is preloaded, and uses `fetchpriority="high"`.
- Feature screenshots are WebP at 895×560, about 32–40 KB each, with intrinsic dimensions and lazy loading after the initial panel.
- The footer SVG logo includes intrinsic dimensions.
- Below-fold waiting-list CSS is loaded non-blockingly.

### Risks relevant to Blog

- Every page preloads both Latin and Arabic fonts regardless of locale. This wastes bandwidth; preload only the locale's needed face(s), subject to mixed-language requirements.
- Literata is defined and used but not preloaded; assess whether it participates in Blog LCP headings.
- The public nav WebP logo has no `width`/`height`; About's hub logo also lacks them. CSS may constrain them, but intrinsic attributes would further protect against CLS.
- Blog media currently has no responsive `srcset`/`sizes`, resizing, WebP generation, or dimensions metadata. Raw editor uploads would be the largest likely LCP/CLS regression.
- The homepage emits the same hero image twice (desktop background and mobile copy). Cache reuse limits transfer cost, but both elements still affect decode/DOM work depending on CSS.
- Marketing pages duplicate blocking CSS/head markup and use `filemtime()` cache-busting calls in templates. A shared layout would reduce drift and make critical-resource policy consistent.
- Homepage preloads the first feature screenshot as well as the hero; unnecessary competing high-priority resources can delay LCP on constrained connections.
- Inline reveal/loading behavior intentionally hides content briefly and falls back after two seconds. Do not apply that pattern to article text; primary Blog content should be server-rendered and immediately visible without JS.
- There is no evidence of responsive Blog card/hero image variants, lazy-load policy, or performance budgets/tests.

Phase 2 should always emit image `width`/`height`, use responsive variants, reserve aspect-ratio space, lazy-load below-fold images, keep the article hero as the sole high-priority image, and avoid loading Filament/editor assets on public pages.

## Proposed database schema (do not implement in Phase 1)

Use PostgreSQL-compatible Laravel migrations, conventional timestamps, foreign keys, and soft deletes only where recovery/audit requirements justify them.

### `blog_categories`

| Column | Type/constraints | Purpose |
|---|---|---|
| `id` | big integer PK | Identifier |
| `slug` | string(160), unique | Locale-neutral stable URL/filter key |
| `name_en` | string(120) | English label |
| `name_ar` | string(120) | Arabic label |
| `description_en` | text nullable | English taxonomy copy |
| `description_ar` | text nullable | Arabic taxonomy copy |
| `is_active` | boolean default true, indexed | Admin/public availability |
| `sort_order` | unsigned integer default 0 | Deterministic display order |
| timestamps | | Audit dates |

### `blog_tags`

| Column | Type/constraints | Purpose |
|---|---|---|
| `id` | big integer PK | Identifier |
| `slug` | string(160), unique | Locale-neutral key |
| `name_en` | string(120) | English label |
| `name_ar` | string(120) | Arabic label |
| timestamps | | Audit dates |

### `blog_posts`

| Column | Type/constraints | Purpose |
|---|---|---|
| `id` | big integer PK | Identifier |
| `translation_group_id` | UUID, indexed | Links EN/AR versions without another table |
| `locale` | string(2), check/invariant `en|ar` | Content language |
| `blog_category_id` | FK nullable, null on delete, indexed | Primary category |
| `author_id` | FK to `users`, restrict/null per audit policy | Admin author |
| `title` | string(255) | H1/display title |
| `slug` | string(200) | Locale-specific URL slug |
| `excerpt` | text | Cards, feeds, and default meta description |
| `body` | long text/json | Sanitized rich-text payload; exact type depends on editor spike |
| `status` | string/enum: `draft`, `scheduled`, `published`, `archived`, indexed | Editorial state |
| `published_at` | timestamp with timezone nullable, indexed | Visibility/schedule instant |
| `meta_title` | string(255) nullable | SEO override |
| `meta_description` | string(320) nullable | SEO override |
| `canonical_url` | string(2048) nullable | Exceptional external/self canonical override |
| `robots` | string(50) default `index,follow` | Explicit index policy |
| `featured_image_key` | string(1024) nullable | R2 object key, never an expiring signed URL |
| `featured_image_alt` | string(255) nullable | Localized accessibility/SEO text |
| `featured_image_width` | unsigned integer nullable | Prevent CLS/schema metadata |
| `featured_image_height` | unsigned integer nullable | Prevent CLS/schema metadata |
| `featured_image_mime` | string(100) nullable | Delivery metadata |
| `created_by`, `updated_by` | nullable FKs to `users` | Editorial audit trail |
| timestamps | | Audit dates |
| `deleted_at` | nullable timestamp | Recovery, if approved |

Indexes/constraints:

- unique `(`locale`, `slug`)`;
- unique `(`translation_group_id`, `locale`)`;
- composite public query index `(`locale`, `status`, `published_at`)`;
- database/application checks that `scheduled`/`published` rows have `published_at`;
- public scope must require `status = published`, `published_at <= now()`, and `deleted_at IS NULL`.

Avoid storing reading time: derive it when saving and cache it only if profiling proves necessary. Avoid a separate Boolean `is_published`, which can contradict `status`/`published_at`.

### `blog_post_blog_tag` pivot

| Column | Type/constraints | Purpose |
|---|---|---|
| `blog_post_id` | FK cascade delete | Post |
| `blog_tag_id` | FK cascade delete | Tag |
| primary/unique | (`blog_post_id`, `blog_tag_id`) | Prevent duplicates |

No timestamps are needed unless tag assignment history is a requirement.

### Schema decisions to confirm before Phase 2

- Whether every post must have both EN and AR variants or translations may be partial. Partial translations require locale switcher fallback behavior and hreflang omission for missing versions.
- Whether category/tag landing pages are in Phase 2. If indexable, they require localized metadata and sitemap entries.
- Whether multiple categories are needed. The proposed model uses one primary category and a many-to-many tag pivot, matching the requested four tables.
- Whether scheduled posts need a state mutation command. A derived visibility rule (`published_at <= now()`) is simpler and cannot miss a scheduler tick, but explicit state transitions give clearer admin status/audit events.

## Proposed Phase 2 file plan

Exact timestamps for migrations should be generated when implementation starts. Names below describe intended files; consolidate tiny classes where project conventions permit.

### Step A — data and admin

Create:

- `database/migrations/*_create_blog_categories_table.php`
- `database/migrations/*_create_blog_tags_table.php`
- `database/migrations/*_create_blog_posts_table.php`
- `database/migrations/*_create_blog_post_blog_tag_table.php`
- `app/Domains/Blog/Models/BlogPost.php`
- `app/Domains/Blog/Models/BlogCategory.php`
- `app/Domains/Blog/Models/BlogTag.php`
- `app/Domains/Blog/DTO/BlogPostData.php`
- `app/Domains/Blog/DTO/BlogPostFilterData.php`
- `app/Domains/Blog/Repositories/Contracts/IBlogPostRepository.php`
- `app/Domains/Blog/Repositories/BlogPostRepository.php`
- repository contracts/implementations for taxonomy only if they contain behavior beyond Eloquent relations
- `app/Domains/Blog/Services/BlogPostService.php`
- `app/Domains/Blog/Services/BlogContentSanitizer.php`
- `app/Domains/Blog/Services/BlogImageService.php`
- create/update/delete/publish/archive/upload Actions under `app/Domains/Blog/Actions/`
- `app/Domains/Blog/Policies/BlogPostPolicy.php` (and taxonomy policies if separately managed)
- `app/Providers/BlogServiceProvider.php`
- `app/Console/Commands/PublishScheduledBlogPostsCommand.php` if explicit state transitions are selected
- Admin UI: either `app/Filament/Admin/Pages/BlogPosts.php` + Blade partials, **or** the first `app/Filament/Admin/Resources/BlogPostResource.php` with Pages/RelationManagers. Choose one approach, not both.

Change:

- `bootstrap/providers.php` — register Blog provider.
- `routes/console.php` — scheduled-publish registration if command approach is selected.
- `app/Domains/Storage/Support/R2PathBuilder.php` — dedicated Blog media keys, or keep the path builder inside Blog if public-media storage is intentionally separate.
- `config/filesystems.php`, `.env.example`, `.env.staging.example`, `config/csp.php` — only if adding a public R2/CDN disk/host.
- `app/Providers/Filament/AdminPanelProvider.php` only if discovery/navigation requires explicit registration.

### Step B — public pages

Create:

- `app/Http/Controllers/PublicSite/BlogController.php` (index/show, or separate invokable controllers)
- `app/Domains/Blog/Services/PublicBlogService.php` or a focused read/query service
- `resources/views/layouts/public.blade.php` (recommended extraction)
- `resources/views/components/public/seo-head.blade.php` or equivalent SEO partial
- `resources/views/components/public/blog-content.blade.php`
- `resources/views/public/blog/index.blade.php`
- `resources/views/public/blog/show.blade.php`
- `public/css/filament/public/blog.css` (or a public Tailwind/Vite entry if that is chosen consistently)
- localized navigation/UI translations in `lang/en/public/blog.php` and `lang/ar/public/blog.php`

Change:

- `routes/web.php` — locale redirects and localized Blog routes.
- `resources/views/partials/public-nav.blade.php` — Blog link, active state, locale route mapping.
- `resources/views/partials/public-footer.blade.php` — Blog discovery link.
- Existing Home/About/Contact/Policies views — adopt the shared layout/head carefully, ideally in a separate low-risk extraction commit.
- Public CSS as needed for shared prose tokens and RTL typography.

### Step C — SEO layer

Create:

- `app/Http/Controllers/PublicSite/SitemapController.php` or `app/Domains/Blog/Services/SitemapService.php`
- `resources/views/public/sitemap.blade.php` (XML) or an XML response builder
- Blog JSON-LD partials/components for `BlogPosting`, breadcrumbs, and list pages
- optional `public/llms.txt` only if ownership/update policy is agreed; dynamic generation is safer if it lists posts

Change:

- `routes/web.php` — dynamic `/sitemap.xml` route (ensure the static public file is removed so the web server does not bypass Laravel).
- `public/sitemap.xml` — remove/replace only when the dynamic route is deployed atomically.
- `public/robots.txt` — likely keep the same sitemap URL; add only genuinely sensitive new paths such as preview endpoints.
- `resources/views/public/partials/organization-json-ld.blade.php` only if publisher identifiers need strengthening.
- `app/Http/Middleware/PreventSensitiveResponseCaching.php` if sitemap/Blog cache policy needs explicit changes.
- `config/csp.php` for the public Blog image origin.

### Step D — tests

Create:

- model/schema/relationship tests for post/category/tag/translation relationships;
- Action/Service tests for slug uniqueness, sanitization, status transitions, schedule time, and media rollback;
- repository tests ensuring drafts/future/archived/deleted posts never enter public queries;
- Filament admin authorization and CRUD tests;
- public Blog index/detail tests for EN/AR, pagination, 404s, translation switching, RTL, and escaping/sanitization;
- SEO tests for title/description/canonical/hreflang/OG/Twitter and valid `BlogPosting` JSON-LD;
- sitemap tests for published-only URLs, `lastmod`, locales, and canonical production URL rules;
- robots/llms static contract tests if those files remain static;
- scheduled-command idempotency/concurrency boundary tests and scheduler-registration assertion;
- R2 upload tests covering content validation, variants/dimensions, cleanup after DB failure, and public URL generation;
- performance-oriented view assertions for image dimensions, `loading`, `fetchpriority`, and absence of editor/Filament assets on public Blog pages.

Likely locations:

- `tests/Feature/Domains/Blog/`
- `tests/Unit/Domains/Blog/`
- `tests/Feature/Filament/Admin/BlogPostsPageTest.php` or `BlogPostResourceTest.php`
- `tests/Feature/PublicSite/BlogTest.php`
- `tests/Feature/PublicSite/BlogSeoTest.php`
- `tests/Feature/PublicSite/SitemapTest.php`
- `tests/Feature/Console/PublishScheduledBlogPostsCommandTest.php`

## Risks and conflicts

1. **Branch mismatch:** no `blog` ref exists; Phase 2 must start on the intended branch and reconcile any drift.
2. **No existing Filament Resource convention:** introducing one may be clean technically but differs from the Admin panel's custom Page UI and styling/tests.
3. **Private R2 URLs:** expiring URLs break article images, social previews, schema, caches, and crawlers. Public media delivery is a prerequisite, not a follow-up polish item.
4. **Rich-text XSS:** raw Blade output without robust server sanitization is unacceptable even for admin-authored content; compromised admin sessions and pasted markup are realistic threats.
5. **Localization model:** translated slugs and missing translations affect route binding, locale switching, canonical/hreflang output, sitemap entries, and uniqueness.
6. **Static sitemap collision:** a physical `public/sitemap.xml` can be served before Laravel. Remove/swap it atomically when adding a dynamic route.
7. **Scheduled visibility:** relying only on a status-changing scheduler can leave content unpublished during scheduler outages. Public visibility semantics must be explicitly chosen and tested.
8. **Time zones/DST:** editors operate in Beirut time, while scheduled instants should be stored consistently (UTC). Conversion must be explicit.
9. **SEO duplication:** current page heads are repeated. Adding Blog tags independently will worsen drift unless an SEO component/layout is extracted.
10. **CSP:** a new CDN/R2 public hostname and any rich embeds must be reconciled with `config/csp.php` and `ApplyContentSecurityPolicy`.
11. **Cache invalidation:** post publish/update/archive must invalidate list, detail, sitemap, feeds, and potentially social metadata caches together.
12. **Slug changes:** published slug edits need either immutable slugs or a redirect-history design; otherwise backlinks and indexed URLs become 404s. No redirect table was requested, so prefer immutable published slugs in the first release.
13. **Media lifecycle:** replacing/deleting posts must safely clean unused variants without deleting shared/deduplicated objects.
14. **Core Web Vitals:** unbounded editor images and missing dimensions are the main LCP/CLS threat; enforce variants and metadata at ingestion.
15. **Medical/YMYL content:** posts should support clear author/publisher identity, reviewed/updated dates, citations, and editorial governance. Do not generate medical claims solely for keyword coverage.
16. **Existing dirty worktree:** `.gitignore` was already modified and must be preserved during Phase 2.

## Recommended Phase 2 sequence

1. Resolve the target branch and decide localization, editor storage format/sanitizer, public image delivery, and scheduled-visibility semantics.
2. Add schema/domain/policies/provider and tests.
3. Add admin authoring with sanitized content and media variants.
4. Add public routes/pages and locale-aware navigation.
5. Extract/adopt the shared SEO head, add Blog schema, then replace the sitemap atomically.
6. Add scheduler/cache integration and finish the full SEO/security/performance test suite.

STOP: Phase 2 has not been started.
