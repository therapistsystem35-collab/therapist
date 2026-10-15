# Exercise program PDF, round 3: Phase 1 audit

Date: 2026-10-11. Read only. Nothing in the DB, Redis or R2 was changed. Commands ran in `myproject-app-1`.

## 0. Environment facts that change the plan

- **Branch.** No local `exercise-edit-bugs`. `origin/exercise-edit-bugs` is 2 commits ahead and 17 behind `main`. Its two commits (`acff997f`, `1eb086b0`) have the same subjects as `main`'s `d7a94f3b` and `92ef1d8f`, so `main` already holds that work. This audit was written on `main`. **Decision needed:** where should Phase 2 be built? For example, a fresh `exercise-edit-bugs` cut from `main`, or a reset of the remote branch.
- **P-0015 and "3/4 Sit-Up" are not in any local database.** The dev DB `therapist` has 19 exercises, only P-0001 and P-0002, and 3 exercise documents (all PDFs). The real record is in production, which this container cannot query.
- **R2 is shared.** The container's `r2` disk points at bucket `theralink-documents`. That bucket holds the production library media (`exercises/library/{id}/{uuid}.webp`, 1,095 objects) that the dev DB does not reference. Every R2 call in this audit was a list or get.

## 1. Missing image for "3/4 Sit-Up" (P-0015)

### a. Log warning
`storage/logs/laravel.log` has no `local` or `production` entry for this export. Every `Exercise program PDF: picture left out.` line comes from the `testing` env (test fakes throwing `RuntimeException`). The export ran in production, so the warning is in the production log. Given the root cause below, it should read:

```
Exercise program PDF: picture left out. {"exercise_id":<prod id>,"reason":"League\\Flysystem\\UnableToReadFile"}
```

That line is inferred, not observed. Please grep production logs to confirm it.

### b. Imagick in the container
| Check | Result |
|---|---|
| `extension_loaded('imagick')` | `true` (imagick 3.8.1) |
| `Imagick::queryFormats('WEBP')` | `['WEBP']` |
| `Imagick::queryFormats('GIF')` | `['GIF']` |
| ImageMagick | 6.9.11-60 Q16; policy allows read/write for `{GIF,JPEG,PNG,WEBP}`, memory 256 MiB |

### c. Extractor run on the exercise's media
The library source is `public/data/exercises/images_animated_webp/0001.webp`. The importer maps `exerciseId 1` to `3/4 sit-up`, the first row of `exercises.xlsx`. The file is 47,260 bytes (46.2 KB, matching the reported 46 KB).

- `Imagick::readImageBlob`: animated WEBP, **12 frames**, 180x180 canvas, 10 cs delay.
- `ImagickExerciseFrameExtractor::extract()`: **3 JPEGs** (4,091 / 4,086 / 4,212 bytes). The extractor works on these bytes.

### d. `coverImageDocument()`
I could not inspect the real row (production only). From the code:
- The library importer calls `UploadExerciseDocumentFileAction::executeForLibraryImport`, which stores `file_type = extension` (`webp`) and `category = 'image'` (`ExerciseDocumentCategoryResolver::resolve('image/webp','webp')`). Path: `exercises/library/{exerciseId}/{uuid}.webp`.
- `coverImageDocument()` picks the max `id` with `LOWER(file_type) IN (jpg,jpeg,png,webp)`. `isImage()` returns true for `category=image`.
- So a `webp` row is selected as expected. The UI shows the attachment (46 KB), which implies the row exists with `file_size = 47260`.

### e. Redis
Local Redis (db 0 to 2) has no `*exercise-program-frames*` keys. Production Redis is not reachable from here. **The code never caches a failure:** `frameUris()` only calls `Cache::put` after a non-empty extraction. A stale null entry therefore cannot cause this, and no cache key needs clearing.

### f. Root cause: the R2 object for 3/4 Sit-Up is missing
I listed all 1,095 objects under `exercises/library/` and matched each ETag (MD5) against the MD5 of the 1,096 local library webps:

- 1,095 of 1,096 local files match an R2 object exactly. No R2 object is unmatched.
- **The only file with no R2 object is `0001.webp`, which is 3/4 sit-up.** No object of 47,260 bytes exists anywhere under the prefix.

So the `exercise_documents` row exists, but the file it points to is gone. `ExerciseProgramRepository::documentBytes()` then calls `disk()->get()`, and with `'throw' => true` that throws `League\Flysystem\UnableToReadFile` (reproduced with a missing key). `ExerciseProgramMediaService::resolve()` catches it, logs "picture left out" and renders the card with no media. The PDF code did what it was written to do. The data is broken.

How the object disappeared cannot be proven from here; it needs production `audit_logs` / `system_errors` for that path. What I checked:
- Upload path: unlikely. `DocumentFileUploader` runs persist, file-usage and audit inside one `DB::transaction`. `DocumentUploadPipeline` deletes the new object only when that fails, and the row rolls back with it. A row without its object would need an outer transaction that later committed, which I found no sign of.
- Delete path: `R2ObjectCleanupService::deleteIfUnreferenced` refuses to delete a path any row still references. The cleanup service dates from `5cb71c695`; anything that deleted this key before then, or a manual or bucket-level delete, would leave exactly this state.
- Dev and prod share this bucket. A dev or test run that once wrote and then cleaned up `exercises/library/1/...` could have removed the prod object. This is worth ruling out with R2 bucket audit or event logs.

**What "fix the root cause" can mean in Phase 2, for you to choose:**
- **Data repair (recommended), production only:** re-upload `0001.webp` to the exact `file_path` on the existing row. This is a new write to a missing key; no existing object changes. Your rule says "never write to R2", so this needs your explicit go-ahead, or you run it yourself. I can write a small, idempotent artisan command that only writes if the key is absent and the bytes MD5 matches the local source.
- **Code hardening, safe in any case:**
  - Log the real reason (`UnableToReadFile`) plus `document_id` and path in the warning, so this shows in one grep next time.
  - Optionally add a read-only `exercises:verify-library-media` check that lists rows whose object is missing.
- Requested test: "an exercise with one webp attachment produces an embedded strip". This passes on today's code when the file exists, so it guards the happy path. I'll pair it with a test for "missing object leads to card without media plus a warning naming the reason".

## 2. Play page groundwork

**Public routes** (`routes/web.php`, no `routes/physio.php` changes needed):
- Pattern for token routes: `Route::middleware('web')->group(...)`, `->where('token', '[A-Za-z0-9]+')`, named routes (e.g. `activate.show`).
- Controllers live in `app/Http/Controllers/PublicSite/*` (Home, Contact, WaitingList). The exercise JSON controllers are in `app/Http/Controllers/Exercises/`. Plan: `app/Http/Controllers/PublicSite/ExerciseShareController.php` with `show`, `media` and `download`, thin and calling domain Actions.
- Public views are `resources/views/public/*.blade.php` (self-contained pages with partials; the logo is used in about/home/policies). There is no shared public layout file. The new page will follow `public/about.blade.php`.
- Global web middleware adds CSP with a nonce (`AssignCspNonce`, `ApplyContentSecurityPolicy`). The play page needs no inline JS; images from the same origin are allowed.
- `PreventSensitiveResponseCaching` sets `X-Robots-Tag: noindex, nofollow` only for auth paths. Plan: set it in the controller (or add `e/*` to a noindex list) and use `<meta name="robots" content="noindex, nofollow">` as in `resources/views/auth/*.blade.php`. Give media responses `Cache-Control: private, max-age=...`.

**Rate limiting:**
- Simple form: `->middleware('throttle:60,1')` (used by the Whish callbacks and the exercise JSON APIs). This keys by IP for guests.
- Named limiters live in their domain provider (`PublicIntakeServiceProvider`: `contact`, `waiting-list`, IP hashed with sha256). Plan: a named `exercise-share` limiter in `ExercisesServiceProvider`, `Limit::perMinute(60)->by('exercise-share:'.hash('sha256', ip))`, applied to all three `/e/{token}` routes.

**Streaming R2 through a controller:**
- Disk: `PatientDocumentStorage::disk()` (`r2`, private, `throw => true`). `readStream($path)` is already used in `GenerateTherapistExportAction`.
- Plan for `/media`: `response()->stream(fn () => fpassthru($stream), 200, [Content-Type, Content-Length, Content-Disposition: inline, X-Robots-Tag, Cache-Control])`. No signed or public URL is ever produced. Bytes are read through the existing `IExerciseProgramRepository`; I will add `documentStream()` beside `documentBytes()`.
- Plan for `/download`: GIF built once with Imagick from the R2 bytes and cached on the **local** disk at `exercise-share-gifs/{document_id}-{updated_at_ts}.gif`. Every later request serves that file. The R2 original is only read.

**Revoke on removal:** `SessionExerciseRepository::remove()` hard-deletes the row (`SessionExercise` has no `SoftDeletes`), so a removed exercise's token disappears with the row and its URL 404s. I will still null `share_token` before the delete, as asked, so revocation is explicit and survives if soft deletes are added later.

**Token creation point:** `ExportExerciseProgramAction::execute()` (called from `ManagesSessionPanelExercises::downloadExerciseProgram`). Tokens are made there with `bin2hex(random_bytes(32))` (64 hex chars) for rows that have `share_token IS NULL`. The update is guarded with `whereNull('share_token')`, so two concurrent exports cannot overwrite each other.

**Current PDF template (`resources/views/exports/exercise-program.blade.php`):**
- There is no "View in TheraLink" button, so nothing to remove.
- There is no "Also works" line in the template or presenters, so nothing to remove. The test will assert it stays absent.
- The video button label is currently "Watch how to do it". The brief says "Keep Watch video". **Decision needed:** relabel it to "Watch video", or keep the current text?

## 3. Animated webp to animated GIF

Source: library `0001.webp` (3/4 sit-up), the repo copy. Every other library file is MD5-identical to its R2 object (0001 itself has no R2 copy, see 1f). The source MD5 was unchanged after conversion.

| | Source webp | GIF |
|---|---|---|
| Bytes | 47,260 | 98,565 |
| Frames | 12 | **12** |
| Delay | 10 cs | 10 cs |
| Loop | infinite | `iterations=0` (infinite) |
| Time | | ~0.9 s |

Saved: `storage/app/tmp/3-4-sit-up-sample.gif` (gitignored by `storage/app/.gitignore`).

Recipe that works: `coalesceImages()`, set each frame to `DISPOSE_NONE`, `setImageIterations(0)`, `deconstructImages()`, `getImagesBlob()`.

My first attempt used `DISPOSE_BACKGROUND`. On a white page it looked fine, but over a colored background everything outside each frame's changed rectangle was transparent. With `DISPOSE_NONE`, all 12 frames are full-canvas and opaque. Part 2 will use this recipe, and the test will check the frame count and that a coalesced middle frame has no transparent pixels.

Note: the source animation crossfades between poses (ghosted figure in middle frames). This is in the source art, not a conversion artifact.

## Decisions needed before Phase 2

1. Branch to build on (see section 0).
2. Root-cause fix: approve a production-only, write-if-absent re-upload of `0001.webp` to the existing row's key (or run it yourself), plus the code hardening listed in 1f.
3. Video button label: "Watch video" or keep "Watch how to do it".
