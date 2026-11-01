# Admin · Blog categories

| | |
|---|---|
| Tracker id | A28 |
| URL | `/admin-dashboard/blog-categories`, `/create`, `/{encrypted}/edit` |
| Page class | `BlogCategoryResource` (list, create, edit) |
| Spec status | ✅ reviewed |
| Inspected on | 2026-11-01, branch `work/from-play` |

Filament list, create, and edit `mount()` redirect to `/next/admin-dashboard/blog-categories`, `/create`, and `/{encrypted}/edit` while `REACT_PREVIEW` is on.

This is a Filament Resource. The table and form below are the generated columns and fields.

## 1. Route and access

- **Guards:** `viewAny` / `view` / `create` / `update` / `delete` on `BlogCategory`. `BlogCategoryPolicy::before()` allows an active admin and denies everyone else. Reorder authorizes `update` on a new `BlogCategory`.
- **Title:** "Blog Categories", "Create category", "Edit category".
- **API:** `GET/POST /api/admin/blog-categories`, `POST /reorder` (registered before `{category}`), `GET/PUT /{category}`, `PATCH /{category}/active`, `DELETE /{category}`.
- **Field names:** `name_en`, `name_ar`, `description_en`, `description_ar`, `is_active`, `sort_order`. Ids are `EncryptedId`.

## 2. Source files

| Kind | File |
|---|---|
| Resource | `BlogCategoryResource.php`, list/create/edit pages |
| Domain | `CreateBlogCategoryAction`, `UpdateBlogCategoryAction`, `DeleteBlogCategoryAction` |
| React | `resources/js/spa/pages/admin/BlogCategories.tsx` |
| API | `AdminBlogCategoryController` |
| CSS | Blog bundle (PCD + form modals + `blog.css`) |

## 3. List columns

| Column | Source |
|---|---|
| Name (English) | `name_en`, searchable |
| Name (Arabic) | `name_ar`, `dir=rtl`, hidden below `md` on Filament |
| Slug | searchable, hidden below `lg` on Filament |
| Posts | `posts_count` |
| Active | checkbox. PATCH `is_active` |
| Order | `sort_order`. Up/Down while the search box is empty |

Search matches `name_en`, `name_ar`, and `slug` (case-insensitive). Order is `sort_order`, then `name_en`. Header action: "Create category". Row: Edit, Delete.

Empty: "No categories yet" / "Categories group your posts on the blog, so readers can find related articles." CTA "Create category". Filtered empty omits the CTA.

Delete confirm: "This cannot be undone." When posts exist, "This category is used by N post(s), so it cannot be deleted."

## 4. Form fields

| Field | Rules |
|---|---|
| Name (English) | required, max 120. Slug is `Str::slug(name_en)` on create and is not changed on update |
| Name (Arabic) | required only when `blog.arabic_enabled`. Otherwise the server copies `name_en` |
| Active | default on. "Inactive categories are hidden from the blog." |
| Description (English / Arabic) | optional, inside More options |
| Order | integer, min 0, inside More options |

A duplicate slug returns 422 `name_en` = "A category with this name already exists."

## 5. Actions

| UI action | Call | Result |
|---|---|---|
| Create | `CreateBlogCategoryAction` | 201 "Category created" |
| Save changes | `UpdateBlogCategoryAction` | "Category saved" |
| Active toggle | `UpdateBlogCategoryAction` with `is_active` | updated row |
| Up / Down | sets `sort_order` to the posted index | "Order saved" |
| Delete | `DeleteBlogCategoryAction` | "Category deleted", or 422 `{ title: "Category not deleted", body }` |

## 6. States

First paint uses a section overlay. Refetch uses a table overlay. Delete confirm closes on success and on the blocked-delete 422, then toasts the title.
