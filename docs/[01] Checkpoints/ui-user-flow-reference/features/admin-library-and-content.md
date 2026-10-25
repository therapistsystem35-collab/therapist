# Admin library and content

Admin Library (Exercises, Library import, Templates) and Content (Blog) groups. Exercise/template/blog IDs are plain integers (blog preview uses uuid). Pattern A for exercise/template/import; Blog remains Filament Resources.

### Feature: Admin exercise library

#### Purpose

Platform exercise library: B1 Alpine filters → JSON API, card grid, create/edit Pattern A.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/admin-dashboard/exercises` |
| Nav | Library · **Exercises** · sort 13 |
| Authz | `viewAny` Exercise on mount |

#### UI structure

Header **Add exercise**; six stats; filters (search, body area, difficulty, status, library type); `wire:ignore` card island; always-mounted create + edit modals.

#### User operations

##### Filter / load more

- Alpine → `admin.api.exercises` → `ListExerciseLibraryAction`. **Load more**, **Clear filters**, **Reset filters**.

##### Create exercise

- **Entry:** **Add exercise** → **Create exercise** / **Creating…**.
- **Validation:** Livewire + `ExerciseFormRules::adminPayloadRules` + creater rules; rate 30/60s. Messages: `Exercise name is required.`, max/invalid muscle/area/difficulty, `Please choose exercise status.`, `Too many exercise create/update requests…`.
- **Fields:** Name*; Description; Instructions; Video URL; Target muscle; Body area (free text); Difficulty; Equipment; Creater **Me** / **Therapist**; Active; Default library auto (me→yes, therapist→no).
- **Processing:** `CreateExerciseAction` → **Exercise created successfully**.

##### Edit exercise

- Card **Edit** → Alpine draft → `submitEditExerciseFromClient` → `UpdateExerciseAction` → **Exercise updated successfully** (**Save changes**).

##### View details

- **View** → `exercise-details?exercise_id=` plain int.

#### States

Active/Inactive, Default/Custom badges. Empty “No exercises yet” vs “No exercises match”.

#### Related features

Exercise details; Library import; physio library; `admin.api.exercises`.

#### Code references

- `app/Filament/Admin/Pages/Exercises.php`
- `HandlesAdminExercisePayload`, `ExerciseFormRules`
- `CreateExerciseAction`, `UpdateExerciseAction`, `ListExerciseLibraryAction`

---

### Feature: Admin exercise details

#### Purpose

Single exercise: edit, delete, attachments (max 5), session-usage table.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/admin-dashboard/exercise-details?exercise_id=` |
| Nav | Hidden |
| Authz | `authorize('view')` after resolve |

#### UI structure

Breadcrumb Exercises → name. Header badges + **Edit** / **Delete**. Sections: Classification, Library status, Description, Instructions, Video, Audit, Attachments, Session usage island.

#### User operations

##### Edit / Delete

- Edit same form as list → `UpdateExerciseAction` → **Exercise updated successfully**.
- Delete confirm **Delete exercise** / **Deleting…** → `DeleteExerciseAction`. Disabled title: `Cannot delete: this exercise is used in one or more workout sessions`. Domain: `This exercise cannot be deleted because it is linked to one or more workout sessions.` Success **Exercise deleted** → redirect list.

##### Attachments

- **Upload attachment** / **Uploading…** — pdf/jpg/jpeg/png/webp max 20480 KB → `UploadExerciseDocumentFileAction` → **Attachment uploaded successfully**.
- Delete: `wire:confirm="Delete this attachment?"` → `DeleteExerciseDocumentFileAction` → **Attachment deleted**.
- Rate: `Too many upload/delete requests…`.

##### Session usage

- Filters + Reset → `admin.api.exercises.session-usage` (≤50/page, cap 5k).

#### States

`can_delete`; upload hidden at 5 docs; empty usage filtered vs true-empty.

#### Related features

Admin exercise library.

#### Code references

- `app/Filament/Admin/Pages/ExerciseDetails.php`
- `DeleteExerciseAction`, document upload/delete Actions

---

### Feature: Exercise library import

#### Purpose

Queue Excel import / range / cover backfill / wipe / delete-by-name with batch progress.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/admin-dashboard/exercise-library-import` |
| Nav | Library · **Library import** · sort 14 |
| Authz | `authorize('create', Exercise::class)` |

#### UI structure

Progress bar (`wire:poll.5s`); **Import actions**; **Delete library** + wipe filters; Pattern A modals.

#### User operations

##### Import / backfill

- **Import all** / Queuing… → `ImportExerciseLibraryAction` (xlsx `public/data/exercises/exercises.xlsx`) → **Exercise library import queued**.
- **Import range** → From/To exercise id* → **Queue import** (Excel `exerciseId`s); invalid → **Invalid import range**.
- **Attach missing images** → `BackfillExerciseLibraryImagesAction` → **Missing cover backfill queued**.

##### Wipe / delete by name

- **Wipe all** / **Wipe matching filters** → confirms → `WipeExercisesAction` → **Exercise wipe queued** (or **Invalid wipe filters**).
- **Delete by name** (search ≥2 chars) → **Delete exercise** → `DeleteExerciseAction` → **Exercise deleted**.

##### Guards

- Ops once/min: **Please wait before starting another library job**. Concurrent: **Library job already running** / `A library import/backfill is already running.`
- Validation: from/to integers min 1, to `gte` from; wipe filters `in:active,inactive`; notify **Please fix the invalid fields**.
- Progress labels: Importing exercise library | Attaching missing covers | Deleting exercises.

#### States

Queue active disables ops; session-linked skipped on wipe/delete picker.

#### Related features

Exercises list; import/wipe/backfill jobs.

#### Code references

- `app/Filament/Admin/Pages/ExerciseLibraryImport.php`
- `ImportExerciseLibraryAction`, `BackfillExerciseLibraryImagesAction`, `WipeExercisesAction`

---

### Feature: Admin templates

#### Purpose

Admin template library: create with optional SurveyJS fields; edit metadata only (no field editor on edit). No delete UI.

#### Access and navigation

| Item | Value |
|---|---|
| Path | `/admin-dashboard/templates` |
| Nav | Library · **Templates** · sort 12 |
| Authz | Admin abort; create/update Template policy |

#### UI structure

**Create template** (SurveyJS **Loading editor…**); card grid (Owner, Type, Applies to, Fields, Default). Pattern A create/edit.

#### User operations

##### Create template

- Owner Me/Therapist; Name*; Desc*; Type System|Custom; Applies Case/Session*; optional designer fields.
- **Processing:** `TemplateService::createAdminTemplate` via `createTemplateFromSurvey` (no Template *Action* classes — as coded).
- **Results:** **Template created**. Busy **Create template** / **Creating…**.
- **Validation:** owner/therapist/name/desc/type customs; **Select at least one template context.**; field normalize **Add at least one field.** if fields sent (empty fields array allowed). Fail **Could not create template**.
- `is_default` forced from owner; status Published on create.

##### Edit template

- **Edit template** → Alpine draft → `submitEditTemplateFromClient` → `updateAdminTemplate` → **Template updated** (**Save changes**). No fields on edit.

#### States

Default badge Yes (platform default) / No (therapist-owned).

#### Related features

Physio templates; patient case assign.

#### Code references

- `app/Filament/Admin/Pages/Templates.php`
- `TemplateService`, `CreateAdminTemplateData`, `UpdateAdminTemplateData`, `SurveyJsTemplateMapper`

---

### Feature: Blog posts

#### Purpose

Filament Resource CRUD for public blog (draft/publish, images, SEO, optional AR). Not Pattern A.

#### Access and navigation

| Item | Value |
|---|---|
| Nav | Content · **Blog Posts** · sort 10 |
| Authz | `BlogPostPolicy::before` → active admin |

#### UI structure

List + filters; Create **Write a post**; Edit **Edit post**. Publish sidebar + main form. Confirm via `wire:confirm` for publish/unpublish/delete.

#### User operations

##### Save draft / Publish / Unpublish / Update / Delete

- **Save draft** → Create/UpdateBlogPostAction → Draft saved / Post updated.
- **Publish** (confirm) → + `PublishBlogPostAction` → **Post published**. Checklist: Title, Body, Category, Cover+alt. Server: `Add a title/body…`, `Choose a category…`, `Add a featured image with alt text…`, slug locked after publish.
- **Unpublish** → `UnpublishBlogPostAction` → **Post returned to draft**.
- **Update** (published) → **Post updated**.
- **Delete this post** → `DeleteBlogPostAction` → **Post deleted**.
- **Import article** → **Fill form** (`BlogArticleImporter`) → **Article added to the form**.
- **+ New category** inline → `CreateBlogCategoryAction` → **Category created**.
- Translation: **Create Arabic/English version** via `?translation_of=`.

List also: **View blog**, View on site, Preview (uuid).

#### States

Empty **No blog posts yet** / **Write your first post**. Status Published/Draft.

#### Related features

Blog categories; public blog.

#### Code references

- `app/Filament/Admin/Resources/BlogPostResource.php` + Pages/Schemas
- Blog post Actions Create/Update/Publish/Unpublish/Delete

---

### Feature: Blog categories

#### Purpose

Categories for public blog grouping/filtering. Filament Resource (not Pattern A).

#### Access and navigation

| Item | Value |
|---|---|
| Nav | Content · **Blog Categories** · sort 11 |

#### UI structure

Table: Name EN/AR, Slug, Posts count, Active, Order (reorderable). Header **Create category**.

#### User operations

##### Create / Edit / Delete

- Form: Name EN* (auto slug); Name AR required if `blog.arabic_enabled` else falls back to EN; Active; descriptions; Order.
- Delete confirm **Permanently delete category?**; blocked if used by posts: `This category is used by %d %s and cannot be deleted…`.
- Actions: `CreateBlogCategoryAction`, `UpdateBlogCategoryAction`, `DeleteBlogCategoryAction` → **Category deleted** / **Category not deleted**.

#### States

Empty **No categories yet** / **Create category**.

#### Related features

Blog posts.

#### Code references

- `app/Filament/Admin/Resources/BlogCategoryResource.php`
- Category Create/Update/Delete Actions
