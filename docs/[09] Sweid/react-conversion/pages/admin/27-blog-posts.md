# Admin · Blog posts

| | |
|---|---|
| Tracker id | A27 |
| URL | `/admin-dashboard/blog-posts`, `/create`, `/{encrypted}/edit` |
| Page class | `BlogPostResource` (list, create, edit) |
| Spec status | ✅ reviewed |
| Inspected on | 2026-11-01, branch `work/from-play` |

Filament list, create, and edit `mount()` redirect to `/next/admin-dashboard/blog-posts`, `/create`, and `/{encrypted}/edit` while `REACT_PREVIEW` is on. Create keeps `?translation_of=` as the encrypted source id.

This is a Filament Resource. The list and form below are the generated columns and fields, copied into React. The body control is a textarea with class `blog-body-editor`. Filament's Markdown editor is not in the SPA yet.

## 1. Route and access

- **Guards:** `viewAny` / `view` / `create` / `update` / `delete` on `BlogPost`. `BlogPostPolicy::before()` allows an active admin and denies everyone else.
- **Title:** "Blog Posts", "Write a post", "Edit post".
- **API:** `GET/POST /api/admin/blog-posts`, `POST /api/admin/blog-posts/import`, `GET /api/admin/blog-posts/{post}`, `POST` (and `PUT`) `/{post}`, `POST /{post}/unpublish`, `DELETE /{post}`.
- **422 keys** stay on `data.*`, matching Filament form state. Record ids are `EncryptedId`.

## 2. Source files

| Kind | File |
|---|---|
| Resource | `BlogPostResource.php`, `BlogPostForm.php`, list/create/edit pages |
| Domain | `CreateBlogPostAction`, `UpdateBlogPostAction`, `PublishBlogPostAction`, `UnpublishBlogPostAction`, `DeleteBlogPostAction`, `BlogPostDefaults`, `BlogPostImageSyncService`, `BlogArticleImporter`, `BlogPublishChecklist` |
| React | `BlogPosts.tsx`, `BlogPostForm.tsx` |
| API | `AdminBlogPostController` |
| CSS | `blog.css` via the Blog bundle (PCD + form modals + blog) |

## 3. List columns, filters, actions

| Column | Source |
|---|---|
| Image | featured image card URL, 85×48 |
| Title | title plus uppercase locale badge |
| Category | `category.name_en`, or "Uncategorized". Hidden below `md` on Filament |
| Status | Published / Draft |
| Published | `M j, Y` in `Asia/Beirut`, or "—". Hidden below `lg` on Filament |
| Updated | relative time, exact `M j, Y H:i` on the tooltip |

Search is the title. Filters: status (draft/published), language (only when `blog.arabic_enabled`), category (active categories). Sort is `updated_at` desc. Page size is 10.

Header: "View blog" (`blog.index`, locale `en`, new tab) and "Write a post". Row: Edit, "View on site" (published only, `blog.show`), Preview (`blog.preview.open` by uuid).

Empty: "No blog posts yet" / "Posts appear on the public blog at /en/blog once they are published." CTA "Write your first post". Filtered empty omits the CTA.

## 4. Form fields

Publish card (`.blog-form` grid, publish column first): status, reading time (`max(1, ceil(words/200))`), first published, content updated, checklist, Save draft / Publish or Update / Unpublish, View on site, Preview.

Main column:

| Field | Rules |
|---|---|
| Title | required, max 255 |
| Cover image | JPEG/PNG/WebP, 8 MB. Alt max 125. Remove clears `featured_existing` |
| Body | required Markdown textarea |
| Category | active category chips. "+ New category" links to the category create page |
| Slug | optional, max 200, `alpha_dash`. Locked after `published_at` is set |
| Language | `en` / `ar`, only when Arabic is enabled |
| Excerpt, Quick answer | optional |
| FAQ | question max 255, answer required when a row exists |
| Inline images | uuid, file, alt max 125. Copy Markdown uses `media_template` |
| Meta title | max 60. Meta description max 320. Hide from search engines sets `noindex,follow` |
| Medical reviewer, credentials | max 255 |
| Delete this post | edit only |

Checklist keys: title, body, category, featured_image ("Cover image with alt text").

## 5. Actions

| UI action | Call | Result |
|---|---|---|
| Save draft / Update | `CreateBlogPostAction` or `UpdateBlogPostAction`, then `BlogPostImageSyncService::sync` | "Draft saved" or "Post updated" |
| Publish | same, then `PublishBlogPostAction` inside one transaction | "Post published". Missing cover is 422 `data.featured_image` |
| Unpublish | `UnpublishBlogPostAction` | "Post returned to draft" |
| Delete | `DeleteBlogPostAction` | "Post deleted" |
| Import article | `BlogArticleImporter` | "Article added to the form". Bad markdown is 422 `markdown`. Images are not imported |

Create navigates to the edit URL. Service validation keys are prefixed with `data.`. Edit publish is one transaction, so a failed publish rolls back the save.

## 6. States

First paint uses a section overlay. List refetch uses a table overlay. Confirm dialogs cover publish, unpublish, and delete. Import is a form modal and does not save.
