# Public site

Locale-prefixed marketing routes under `routes/web.php` (`{locale}` = `en`|`ar`). The Filament `public` panel registers no pages. Controllers live in `app/Http/Controllers/PublicSite/`.

---

### Feature: Public home and static pages

#### Purpose

Marketing home (plan preview + optional waiting list), about, and policies.

#### Access and navigation

| Page | Route name | Path pattern |
|---|---|---|
| Home | `public.home` | `/{locale}/home` |
| About | `about` | `/{locale}/about` |
| Policies | `policies` | `/{locale}/policies` |
| Bare `/`, `/home`, … | Redirected by `ResolvePublicLocale` | — |

Home controller: `HomeController` — `plansPreview` from `SubscriptionPlanPreviewService::buildPreviewPayload(activeOnly: true)`; `showWaitingList` from `WaitingListVisibility::isOpen()` (admin setting `waiting_list_enabled`).

#### UI structure

`resources/views/public/home.blade.php` (+ partials). About/policies are static views. Not Pattern A.

#### User operations

Read-only browsing; CTAs may deep-link `#waiting-list` or contact. No authenticated writes on these pages.

#### States

Waiting-list section omitted when `showWaitingList` is false.

#### Related features

[Contact form](#feature-contact-form), [Waiting list](#feature-waiting-list), [Public blog](#feature-public-blog).

#### Code references

- `routes/web.php`
- `app/Http/Controllers/PublicSite/HomeController.php`
- `resources/views/public/home.blade.php`, `about.blade.php`, `policies.blade.php`

---

### Feature: Contact form

#### Purpose

Public enquiry → `contact_submissions` for admin review.

#### Access and navigation

| Item | Value |
|---|---|
| Show | `GET /{locale}/contact` → `contact.show` |
| Store | `POST /{locale}/contact` → `contact.store` |
| View | `resources/views/public/contact.blade.php` |

Admin inbox: [Contact submissions](admin-system.md#feature-contact-submissions).

#### UI structure

Full-page form (`novalidate` + client script). Honeypot `website`. Fields: name, email, phone (optional), enquiry type, subject, message. Privacy link to policies. Departure from Pattern A (documented in shared-ui-patterns).

#### User operations

##### Submit contact message

- **Entry:** Nav / `/contact`.
- **Steps:** Fill fields → **Send message** (`public/contact.submit_label`; busy **Sending…**).
- **Inputs / validation:** `ContactSubmissionRequest`:
  - `name`: `bail|required|string|min:2|max:120|not_regex:/[\x00-\x1F\x7F]/u`
  - `email`: `bail|required|string|max:254|not_regex:…|email:rfc`
  - `phone`: `bail|nullable|string|max:30|not_regex:…|regex:/\A[0-9+().\-\s]{3,30}\z/u`
  - `enquiry_type`: `bail|required|Rule::enum(ContactEnquiryType::class)` — values: `request_access`, `plans_and_pricing`, `account_help`, `product_question`, `privacy_or_security`, `feedback`, `waiting_list`, `other` (labels via enum / lang).
  - `subject`: `bail|required|string|min:3|max:150|not_regex:…`
  - `message`: `bail|required|string|min:20|max:5000`
- **Processing:** `ContactSubmissionService::submit(ContactSubmissionData)`.
- **Results:** 303 back to contact + `contact_success`: en `Thank you. Your message has been received by the TheraLink team.`
- **Errors:** `contact_error` failure message with `config('contact.to_email')`; rate-limit message from `ContactController::rateLimitMessage` / provider; field messages from lang.
- **Restrictions:** Public; rate-limited (provider throttle — exact limit in `PublicIntakeServiceProvider`).

#### States

Success / error alerts; validation summary.

#### Related features

[Contact submissions](admin-system.md#feature-contact-submissions), [Waiting list](#feature-waiting-list).

#### Code references

- `app/Http/Controllers/PublicSite/ContactController.php`
- `app/Http/Requests/PublicSite/ContactSubmissionRequest.php`
- `app/Domains/PublicIntake/Submissions/*`
- `lang/en/public/contact.php`

---

### Feature: Waiting list

#### Purpose

Join the product waitlist when enabled; stored as `ContactEnquiryType::WaitingList` submission.

#### Access and navigation

| Item | Value |
|---|---|
| POST | `/waiting-list` → `waiting-list.store` (`WaitingListController`) |
| UI | Home `#waiting-list` when `WaitingListVisibility::isOpen()` |
| Markup | `resources/views/public/partials/waiting-list-section.blade.php` — custom `tl-waiting-list` modal (not `<x-form-modal>`) |

#### UI structure

Section CTA **Join waiting list** (`public/waitlist.join_cta`). Modal form: full name, phone (`x-phone-country-input-static`), optional email. Submit uses busy label **Submitting…**. Form has `novalidate`.

#### User operations

##### Join waiting list

- **Entry:** Home waiting-list CTA when open; otherwise 404 on POST if closed.
- **Steps:** Open modal → fill → submit.
- **Inputs / validation:** `JoinWaitingListRequest` (authorize = visibility open):
  - `full_name`: `required|string|min:2|max:{config waiting_list.limits.full_name_max default 120}|not_regex:…`
  - `phone`: `required|string|max:{phone_max}|not_regex:…|regex:/\A[0-9+().\-\s]{3,{max}}\z/u`
  - `email`: `nullable|string|max:{email_max}|not_regex:…|email:rfc`
  - After: duplicate `phone_digits` for waiting_list → `This phone number is already on the waiting list.`
  - Messages: `Enter your full name.`, `Full name must be at least 2 characters.`, `Enter your phone number.`, etc.
- **Processing:** `ContactSubmissionData::forWaitingList` → `ContactSubmissionService::submit`.
- **Results:** Redirect home `#waiting-list` + `waiting_list_success` = `You are on the waitlist. We will be in touch soon.` (JSON `{ok:true,message:…}` if `expectsJson`).
- **Errors:** `FAILURE_MESSAGE` = `We could not save your details right now. Please try again in a moment.`; rate `Too many waiting-list attempts from your network. Please try again later.`
- **Restrictions:** Closed list → `NotFoundHttpException` on store; authorize false when closed.

#### States

Success confirmed UI hides form; modal reopen on validation errors.

#### Related features

Admin [Settings](admin-system.md#feature-system-settings) (`waiting_list_enabled`), [Contact submissions](admin-system.md#feature-contact-submissions).

#### Code references

- `app/Http/Controllers/PublicSite/WaitingListController.php`
- `app/Http/Requests/PublicSite/JoinWaitingListRequest.php`
- `app/Domains/PublicIntake/Submissions/Support/WaitingListVisibility.php`
- `resources/views/public/partials/waiting-list-section.blade.php`
- `lang/en/public/waitlist.php`

---

### Feature: Public blog

#### Purpose

Published posts and categories for marketing SEO content.

#### Access and navigation

| Route | Name |
|---|---|
| `/{locale}/blog` | `blog.index` |
| `/{locale}/blog/category/{slug}` | `blog.category` |
| `/{locale}/blog/{slug}` | `blog.show` |
| `/{locale}/blog/feed` | `blog.feed` |
| `/sitemap.xml`, `/llms.txt` | SEO |
| `/media/blog/...` | `BlogMediaController` |
| `/blog-preview/{post}` (+ `/open`) | Auth’d preview (**Unverified** exact gate in this pass) |

Controller: `BlogController` → `PublicBlogService`. Search query `q` truncated to 100 chars.

#### UI structure

`resources/views/public/blog/index.blade.php`, `show.blade.php`. TOC from `BlogContentRenderer::renderWithToc`. Arabic alternate URLs when `config('blog.arabic_enabled')`.

#### User operations

Browse, filter by category, search (`q`), open article. No public write.

#### States

Empty search / category results per Blade empty handling.

#### Related features

Admin [Blog posts](admin-library-and-content.md#feature-blog-posts), [Blog categories](admin-library-and-content.md#feature-blog-categories).

#### Code references

- `app/Http/Controllers/PublicSite/BlogController.php`
- `app/Domains/Blog/Services/PublicBlogService.php`
- `resources/views/public/blog/**`

---

### Feature: Exercise share link

#### Purpose

Token-gated public page for one exercise animation from a program PDF. No login; token is the credential. No patient/dose data on the page.

#### Access and navigation

| Route | Path |
|---|---|
| Show | `GET /e/{token}` → `exercise-share.show` |
| Media stream | `GET /e/{token}/media` |
| Download | `GET /e/{token}/download` |

Middleware: `MarkExerciseShareResponse`, `throttle:exercise-share`. Token pattern `[A-Za-z0-9]{1,128}`.

#### UI structure

`resources/views/public/exercise-share.blade.php`: logo, exercise name, media image (if any), **Save to phone** download link, **How to do it** steps, footer caution. `Cache-Control: no-store, private` on HTML.

#### User operations

##### Open shared exercise

- **Entry:** URL from PDF / message.
- **Steps:** Load page; optionally **Save to phone**.
- **Processing:** `ShowSharedExerciseAction` / `GetSharedExerciseFileAction` stream from private bucket.
- **Results:** 200 page or streamed file.
- **Errors:** Unknown/invalid token → 404.
- **Restrictions:** Throttled; no auth; no PHI in view.

#### States

Media vs steps-only vs empty copy `Your therapist will show you how to do this one.`

#### Related features

Physio session exercise program PDF / export workflow.

#### Code references

- `app/Http/Controllers/PublicSite/ExerciseShareController.php`
- `app/Domains/Exercises/Actions/ShowSharedExerciseAction.php`
- `app/Domains/Exercises/Actions/GetSharedExerciseFileAction.php`
- `resources/views/public/exercise-share.blade.php`
