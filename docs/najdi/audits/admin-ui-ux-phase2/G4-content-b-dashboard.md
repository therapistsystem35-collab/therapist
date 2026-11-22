# G4 Content B and Dashboard

Items 11 (Blog posts), 12 (Blog form), 13 (Blog categories and the category form), 1 (Dashboard).

## Files changed
- `resources/js/spa/pages/admin/BlogPosts.tsx`: item 11.
- `resources/js/spa/pages/admin/BlogPostForm.tsx`: item 12.
- `resources/js/spa/pages/admin/BlogCategories.tsx`: item 13 (list and form page share this file).
- `resources/js/spa/pages/admin/Dashboard.tsx`: item 1.
- Tests: `BlogPostForm.test.tsx` (3 assertions, 1 new test), `BlogCategories.test.tsx` (2 tests), `Dashboard.test.tsx` (3 assertions).
- `lang/en/admin.php`, `lang/ar/admin.php`: groups `blog_posts`, `blog_post_form`, `blog_categories`, `dashboard` only (same English in both; `php -l` clean).
- `BlogMarkdownEditor.tsx` and `BlogCategoryForm*` were not changed (the form lives in BlogCategories.tsx).

## Blog form SEO counters: cause and fix
Cause: the client counted the field's value, and the value is empty. The meta title and meta description are left blank on purpose. The server fills a blank one with the post title or excerpt at save time (`BlogPostDefaults.php:23-27`). The form shows that fallback as the placeholder, in grey, so the field looks filled while its length is 0. The counter was correct about the field and wrong about what will be saved. This is a client problem; no backend change.
Fix: `Counter` now takes `inheritedFrom`. With an empty meta title it counts the post title, with an empty description it counts the excerpt, and it appends "taken from the post title" or "taken from the excerpt". A typed value is counted as before, with no suffix. The "outside the suggested range" warning now also fires on an inherited value, which is real, since that text is what gets saved. New test: "counts the title and excerpt a blank meta title and description will use, and says so".

## Parity tables

### 11 Blog posts
| Item | Before | After | Note |
|---|---|---|---|
| Image, Title, Category, Status, Published, Updated, Actions columns | all | all | none removed |
| Language badge | after the title | before the title (table and phone) | |
| Status | `Badge` success/neutral | `StatusBadge` published/draft | label Published/Draft unchanged |
| Published date | server text | `formatDate` when parseable, else as sent | same date, same text |
| Updated | server "2 days ago" on every row | server relative text inside 24 hours, else `formatDate` of the exact stamp; exact date and time on hover | see needs backend |
| Phone row | `Category · Published` text | language badge, title; category and status pill | T3 |
| Row actions | `RowActions` | `appearance="admin"`; actions column `sticky: 'end'` | Edit stays the visible action |
| Filters | FilterBar default | `appearance="admin"` with `activeCount` | Language filter still hidden when Arabic is off |
| Table, empty state | default | `appearance="admin"` | |
| Header | default | `layout="admin"`; View blog and Write a post sit directly in the header actions | |

### 12 Blog form
| Item | Before | After |
|---|---|---|
| Delete this post | solid red `danger`, inside the main column (before Publish on phones) | `danger-outline` in its own Danger zone card at the very end of the page, after the form |
| Delete confirm | "Confirm", generic body | button "Delete post"; an impact box names the post: "“Title” and all of its images will be removed."; the existing body stays |
| Publish confirm | "Confirm" | "Publish post" |
| Unpublish confirm | "Confirm" | "Return to draft" |
| Header copy | "Add pictures from the Inline images card." | "Add pictures under More options, in Inline images." |
| More options title | uppercase through the shared card | sentence case, set with `normal-case` inside the title node (the shared card was not touched) |
| Status in the Publish card | `Badge` | `StatusBadge` |
| SEO counters | 0 | see above |
| Header | default | `layout="admin"` |
| R2 images, publish rules, checklist, save intents | unchanged | unchanged |

### 13 Blog categories
| Item | Before | After |
|---|---|---|
| Active column | `Checkbox` per row | `StatusBadge` Active/Inactive |
| Activate and deactivate | the checkbox | "Activate" / "Deactivate" in the row menu, same request |
| Up and Down | text buttons | `IconButton`s "Move Rehab up" / "Move Rehab down", disabled at the ends and while saving; still hidden while searching |
| Order column | numeric (header right-aligned, controls left) | start-aligned header over the number and its buttons |
| Phone row | `slug · 3` | slug, "3 posts", status pill |
| Actions | `RowActions` | `appearance="admin"`, sticky end |
| Subtitle | "...appear as filters at the top of it." | "Categories group posts and appear as filters on the blog." (list and form) |
| Form: Active switch | `Switch` | `AdminSwitch`, same `aria-checked` and labels |
| Header, filter bar, table, empty state | default | admin variants |
| Delete (menu, confirm, blocked while posts exist) | unchanged | unchanged |

### 1 Dashboard
| Item | Before | After |
|---|---|---|
| Eight metrics | `StatGrid` auto-fit | `AdminStatCard` in `StatGrid columns="auto"` (4 x 2 at 1280, two columns below) |
| Counts | local `Intl en-US` | `formatCount` (same output) |
| Users online | hint text plus a "View" button inside the card | the whole card is the link (one stretched button named "View online accounts", a "View" cue in the text); connecting state: pulsing dot, "Connecting…", "Waiting for live updates" |
| Monthly revenue | value, delta, "vs. $3,900 prior month" hint | helper "This month"; delta with its period "vs. $3,900 prior month"; no prior month: helper "This month · No prior-month data yet" |
| Expiring in 7 days | "Action" badge | `StatusBadge` expiring |
| Needs attention | four cards, always coloured, Urgent / Review / Monitor / New badges | muted at 0, coloured above 0; badge only above 0, with the map word (Expired, Overdue, Near limit, Pending activation) |
| Recent activity | boxed rows: text, meta, time and badge in two stacked blocks | a Card with one line per event: type badge, text, meta, time |
| Quick actions | five tiles beside the activity list | a compact row of secondary buttons under Needs attention |
| Phone order | metrics first | Needs attention, Quick actions, metrics, activity (CSS order only) |
| Online accounts drawer | default table | `appearance="admin"`, same columns |
| Empty states | default | `appearance="admin"` |

## Relabels (old to new)
- Blog posts filter options: "Status" to "All statuses", "Language" to "All languages", "Category" to "All categories". The field labels are unchanged.
- Blog form confirm button: "Confirm" to "Publish post" / "Return to draft" / "Delete post".
- Blog form subtitle: "...from the Inline images card." to "...under More options, in Inline images."
- Blog categories subtitle: "...appear as filters at the top of it." to "...and appear as filters on the blog."
- Blog categories phone meta: "slug · 3" to "slug", "3 posts".
- Dashboard subtitle: "Central control center for therapists, patients, billing, storage, and platform health." to "Platform health, billing and what needs attention."
- Dashboard badges: Urgent to Expired, Review to Overdue, Monitor to Near limit, New to Pending activation, Action to Expiring.
- Dashboard revenue: hint "vs. $X prior month" moved to the delta period; "No prior-month data yet" to "This month · No prior-month data yet".

## Removed
- No data was removed. The only drops: the Urgent / Review / Monitor / New badges show only when the count is above 0 (the count and hint stay). The unused "Up" / "Down" buttons were replaced by the labelled icon buttons.
- Keys removed: `blog_categories.up`, `.down`, `.active_name_en`; `blog_post_form.confirm`; `dashboard.no_prior_month_data_yet`, `.action`, `.urgent`, `.review`, `.monitor`, `.new`.
- Keys added: `blog_posts.all_statuses`, `.all_languages`, `.all_categories`; `blog_post_form.counter_from_title`, `.counter_from_excerpt`, `.delete_impact`, `.untitled_post`, `.delete_post`, `.return_to_draft`, `.publish_post`; `blog_categories.activate`, `.deactivate`, `.move_up`, `.move_down`; `dashboard.waiting_for_live_updates`, `.revenue_period`, `.revenue_period_no_prior`.

## Test changes
| File | Assertion | Old | New |
|---|---|---|---|
| `Dashboard.test.tsx` | expiring card | `Expires in 2–7 daysAction` | `Expires in 2–7 daysExpiring` |
| `Dashboard.test.tsx` | attention card | `Expired subscriptionsUrgent2` | `Expired subscriptionsExpired2` |
| `Dashboard.test.tsx` | attention card | `Payment alertsReview1` | `Payment alertsOverdue1` |
| `BlogPostForm.test.tsx` | publish confirm button | `Confirm` | `Publish post` |
| `BlogPostForm.test.tsx` | unpublish confirm button | `Confirm` | `Return to draft` |
| `BlogPostForm.test.tsx` | delete confirm button | `Confirm` | `Delete post` |
| `BlogCategories.test.tsx` | switch a category | press checkbox `/active.*Rehab/` | open "More actions for Rehab", press menuitem "Deactivate" (same PATCH) |
| `BlogCategories.test.tsx` | reorder | buttons "Up" / "Down" | buttons "Move Rehab up" / "Move Rehab down" / "Move Sport down"; hidden-while-searching checks `/^Move .* (up|down)$/` |
| `BlogPostForm.test.tsx` | new test | none | SEO counters count the inherited title and excerpt |

## Needs backend
- Blog posts "Updated": the list sends only `diffForHumans` text and an `M j, Y H:i` string, no ISO timestamp. `formatRelativeOrDate` cannot run without one, and parsing the exact string in the browser would skew by the server time zone. The page keeps the server's relative label inside 24 hours and uses the shared date format after that. Smallest fix: add a raw `updated_at_iso` to `BlogPostRowResource` (the file is not at `app/Http/Resources/Blog/BlogPostRowResource.php` in this tree; search for it).
- Blog form Publish card: `published_at` and `content_updated_at` are server-formatted text ("Nov 21, 2026 · 19:53"), so they stay as sent. A raw ISO value would let them use `formatDateTime`.
- Dashboard revenue: `current_label` and `prior_label` are server-formatted compact currency ("$1.2k"), and `change_label` is server text. The period shown ("This month") is a fixed label, true to `sumPaidRevenueForCalendarMonth`.
- Dashboard activity: `time` is the server's `diffForHumans`, `meta` is a server string; the actor is not a separate field, so the line shows the server's `meta` as sent.

## Needs from another group
- A way to make a stat card a link (a `href` or `onClick` prop on `StatCard`/`AdminStatCard`). Until then the online card uses a stretched button over the card.
- A `CollapsibleCard` `titleCase` option, so More options does not need a `normal-case` span.
- A `Text` `className` escape (not needed, worked around with a plain span).
- No new status needed. Used from the map: published, draft, active, inactive, expiring, expired, overdue, storage_near_limit, pending_activation.

## Skipped
- Blog form items on the recon list but not in the brief (publish button promotion, cover preview size, native file input): not touched.
- Typed confirm for blog post delete: not added; the brief asks for a confirm that names the post, and the impact box does that.
- Reorder on phones: still desktop-only (hidden below lg, as before). Saving an order by arrows on a phone is not part of the brief.
- Blog category activate and deactivate has no confirm: it is reversible and affects only visibility.
- The thumbnail broken-image fallback in the blog list: not in the brief.

## Checks
- `npx tsc --noEmit`: no errors in G4 files. The remaining errors belong to other groups or are known (`physio/exercises.ts` x2, `booking/mobile.test.ts`, `LocationFormModal.tsx`, plus `AiUsage.tsx` and `Billing.tsx`, which other groups were editing at the time).
- `npx oxlint` on `Blog*.tsx` and `Dashboard.tsx`: clean.
- Vitest: BlogPosts, BlogPostForm (18), BlogCategories, BlogCategoryForm, Dashboard: 5 files, 57 tests, all pass.
- `i18n:export` run in the container before the tests.
