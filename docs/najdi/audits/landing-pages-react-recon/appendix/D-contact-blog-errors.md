## Recon: contact, blog, error pages (PROD vs BRANCH)

Static read only. Nothing was run, no DB or browser was used. Roots: PROD = /tmp/claude-1000/-home-user-myproject/a68dcb07-d8f6-45fa-879e-75ab1654d910/scratchpad/main, BRANCH = /home/user/myproject. Items marked NOT VERIFIED were not read.

---

## A. Contact form

### A1. PROD

**Route:** GET+POST `/{locale}/contact`. `/home/user/myproject` is BRANCH; PROD is `/tmp/claude-1000/-home-user-myproject/a68dcb07-d8f6-45fa-879e-75ab1654d910/scratchpad/main/routes/web.php:72-75`. POST middleware is `[ProtectContactForm, throttle:contact]`. View: `.../resources/views/public/contact.blade.php`.

**Fields, in order** (contact.blade.php):
| # | Field | Element / type | Attributes | Label EN / AR | Lines |
|---|---|---|---|---|---|
| 0 | honeypot `website` | text, off-screen, tabindex -1, aria-hidden | label "Leave this field empty" / "اترك هذا الحقل فارغاً" | 117-120 |
| 1 | name | input text | minlength 2, maxlength 120, required, autocomplete=name | Name * / الاسم * | 124-143 |
| 2 | email | input email | maxlength 254, required, inputmode=email, autocomplete=email | Email * / البريد الإلكتروني * | 147-166 |
| 3 | phone | `<x-phone-country-input-static>` (Blade, flag select + number) | optional | Phone number (Optional) / رقم الهاتف (اختياري) | 172-186 |
| 4 | enquiry_type | select, required | placeholder "Choose an enquiry type" / "اختر نوع الاستفسار"; options Request access, Plans and pricing, Account help, Product question, Privacy or security, Feedback, Waiting list, Other | Enquiry type * / نوع الاستفسار * | 189-210 |
| 5 | subject | input text | minlength 3, maxlength 150, required | Subject * / الموضوع * | 213-233 |
| 6 | message | textarea rows=5 | minlength 20, maxlength 5000, required | Message * / الرسالة * | 235-254 |
| - | privacy note | p, link "Privacy" to policies#privacy | "Do not include urgent medical details or clinical records." / "يرجى عدم تضمين تفاصيل طبية عاجلة أو سجلات سريرية." | 256-259 |
| - | submit | button.tl-btn--primary | "Send message" / "إرسال الرسالة"; loading "Sending…" / "جارٍ الإرسال…" | 261-266 |

No placeholder attributes anywhere. `*` is an aria-hidden span on required labels. Client checks are in `.../public/js/filament/public/contact.js` (field config 4-69, submit 224-245). The form has `novalidate`.

**Validation rules** (`.../app/Http/Requests/PublicSite/ContactSubmissionRequest.php`):
- name: bail, required, string, min 2, max 120, not_regex control chars
- email: bail, required, string, max 254, not_regex, email:rfc
- phone: bail, nullable, string, max 30, not_regex, regex `/\A[0-9+().\-\s]{3,30}\z/u`
- enquiry_type: bail, required, Rule::enum(ContactEnquiryType)
- subject: bail, required, string, min 3, max 150, not_regex
- message: bail, required, string, min 20, max 5000
- prepareForValidation (lines 90-100): trim, collapse spaces, email lowercased, CRLF to LF in message.

**Messages** (`.../lang/en/public/contact.php` 47-66; `.../lang/ar/public/contact.php` 47-66). Identical in BRANCH, so the text is not repeated there.
| Key | EN | AR |
|---|---|---|
| validation_name_required | Enter your name. | أدخل اسمك. |
| validation_name_min | Name must be at least :min characters. | يجب أن يتكوّن الاسم من :min حرف على الأقل. |
| validation_name_max | Name must be at most :max characters. | يجب ألا يتجاوز الاسم :max حرفاً. |
| validation_name_not_regex | The name contains unsupported control characters. | يحتوي الاسم على أحرف تحكم غير مدعومة. |
| validation_email_required | Enter your email address. | أدخل بريدك الإلكتروني. |
| validation_email_email | Enter a valid email address. | أدخل بريداً إلكترونياً صحيحاً. |
| validation_email_max | Email must be at most :max characters. | يجب ألا يتجاوز البريد الإلكتروني :max حرفاً. |
| validation_email_not_regex | The email address contains unsupported control characters. | يحتوي البريد الإلكتروني على أحرف تحكم غير مدعومة. |
| validation_phone_max | Phone must be at most :max characters. | يجب ألا يتجاوز رقم الهاتف :max حرفاً. |
| validation_phone_regex | Enter a phone number using normal international phone formatting. | أدخل رقم هاتف بصيغة دولية صحيحة. |
| validation_phone_not_regex | The phone number contains unsupported control characters. | يحتوي رقم الهاتف على أحرف تحكم غير مدعومة. |
| validation_enquiry_type_required | Choose an enquiry type. | اختر نوع الاستفسار. |
| validation_enquiry_type_enum | Choose a valid enquiry type. | اختر نوع استفسار صالحاً. |
| validation_subject_required | Enter a subject. | أدخل موضوع الرسالة. |
| validation_subject_min | Subject must be at least :min characters. | يجب أن يتكوّن الموضوع من :min حرف على الأقل. |
| validation_subject_max | Subject must be at most :max characters. | يجب ألا يتجاوز الموضوع :max حرفاً. |
| validation_subject_not_regex | The subject contains unsupported control characters. | يحتوي الموضوع على أحرف تحكم غير مدعومة. |
| validation_message_required | Enter your message. | أدخل رسالتك. |
| validation_message_min | Message must be at least :min characters. | يجب أن تتكوّن الرسالة من :min حرف على الأقل. |
| validation_message_max | Message must be at most :max characters. | يجب ألا تتجاوز الرسالة :max حرفاً. |
| rate_limit_message | Too many contact requests have been submitted. Please wait before trying again, or email us directly. | تم إرسال عدد كبير جداً من طلبات التواصل. يرجى الانتظار قبل المحاولة مجدداً، أو راسلنا مباشرة عبر البريد الإلكتروني. |
| failure_message | We couldn’t send your message right now. Please try again, or email us directly at :email. | تعذّر إرسال رسالتك حالياً. يرجى المحاولة مجدداً، أو راسلنا مباشرة على :email. |
| success_message | Thank you. Your message has been received by the TheraLink team. | شكراً لك. تم استلام رسالتك من قبل فريق <span dir="ltr">TheraLink</span>. |

**Protection token** (`.../app/Domains/PublicIntake/Submissions/Support/ContactFormProtection.php`):
- Issued on every page render by `ContactPageData::make` (`.../Support/ContactPageData.php:39`). The hidden field is `_contact_token` (contact.blade.php:115).
- Token = base64url(JSON {nonce: 48 random chars, issued_at}) + "." + HMAC-SHA256(payload, app.key). Session keeps sha256(nonce) => issued_at, max 6 active (lines 19, 39).
- Checked and consumed by `verifyAndConsume`: length at most 512, signature, nonce present in session, timestamp matches. Age must be 2 s to 7200 s (lines 13-15, 82-83). A used token is removed.
- `ProtectContactForm` (`.../app/Http/Middleware/ProtectContactForm.php`): a non-empty `website` or a bad/replayed/too-fresh/expired token returns the **same neutral response**: 303 redirect to `contact.show` with no flash and no message (lines 37-42). It runs before validation and before the throttle.

**Turnstile:** none on the contact page, controller, or middleware.

**Throttle** (`.../app/Providers/PublicIntakeServiceProvider.php:20-49`, not AppServiceProvider):
- Limit 1: `perHour(5)` keyed by sha256 of lowercased email (`contact-email:`).
- Limit 2: `perDay(20)` keyed by sha256 of IP (`contact-ip:`).
- On limit: re-renders `public.contact` with HTTP **429** and `rate_limit_message` (lines 30-37). This is an HTML page with the form, not a separate error page.

**Success:** `ContactController::store` (`.../app/Http/Controllers/PublicSite/ContactController.php:81-83`) returns 303 to `contact.show` with flash `contact_success`. Shown as an inline `role=status` alert (contact.blade.php:63-68). Full page reload, empty form.
**Persistence failure:** 303 back with `withInput` (name, email, phone, enquiry_type, subject, message) and flash `contact_error` (ContactController.php:68-78). Shown as a `role=alert` with a mailto link (contact.blade.php:70-78).
**Validation failure:** Laravel FormRequest default, non-JSON, so 302 back with errors and old input. Shown in a summary (contact.blade.php:80-111) plus per-field feedback.

**Storage:** `ContactSubmissionService::submit` (`.../Services/ContactSubmissionService.php:22-41`) calls `ContactSubmissionRepository::create` (`.../Repositories/ContactSubmissionRepository.php:23-39`). Model `.../Models/ContactSubmission.php` (table `contact_submissions`). Fillable: name, email, phone, phone_digits, enquiry_type, subject, message, ip_address, user_agent, submitted_at. Base migration `database/migrations/2026_07_19_000001_create_contact_submissions_table.php:13-25`. Enquiry/submitted_at/viewed_at columns come from later migrations (2026_07_22_000003, 2026_08_22_*), not read line by line.

**Email:** synchronous in the request (`ContactSubmissionService.php:31-40`): `Mail::to(config('contact.to_email'))->send(new ContactFormReceived($data))`, wrapped in try/catch that logs `contact.mail_delivery_failed`. The user still sees success. Skipped for waiting_list.
- Mailable: `.../Mail/ContactFormReceived.php`. From `mail.from`, Reply-To = submitter, subject `[TheraLink Contact] {enquiry label} — {subject}` (lines 27-28). Blade view `resources/views/mail/contact-form-received.blade.php` (inline styles) and `-text`.
- Recipient config key: `contact.to_email` (`config/contact.php:6`, env CONTACT_TO_EMAIL, default info@theralink.cloud, the public address shown on the page).
- Dead code in PROD, no callers found: `.../app/Domains/Contact/Actions/SendContactSubmissionAction.php`, `.../app/Domains/Contact/Mail/ContactSubmissionMail.php`, `.../app/Http/Middleware/RejectContactHoneypot.php` (not in routes). There is no class named `SubmitContactFormAction` in PROD.

### A2. BRANCH

**Route:** same path, names and middleware (`/home/user/myproject/routes/site.php:34-37`).
**Page:** SSR React via `SitePage::make('marketing.contact', ...)` (`/home/user/myproject/app/Http/Controllers/PublicSite/ContactController.php:42-62`, cache false). Components: `/home/user/myproject/resources/js/site/pages/marketing/ContactPage.tsx`, `/home/user/myproject/resources/js/site/marketing/contact/ContactSections.tsx`.
**Form:** same field order and types. Phone is `PhoneCountryInput` (ContactSections.tsx:208-210), which loads options from JSON `waiting-list/phone-countries` (`ContactPageProps.php:43`). Enquiry options come from `form.enquiryTypes`.
**Submission:** JSON. `api.post(form.action, {...values, website, _contact_token})` (ContactSections.tsx:115-119). The form also has a normal `method=post` action, so no-JS posts still work via the PRG branch.
**Client validation:** zod (ContactSections.tsx:27-36), on blur, input and submit. Messages use `marketing.contact.js.*` (same text as PROD `js` keys).
**Server validation:** same rules (`/home/user/myproject/app/Http/Requests/PublicSite/ContactSubmissionRequest.php:26-38`). Message keys renamed to `marketing.contact.validation_*`, same text.
**Honeypot:** ContactSections.tsx:192-196.
**Token:** same `ContactFormProtection` logic (identical on the lines read). Returned in the JSON success body (ContactController.php:111) and page props.
**ProtectContactForm JSON neutral:** `{ok:false, reload:true}` (`/home/user/myproject/app/Http/Middleware/ProtectContactForm.php:41-43`). The React form calls `window.location.reload()` (ContactSections.tsx:121-124). HTML neutral is the same 303 as PROD.
**Turnstile:** none in the contact controller, middleware, page props or form.
**Throttle** (`/home/user/myproject/app/Providers/PublicIntakeServiceProvider.php:19-48`): same numbers and keys (5/hour email, 20/day IP). Response: JSON 429 `{ok:false,message}` for JSON clients (lines 30-34). For HTML it re-renders the React page with 429 (line 36). No separate 429 page.
**Success:** JSON `{ok:true, message, token}` (ContactController.php:110-112). Inline `role=status` alert (RichText), values reset, token rotated, no reload (ContactSections.tsx:127-133).
**Persistence failure:** JSON HTTP 500 `{ok:false,message}` (ContactController.php:91-93). Inline failure alert with mailto (ContactSections.tsx:134-140).
**Storage:** `/home/user/myproject/app/Domains/PublicIntake/Submissions/Services/ContactSubmissionService.php:19-29`. Creates the row via the repository (not diffed in detail), then dispatches `SendContactFormMailJob` (line 28, `afterCommit`).
**Email:** `/home/user/myproject/app/Domains/PublicIntake/Submissions/Jobs/SendContactFormMailJob.php`. ShouldQueue, tries 3, timeout 60, backoff [30,120] (lines 29-37). `handle` sends `Mail::to(config('contact.to_email'))` (lines 69-70). `failed()` logs `contact.mail_delivery_failed` (lines 73-85).
- Mailable: `/home/user/myproject/app/Domains/PublicIntake/Submissions/Mail/ContactFormReceived.php`. It is a ReactMailable with locale `en` (line 22). Subject `__('mail.contact_received.subject')` = `[TheraLink Contact] :type — :subject` (`/home/user/myproject/lang/en/mail.php:41`), same shape as PROD. Template `contact-received` = React `/home/user/myproject/resources/js/mail/ContactReceivedMail.tsx`. Same field list. Phone display via `PhoneDisplayFormatter`, missing text `mail.contact_received.phone_missing` (value not read; PROD shows "Not provided").

### A3. Differences (PROD to BRANCH)
1. Submit transport: HTML POST with PRG (PROD) to JSON via axios, inline messages, no reload on success (BRANCH). No-JS still works in BRANCH.
2. Placeholders: BRANCH adds four (`marketing.contact.name_placeholder` "Your full name" / "اسمك الكامل"; `email_placeholder` "you@example.com" (both); `subject_placeholder` "What is your message about?" / "ما موضوع رسالتك؟"; `message_placeholder` "Tell us how we can help…" / "أخبرنا كيف يمكننا مساعدتك…"). PROD has none. Lang refs: `/home/user/myproject/lang/en/marketing.php:310-313`, `.../lang/ar/marketing.php:310-313`.
3. Email: PROD synchronous, catches errors, success shown regardless. BRANCH queued job, 3 tries, backoff 30/120, needs a queue worker. Delivery is now asynchronous.
4. Email template: Blade (PROD) to React mail (BRANCH). Subject and field list match; visual styling not compared.
5. 429: PROD and BRANCH both return HTML 429 with the form (same status); BRANCH also returns JSON 429 to JSON clients and shows it inline.
6. Neutral (honeypot or bad token): PROD redirect for all clients; BRANCH JSON `{ok:false,reload:true}` (page reloads) for JSON clients.
7. Success JSON carries a rotated `token`, so the next submit works without a reload.
8. Phone: PROD static Blade component; BRANCH React `PhoneCountryInput` with JSON options. NOT VERIFIED in detail.
9. Validity hint "Looks good." (`marketing.contact.js.field_valid`): PROD green (#16a34a), BRANCH muted hint text.
10. Submit loader: PROD heartbeat loader; BRANCH shadcn Spinner.
11. Dead code: `RejectContactHoneypot` not present in BRANCH. Other PROD dead classes not checked in BRANCH.

### A4. Backend path: unchanged vs PROD?
**Unchanged (checked on the lines read):**
- Validation rules and message text (ContactSubmissionRequest.php); prepareForValidation normalisation.
- ContactFormProtection (issue and verify, constants 2 s / 7200 s / 6 nonces).
- ContactPageData (token issue, safe form values, enquiry options, contact email).
- Honeypot and token check order in ProtectContactForm.
- Rate-limit definitions and keys.
- DTO fields and the repository `create` call.
- Mail subject shape, From, Reply-To and recipient key `contact.to_email`.

**Changed:**
- (a) Email is queued (`SendContactFormMailJob`) instead of sent inline. The try/catch moved to the job's `failed()`.
- (b) Mail is a ReactMailable with a React template, locale forced to `en`.
- (c) JSON branches added to ContactController, ProtectContactForm and the throttle response.
- (d) Lang namespace moved from `public/contact.*` to `marketing.contact.*`, plus four placeholder keys.
- (e) Page props now go through SitePage and ContactPageProps.

**Possible risk (inferred from code, not run):** in BRANCH, if `dispatch` throws after the row is inserted (ContactSubmissionService.php:21 then :28), the controller's catch (ContactController.php:85-106) logs "persistence failed" and shows the failure message, although the row exists. That can lead to duplicate submissions. PROD has no such path, because its mail failure is caught inside the service.

---

## B. Contact page layout (section table)

Format: PROD (`.../public/css/filament/public/contact.css` plus `home.css` tokens) vs BRANCH (Tailwind classes in ContactSections.tsx, `site.css`, `tokens.css`, shadcn ui). Colours: PROD `--tl-blue` #1A6B9E; BRANCH `--primary` = `--brand` #1a6b9e under the site portal (`site.css:40-42`, `palette.css:8`).

| Element | PROD | BRANCH | Match |
|---|---|---|---|
| Page bg | #fff (contact.css 9, 30) | bg-background = #fff (tokens.css 12) | YES |
| Section top padding | calc(nav-clearance + 1rem) = 12px+56px+16px = **84px** (contact.css 29; home.css 81-83) | First-block rule forces calc(4.5rem + 2rem) = **104px**, overriding pt-6 (site.css 70-72; ContactSections.tsx 298) | NO (about 20px) |
| Section sides | clamp(1.25rem,4vw,2rem) | same | YES |
| Section sides <=480px | 1rem (contact.css 437) | no rule | NO |
| Section bottom | clamp(2rem,4vw,3rem) | same | YES |
| Container | min(100%,1040px) | w-[min(100%,1040px)] | YES |
| Header | mb 1.5rem; max-w 36rem | mb-6; max-w-xl (36rem) | YES |
| Eyebrow | .6875rem, 800, .14em, lh 1.3, uppercase, mb .5rem, blue | text-caption (.6875rem), extrabold, tracking .14em, leading 1.3, uppercase, mb-2, text-primary | YES |
| H1 | clamp(1.5rem,3vw,1.875rem), 700, -0.03em, lh 1.2, balance, blue | same sizes, bold, tracking, leading, text-balance, text-primary | YES |
| Lead | .9375rem, lh 1.55, max 40ch, mt .5rem, #6B7280 | text-body-sm (.9375rem), leading 1.55, max-w 40ch, mt-2, text-muted-foreground (#667085) | NEAR (colour) |
| Grid columns / gap | minmax(0,1fr) minmax(18rem,22rem), gap 1.25rem | same | YES |
| Grid collapse | 860px (contact.css 415) | 900px (ContactSections.tsx 301) | NO |
| Panel / aside radius, bg | .875rem, #fff | rounded-[0.875rem], bg-background | YES |
| Panel padding | 1.25rem 1.35rem | px-[1.35rem] py-5 | YES |
| Aside padding | 1.1rem 1.15rem | same | YES |
| Panel border | rgba(15,23,42,.08) | border-foreground/10 | NEAR |
| Panel shadow | 0 1px 2px .04 + 0 8px 24px .06 | shadow-card (0 1px 3px .06 + 0 1px 2px .04) | NO |
| Form gap | .85rem | gap-[0.85rem] | YES |
| Field-row gap | .75rem (RTL 1rem) | gap-3 (no RTL override) | YES LTR / NO RTL |
| Label to control gap | .35rem | Field gap-1 (.25rem) (spa/components/common/Field.tsx:44) | NO |
| Label | .78rem, 600, #374151, lh 1.35 | Label component not read | NOT VERIFIED |
| Input height | 2.5rem (40px) | h-9 (36px) (spa/components/ui/input.tsx:10) | NO |
| Input font | .875rem always | text-base (16px) below md, md:text-sm (14px) | NO (16px on mobile) |
| Input radius | .6rem (9.6px) | rounded-md = calc(radius .75rem - 2px) = 10px | NEAR |
| Input padding | 0 .85rem | px-3 (12px) | NEAR |
| Input border / focus | #d1d5db; focus #3e6ab3 + 3px rgba(62,106,179,.12) | border-input #e5e7eb; focus border-ring + ring-[3px] ring-ring/50 (ring = primary) | NO |
| Select | appearance none, custom arrow, 2.5rem | Select component not read | NOT VERIFIED |
| Textarea | rows 5; min-h 5.5rem; padding .65rem .85rem; lh 1.5 | rows={6} (ContactSections.tsx 226); Textarea not read | NO (rows) |
| Field error | p .75rem, 500, #ef4444, lh 1.4 | span text-error font-normal text-destructive (FormFieldError.tsx 20); weight 400, colour from token (default #e11d48) | NO |
| Valid hint | green #16a34a, .75rem, 500 | FieldDescription text-label, muted | NO |
| Privacy note | boxed: padding .65rem .75rem, radius .5rem, 1px border, bg 5% blue, .8125rem, lh 1.5 | plain p text-xs leading-normal, no box (ContactSections.tsx 229) | NO |
| Submit | min-w 8.5rem, min-h 2.625rem, radius .625rem, shadow 0 8px 18px, justify-start; full width <=480px | ui Button default h-9, px-4, text-sm, rounded-md, no min-w | NO |
| Submit loader | heartbeat loader | Spinner | NO |
| Alerts | .875rem, padding .75rem .85rem, radius .625rem, 1px border; error tint #FFF7F6, 3px red inline-start | shadcn Alert variants (not read) | NOT VERIFIED |
| Info block | padding .75rem 0; grid 2rem + 1fr; gap .65rem; border-top | py-3.5 (.875rem); flex, gap-3; icon box size-9 (2.25rem) (ContactSections.tsx 247-248) | NO |
| Info h3 | .8125rem, 700, lh 1.3, mb .2rem | text-sm (.875rem), font-bold, mb-1 | NO |
| Info p | .8125rem, lh 1.45, secondary | text-sm, leading-normal (1.5) | NO |
| Email link | .8125rem, 700 | text-sm, font-semibold | NO |
| Aside h2 | 1.05rem, 700, -0.02em, lh 1.25, blue | text-[1.05rem], bold, tracking, leading-tight | YES |
| Aside sticky top | calc(56px + 1rem) = 72px (contact.css 91) | top-20 = 80px | NO |
| Aside collapse | 860px | 900px | NO |

**Head (the contact page's `<head>`):** matches on title, description, OG (locale ar_SA, alternate en_US, site name, image 1672x941), Twitter summary_large_image, canonical, hreflang en/ar/x-default, theme-color #0A1F2E. BRANCH: `MarketingHead.tsx:20-47`, `MarketingSeo.php:22-43`. Font preload file differs: PROD `ibm-plex-sans-arabic-wght-normal.woff2`, BRANCH `ibm-plex-sans-arabic-arabic-400-normal.woff2`. Both files exist in their own tree.

---

## C. Blog

**Is it live in PROD?** Yes. Routes registered at `.../routes/web.php:76-79` (plus feed, media, sitemap, llms). Nav link `.../resources/views/partials/public-nav.blade.php:44, 90`, hidden for `ar` unless Arabic is enabled (line 6). Whether posts exist is data, not verified.

**Routes** (identical in BRANCH: `/home/user/myproject/routes/blog.php:34-43`):
- `/{locale}/blog` (blog.index)
- `/{locale}/blog/category/{slug}` (blog.category)
- `/{locale}/blog/{slug}` (blog.show)
- `/{locale}/blog/feed` (RSS, blog.feed; route order matters)
- `/sitemap.xml`, `/llms.txt`, `/media/blog/{postUuid}/{imageUuid}/{variant}.webp` (hero|card)
- Preview: `/blog-preview/{post}` (signed, admin), `/blog-preview/{post}/open`
- All have an `/en` or `/ar` prefix. Un-prefixed `/blog` is handled by ResolvePublicLocale (`routes/web.php:50-51`), not read in detail.

**Arabic:** off by default (`.../config/blog.php:10`, env BLOG_ARABIC_ENABLED, false; BRANCH the same). With it off, any `/ar/blog...` returns **302** to the English equivalent, query string kept, or to the EN index (`.../app/Http/Middleware/RedirectArabicBlog.php:18-44`). Feed `/ar` goes to the EN feed. Hreflang and sitemap alternates are emitted only when enabled. The nav Blog link is hidden in `ar` (`SiteChromeResource::blogVisible`, BRANCH). BRANCH matches: `RedirectArabicBlog` is imported in `routes/blog.php:8`, and `BlogIndexResource.php:25` checks the flag.

**Index (PROD `.../resources/views/public/blog/index.blade.php`):**
- Head (1-24): title = seo_title, or "{category} | {seo_title}"; description = category description or seo_description; canonical; robots `noindex,follow` when `q` is set; alternates only when Arabic is on; CollectionPage JSON-LD (featured + posts, ItemList).
- Sections: hero (eyebrow, one h1, lead, GET search form, `q` maxlength 100; lines 27-40); category pills nav (43-50); "Search results" h2 (52-54); featured (56-71, image + eyebrow "Featured · category" + h2 + excerpt + byline/time/minutes); latest grid (73-83); pagination `onEachSide(1)` (82); empty state (84-90); closing CTA (93-102: "Start free trial" to contact, "See features" to home#features).
- Grid: 1 col, 2 col at 640px, 3 col at 1024px, gap 1.5rem (`.../public/css/filament/public/blog.css:406-422`).

**Index (BRANCH):** `/home/user/myproject/resources/js/site/pages/blog/BlogIndexPage.tsx:14-55`, with `BlogIndexResource.php:23-96` (same robots, alternates, CollectionPage). Hero `blog/BlogHero.tsx:10-40`, category nav `blog/CategoryNav.tsx`, featured `blog/FeaturedPost.tsx`, grid `blog/PostGrid.tsx:6-19` (sm:2 cols, lg:3 cols, gap-5), card `components/content/BlogCard.tsx:16-36`, pagination `components/content/BlogPagination.tsx:10-87` (`maxVisible = 7`), empty `blog/EmptyBlog.tsx`, closing CTA via shared `ClosingCta`.

**Article (PROD `.../resources/views/public/blog/show.blade.php`):**
- Head (20-40): title = meta_title or title; description = meta_description or excerpt; canonical; robots = post robots (preview: `noindex,nofollow`); og:type article; og image = hero URL with dims; twitter summary_large_image; hreflang only when Arabic on; RSS link and theme-color #FAFBFD (`layouts/blog.blade.php:6, 10`); organization JSON-LD.
- JSON-LD: `components/blog-article-json-ld.blade.php:2-40`: BlogPosting (headline, description, image ImageObject with dims, datePublished, dateModified, author Person, publisher Organization with sameAs, inLanguage, mainEntityOfPage, articleSection), BreadcrumbList (Home, Blog, Category), FAQPage when FAQs exist.
- Layout: header (breadcrumbs 47-55, category pill 56, h1 57, byline 58-68 incl. updated and minutes); cover (72-76, eager, sizes `(min-width:1220px) 1076px, 100vw`); two columns (78-119): quick answer (80-85), mobile TOC `<details>` (87; shown only with >=3 headings), body (89), FAQ `<details>` (91-101), author (103-107), CTA (109-113; category copy or generic, button to contact); right desktop TOC (116-118); related grid (122-131).

**Article (BRANCH):** `/home/user/myproject/resources/js/site/pages/blog/BlogArticlePage.tsx:12-50`. Head: `app/Http/Resources/Blog/BlogArticleResource.php:24-97` and `BlogHead.php:28-51` (themeColor #FAFBFD, feed link, fonts). JSON-LD: `BlogArticleResource.php:107-154` (BlogPosting, BreadcrumbList, FAQPage). Sections: `blog/ArticleHeader.tsx`, `blog/ArticleSections.tsx` (QuickAnswer, ArticleFaq, AuthorBox, ArticleCta), `components/content/BlogToc.tsx` (MIN_ITEMS 3, lines 10, 36, 50), `blog/ArticleBody.tsx`, related `PostGrid`.

**Images** (both sides identical in attributes):
- PROD `components/blog-image.blade.php:6-16`: src = hero (1600w max), srcset `card 800w, hero 1600w`, sizes per call, width/height from `variantDimensions('hero')` (`app/Domains/Blog/Models/BlogPostImage.php:26-31`), alt, `loading=lazy` (or eager: `fetchpriority=high`), `decoding=async`.
- BRANCH `components/content/BlogImage.tsx:13-28` and `app/Http/Resources/Blog/BlogImageResource.php:19-35`: same.
- Variants: hero 1600w, card 800w, WebP quality 82 (`app/Domains/Blog/Services/BlogImageService.php:56-57`).
- Sizes: card `(min-width:1024px) 380px, (min-width:640px) 50vw, 100vw`; featured `(min-width:900px) 55vw, 100vw`; cover `(min-width:1220px) 1076px, 100vw`. Body images (`BlogContentRenderer.php:113-119`, same in both): `sizes (min-width:1024px) 46rem, 100vw`, lazy, async.
- CSS difference: PROD card, featured and cover images use a fixed 16:9 aspect ratio with object-fit cover (blog.css:274-283). BRANCH uses `h-auto w-full rounded-lg object-cover` (BlogImage.tsx:16), so the ratio follows the source.

**Collection and sitemap SEO:**
- Sitemap, PROD `app/Http/Controllers/PublicSite/BlogSeoController.php:41-44`: static entries home, about, contact, policies. **No /blog entry.** BRANCH `/home/user/myproject/app/Http/Controllers/PublicSite/BlogSeoController.php:42-46`: adds `['blog','weekly','0.8']` with hreflang only when Arabic is on.
- llms.txt, PROD `BlogSeoController.php:155-158`: hard-coded tagline and "Main pages". BRANCH adds `## Entity facts` from `site.entity.*` keys (lines 164-174).
- RSS feed: same structure. Description `blog.seo_description` in BRANCH, `public/blog.seo_description` in PROD. Same text.

**Visual differences (blog):**
| Element | PROD | BRANCH |
|---|---|---|
| Index hero | pale-green gradient, dark text, h1 weight 600, clamp(2rem,4.2vw,3.25rem), max 22ch (blog.css 67-109) | `bg-hero-gradient` (navy to blue to primary to accent), white text, h1 font-extrabold text-display-sm (BlogHero.tsx:14, 17) |
| Container width | min(100%,1220px) + gutter clamp(20px,5vw,72px) (blog.css 21, 49-53) | w-site = min(100% - 2.5rem, 72rem) (site.css 36-38), max 1152px |
| Card | radius 1.5rem; body padding 1.25rem 1.375rem 1.5rem; hover lift translateY(-3px) (blog.css 233-264, 285-291) | rounded-xl, p-4, hover shadow only (BlogCard.tsx:21) |
| Card image | 16:9 crop | natural ratio |
| Article CTA | gradient pale-blue to pale-green, centered, blue h2 600 (blog.css 1041-1070) | bg-site-navy, white, left-aligned (ArticleSections.tsx:59) |
| Pagination window | Laravel onEachSide(1) | maxVisible 7 |
| Article h1 | max 22ch, weight 600 | max-w-4xl, weight 800 |
| Article header bg | not verified | bg-primary/5 (ArticleHeader.tsx:12) |

Blog date format matches (`DisplayDate::FORMAT` = 'M j, Y'). Blog copy matches, see E.

---

## D. 404 and other error pages

**PROD 404:** `.../resources/views/errors/404.blade.php`, standalone (no errors.layout, no site nav).
- Status **404**: `Route::fallback(NotFoundFallbackController)` (`.../routes/web.php:209-218`) throws NotFoundHttpException (`.../app/Http/Controllers/NotFoundFallbackController.php:28-46`). Other verbs (POST/PUT/PATCH/DELETE/OPTIONS) use a no-web-group fallback (web.php:220-226), so they get the guest page with no session.
- Head: `<title>404 - Page Not Found | TheraLink</title>`, robots noindex, favicon, manrope.css, `errors-404.css`, `errors-404.js` (defer, nonce) (404.blade.php:21-31).
- Body (36-133):
  - Logo `Images/Logo-dashboards.svg` 151x40 (40-44).
  - "Error 404" code (45).
  - h1 "This page pulled a muscle." (46). Message "The page you are looking for does not exist or has moved. Let's get you back on track." (47). The page never shows the requested URL.
  - Actions (49-54): primary link `$notFound->homeLabel` to `homeUrl`. Guest: "Back to home", to `/{locale}/home` if the first segment is en or ar, else `/` (`.../app/Core/ErrorPages/NotFoundPageContext.php:66-86`). Signed-in: "Back to dashboard" to the role's home path (lines 49-60). "Go back" button only for signed-in users (line 51-53), hidden until JS finds history or a same-origin referrer (`public/js/errors-404.js:890-903`).
  - Spine illustration, vertebra SVG (`resources/views/errors/partials/not-found-spine.blade.php`, large; geometry not read). Puzzle panel (67-80): "Rotate and drag the 6 loose bones back into place." (count from `config/not_found_page.php:35`), tip, keyboard help, "Shuffle again".
  - Neck stretch (83-130): toggle "Try a 20 second neck stretch" (`stretch_seconds` 20, config line 17; clamp 5-120), hidden until JS. Panel: head-and-neck figure, countdown ring (120 viewBox), 4 steps: Tilt right, Tilt left, Chin to chest, Neck roll (124-128), "All done. Your neck thanks you." (119), "Start again".
- Animation/JS (`public/js/errors-404.js`): puzzle with snap distance 9 (config line 37), arrow step 4, Shift x4, idle hint after 4 s (config line 41) where one bone wobbles, settle/turn/return tweens (lines 236-237, 507, 542, 590), stretch ticks every 250 ms (915-916, 1040) with "Close stretch" (1046). Reduced-motion respected (22, 84-85). Without JS the spine renders aligned and game and stretch stay hidden.
- Copy is English only, regardless of locale.

**PROD other error pages** (Blade, `errors/layout.blade.php`, errors.css): 401, 402, 403, 419, 429, 500, 503, and `maintenance.blade.php`. Headings and messages match BRANCH `lang/en/errors.php` exactly for 401, 402, 403, 419, 429, 500, 503. Actions: 401/402 "Go to Login"; 403 dashboard/login; 419 Refresh/dashboard/login; 429 "Wait and Retry" + "Return to Login"; 500 "Go Back to Login" + "Try Again"; 503 "Refresh Page" + "Return to Login". `maintenance.blade.php` has heading "Under maintenance" and message from `MaintenanceModeService::BLOCKED_MESSAGE` (line 15). PROD has no Blade for 400, 405, 410, 413 (Laravel default).

**BRANCH 404:** `/home/user/myproject/resources/js/site/pages/ErrorPage.tsx`.
- Responder `/home/user/myproject/app/Http/Errors/ErrorPageResponder.php`: PAGE_STATUSES includes 404 (line 32). `SitePage::make("errors.{$status}", ..., $status)` (line 62) keeps the **404 status**. Hook in `/home/user/myproject/bootstrap/app.php:117-124`. No fallback route in BRANCH; the 404 comes from Laravel's NotFoundHttpException.
- Page: `StatusLayout` (`resources/js/site/components/layout/StatusLayout.tsx:17-50`): centered card max-w-md, 4rem icon, "404" text-5xl bold (line 42), h1 text-2xl semibold (43), message text-sm. No logo, no nav. Meta robots noindex (ErrorPage.tsx:48). Title "404 - Page Not Found | TheraLink" (lang `errors.page_title`, lang/en/errors.php:7).
- Copy: heading "Page Not Found", message "The page you're looking for doesn't exist or has been moved." (lang/en/errors.php:38-41). AR "الصفحة غير موجودة" (lang/ar/errors.php:38-40).
- Actions: `ClientErrorActions` only (ErrorPage.tsx:79-80, 85-88): one button "Go to Login" to `/login`, for guests **and** signed-in users.

**404 differences:**
- Heading and message differ (PROD "This page pulled a muscle." vs "Page Not Found").
- No home link on BRANCH. Guests go to login, not the locale home.
- No "Back to dashboard" for signed-in users.
- No Go back, no logo, no spine, puzzle or neck-stretch.
- PROD copy is English-only; BRANCH is translated (AR present).
- Status 404 is preserved on BRANCH.

**Other BRANCH differences:**
- BRANCH adds React pages for 400, 405, 410, 413 (PROD uses Laravel default).
- Maintenance: BRANCH 503 uses `StatusLayout` with "Service Unavailable"; the PROD "Under maintenance" heading and message have no BRANCH lang key in lang/en/errors.php. BRANCH maintenance handling not verified further.
- 500/502/503 pages are prerendered static HTML (`public/build/errors/*.html`) on BRANCH.
- 429 from the contact limiter is the contact page itself on both sides (not an error page).

---

## E. Lang keys whose text differs PROD vs BRANCH

**Contact** (`lang/{en,ar}/public/contact.php` PROD vs `lang/{en,ar}/marketing.php` 280-364 BRANCH): all shared keys identical in EN and AR (meta, og, twitter, eyebrow, labels, enquiry types, privacy, submit, aside, rate_limit, failure, success, all validation messages, attribute names, js). Differences:
- BRANCH adds `name_placeholder`, `email_placeholder`, `subject_placeholder`, `message_placeholder` (lang/en/marketing.php:310-313; lang/ar/marketing.php:310-313). PROD has none.

**Blog** (`lang/{en,ar}/public/blog.php` PROD vs `lang/{en,ar}/blog.php` BRANCH): all shared keys identical in EN and AR (seo_title, seo_description, label, heading, search_*, all_categories, featured, minutes, published, updated, by, reviewed_by, empty_*, search_empty_*, clear_search, cta_*, start_trial, see_features, home, breadcrumb_label, blog, quick_answer, contents, faq, about_author, platform_sentence, related, generic_cta_*, category_ctas, on_this_page, latest_articles, category_nav_label, pagination_label, previous, next, page_of, go_to_page, current_page, table_scroll_hint, table_label, preview_notice, draft_label). Differences:
- PROD only: `intro` (en line 8, ar line 8) and `read_article` (en line 46, ar line 46). Neither key is referenced in PROD code (grep found no matches), so this is harmless.

**Errors:**
- PROD error copy is hard-coded in Blade (English only), no lang files. BRANCH is `lang/{en,ar}/errors.php`.
- Shared codes: EN text identical (401, 402, 403, 419, 429, 500, 503). PROD has no AR.
- 404 differs: PROD "This page pulled a muscle." / "The page you are looking for does not exist or has moved. Let's get you back on track." vs BRANCH "Page Not Found" / "The page you're looking for doesn't exist or has been moved."

**Mail:** PROD mail copy is hard-coded EN. BRANCH `lang/en/mail.php` `contact_received` (subject shape identical). Phone-missing text: PROD "Not provided" (contact-form-received.blade.php:33) vs BRANCH `mail.contact_received.phone_missing` (value not read).

---

## NOT VERIFIED (not read or not diffed)
- BRANCH `Label`, `Select`, `Textarea`, `ui/alert`, `ClosingCta`, `Prose`, `ArticleMeta` styling, `EmptyState`, `PhoneCountryInput`, and the full `site.css` for blog classes.
- PROD `x-phone-country-input-static` internals and the 404 spine geometry (`not-found-spine.blade.php`, 449 lines).
- BRANCH `ContactSubmissionRepository`, `ContactSubmissionData`, `ContactEnquiryType`, models and migrations (only PROD-side columns read).
- PROD `ResolvePublicLocale` (un-prefixed `/blog` and `/contact` redirects) and BRANCH `BlogMediaController`.
- Full PHP diff of `BlogContentRenderer`, `PublicBlogService`, `BlogPostImage` (only the relevant lines compared).
- Whether PROD or BRANCH blog has real published posts (data, not code).
- Runtime rendering and any tests.
