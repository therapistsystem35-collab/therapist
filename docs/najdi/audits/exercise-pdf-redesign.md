# Exercise program PDF redesign — Phase 1 recon (read-only)

Date: 2026-10-11 · Branch: exercise-edit-bugs · No app code, config, migration or data was changed. Only this file was written.
Container checks ran inside `myproject-app-1`; DB queries were read-only `SELECT`s against the dev DB (`therapist`).

## TL;DR

- Engine is **DomPDF (barryvdh/laravel-dompdf ^3.1)**. The whole feature is still **untracked** in git (action, view, embedder, QR helper, tests), so nothing here is on `main` yet.
- **Animated media is the hard part.** The container has **no Imagick and no ffmpeg**. GD reads WebP but not animated WebP, and GIF only as a first frame. The real library is **1096 animated WebP files (180×180, 12–54 frames)**, and **every one uses delta frames** (sub-rectangle + alpha blend), so "take frame N" gives a fragment, not a picture. Middle/last frames need real compositing.
- **GIF is not an accepted type anywhere** (upload allows pdf/jpg/jpeg/png/webp only; `IMAGE_EXTENSIONS` has no gif). No GIF exists in data.
- **`chillerlan/php-qrcode` cannot be removed.** It is a transitive requirement of `filament/filament` (via `pragmarx/google2fa-qrcode`, Filament 2FA). Only our helper `ExerciseVideoQr` and its test/CSS are dead after the change.
- **Frequency (per day / per week) and side are not stored anywhere.** "Your dose" can show sets, reps, weight, hold (duration) today; "how often" and "side" need a schema decision.
- The blank space comes from `page-break-inside: avoid` cards that are ~335pt tall, not from the footer. The footer is already `position: fixed` and repeats.

## 1. Engine, chain, trigger

| Piece | Where |
|---|---|
| Engine | DomPDF via `Barryvdh\DomPDF\Facade\Pdf::loadView(...)->setPaper('A4','portrait')` (`composer.json:14`). No WeasyPrint/Snappy/mPDF. |
| Action | `app/Domains/Exercises/Actions/ExportExerciseProgramAction.php` (`execute($therapistUserId, $patientId, $caseId, $sessionId)`) |
| Result DTO | `app/Domains/Exercises/DTO/ExerciseProgramDocument.php` (pdf + file name) |
| View | `resources/views/exports/exercise-program.blade.php` (+ partials `base-styles`, `arabic-text`, `document-header`, `text-lines`) |
| Helpers it news up | `ExerciseImageEmbedder`, `ExerciseVideoQr` (`app/Domains/Exercises/Support/`) |
| Trigger | Livewire `CaseSessionPanel` → trait `ManagesSessionPanelExercises::downloadExerciseProgram()` (line 82) → `ExportResponse::streamPdf`. Button "Download PDF" in `case-session-panel.blade.php`, with a confirm modal when exercises lack a dose. |
| Too large | `ExerciseProgramTooLargeException` above 60 exercises. |
| Audit | `physio.exercise_program_downloaded`. |

Authorization is re-checked in the action (therapist → patient → case → session, 403 otherwise).

DDD fit today: the action does **not** go through a service/repository and `new`s its helpers directly. `ExercisesServiceProvider` (`app/Providers/ExercisesServiceProvider.php`) binds interfaces from `app/Domains/Exercises/Interface/{Services,Repositories}`; nothing for the export is bound. The new frame service needs an interface under `Interface/Services` plus a binding there.

Page numbers: the action calls `$pdf->render()` early, then `drawPageNumbers()` paints "Page X of Y" with `canvas->page_text` (DomPDF resolves CSS `counter(pages)` to 0).

## 2. Data available to the view

Per card the action builds: `number, name, image, imageHeight, dose[], equipment, notes, description, steps[], keepTogether, video`.

| Field | Source column | Stored on | Notes |
|---|---|---|---|
| Name | `exercise.name` | **template** | |
| Description | `exercise.desc` | **template** | printed as paragraph |
| Steps | `exercise.instructions` | **template** | one step per non-empty line; typed "1." / bullets stripped |
| Equipment | `exercise.equipment_needed` | **template** | underscores humanized |
| Video URL | `exercise.video_url` (2048) | **template** | |
| Media | `exercise_documents` (via `Exercise::coverImageDocument`) | **template** | newest image doc only |
| Sets | `session_exercise.sets` | **assignment** | |
| Reps | `session_exercise.reps` | **assignment** | |
| Weight | `session_exercise.weight` (kg, hidden if 0) | **assignment** | |
| Hold / duration | `session_exercise.duration_seconds` | **assignment** | printed as `m:ss`, label "Duration" |
| Therapist note | `session_exercise.notes` | **assignment** | |
| Frequency (per day/week) | **no column** | — | does not exist |
| Side (left/right/both) | **no column** | — | does not exist |
| (unused) | `session_exercise.eequipment` | assignment | legacy, not read by the export |

Not printed on purpose (tests assert it): case title, target muscle, body area, difficulty, session/treatment/progression notes.

Dev DB sample (not production): 19 exercises, 2 with `video_url` (both `youtu.be`), 206 `session_exercise` rows (202 with sets and reps, 0 with weight/duration/notes).

**Decision needed (D1):** where do "how often" and "side" live? Natural home is two nullable columns on `session_exercise` (assignment-level), plus fields in the assign form. That is a migration and UI work beyond the PDF. Alternative: ship the PDF with the four existing dose fields and add the other two later.

## 3. Media storage and formats

- Storage: private Cloudflare R2 bucket `theralink-documents` (`config/filesystems.php`, disk `r2`, `throw => true`), accessed through `PatientDocumentStorage::disk()`. Row = `exercise_documents` (`file_path, file_name, file_type, file_size, file_hash, category, timestamps`). Legacy `exercises_image` was migrated into it.
- Formats allowed: `ExerciseDocumentCategoryResolver::IMAGE_EXTENSIONS = jpg, jpeg, png, webp`; upload validation `mimes:pdf,jpg,jpeg,png,webp` (`Exercises.php:350`, `UploadExerciseDocumentFileAction`). **No gif, no mp4.** `coverImageDocument` filters on those extensions.
- Dev DB `exercise_documents`: only 3 PDF rows; `exercises_image` is empty. **I could not inspect production media.** What I could inspect is the import source: `public/data/exercises/images_animated_webp/` = **1096 `.webp`, all animated, all 180×180, median 12 frames (min 12, max 54), median 47 KB (max 153 KB).** The importer (`AttachImportExerciseImageAction`) uploads those to R2.
- How the view loads images today: **base64 data URI**, never remote URL (DomPDF remote loading is off and the bucket is private). `ExerciseImageEmbedder` reads bytes from R2, re-wraps the **first ANMF frame** of an animated WebP as a still WebP, decodes with GD, resizes to max 600px, emits `data:image/jpeg;base64`. Failures are logged (`Log::warning`) and the card renders without image. Cached per request only (in-memory array).
- Video: `video_url` is only a link today. No thumbnail fetching exists.
- A "hosted animation" link has no target: the bucket is private and the only URL facility is `ExerciseImageStorage::temporaryUrl()` (signed, expiring). A signed URL printed in a PDF will die. **Decision (D2):** for exercises without a `video_url`, either show no button, or add a stable public/authorized route that serves the animation. I recommend no button unless `video_url` exists, until a route is approved.

## 4. Image tooling in the app container (`myproject-app-1`, PHP 8.x, memory_limit 512M)

| Tool | Result |
|---|---|
| Imagick | **not installed** (`extension_loaded('imagick')` = no) |
| GD | installed: WebP **yes**, GIF read yes, JPEG yes, PNG yes |
| ffmpeg / ffprobe / convert / magick / webpmux / dwebp | **none present** |
| Dockerfile | installs `gd` via `docker-php-ext-install`; no imagick, no ffmpeg |

Consequences:
- GD `imagecreatefromstring` on animated WebP fails (the repo's own test asserts this) and on GIF returns frame 1 only.
- Library WebPs are **delta-encoded**: all 1096 files have only sub-rectangle frames (none full-canvas); 10 270 of 13 644 frames use alpha-blend, 3 374 no-blend, dispose is always "none". Frame N must be composited over frames 1..N-1.
- **Decision (D3), extraction approach:**
  - **A. Pure PHP + GD (no image rebuild):** parse RIFF/ANMF chunks (the embedder already does it for frame 1), wrap each ANMF payload as a standalone WebP, decode with GD, `imagecopy` onto a 180×180 canvas honoring x/y offset and blend flag, snapshot at first/middle/last. Works on the current image and in prod without a rebuild. Needs care (ALPH/VP8L/VP8 sub-chunks, alpha blending) and good tests. GIF would need a small LZW-free approach: GD cannot select a GIF frame, so GIF support means writing a GIF block parser as well.
  - **B. Add `imagick` (+ libmagick webp delegate) to the Dockerfile:** `coalesceImages()` makes this ~20 lines and handles GIF too. Needs a rebuild of app/queue/scheduler images and the prod image, and a verified webp delegate. Cleaner and more robust; larger deploy blast radius.
  - My recommendation: **B if you are fine with an image rebuild**, otherwise A for WebP and treat GIF as out of scope (it is not an accepted upload type).

## 5. QR code

- Only user: `app/Domains/Exercises/Support/ExerciseVideoQr.php` (uses `chillerlan\QRCode`, GD PNG output). Called from `ExportExerciseProgramAction` (`new ExerciseVideoQr`, `forUrl()`), rendered in the view (`.ep-qr`, "Scan to watch", host link), and tested in `ExerciseProgramPdfTest` (`describe('ExerciseVideoQr')`, plus QR assertions in the full-row test).
- Nothing else in `app/ config/ resources/ routes/ database/ tests/` references chillerlan/Bacon/QR.
- Package: `chillerlan/php-qrcode` 5.0.5 is **not in composer.json**. It is pulled by `filament/filament` (Filament's 2FA support through `pragmarx/google2fa-qrcode`; `bacon/bacon-qr-code` also present). **Do not `composer remove` it.** Dead-code cleanup = delete `ExerciseVideoQr`, its tests, and the `.ep-qr*` CSS.
- `ExerciseVideoQr::forUrl()` also validates the URL (http/https only, ≤500 chars, host extraction). That validation is worth keeping, moved into the new video-link logic.

## 6. Why cards split and why the layout leaves gaps

I rendered a synthetic 6-exercise program (image + dose + 4 steps + note + equipment + link each; exercise 3 has 12 steps) with DomPDF and recorded text positions per page (script in scratchpad, nothing written to the repo):

- 6 pages for 6 exercises. Page body ends at about y=758pt (A4 842pt, bottom margin 84pt).
- A normal card is **~335pt tall** (Exercise 1: y=235 → 570). Only ~1.5 fit per page. Because short cards carry `page-break-inside: avoid` (`.ep-card--keep`), a card that does not fit jumps to the next page whole. Pages 4–6 end their content at **y≈390**, so ~370pt (about half the page) is empty on each.
- Long cards are exempt from keep-together: `keepTogether` is true only when `estimatedLines() <= 14` (≈50 chars/line guess). Exercise 3 (12 steps) is not kept together, so it **splits across pages 2→3**. This is the split you are seeing.
- Footer: `.ep-footer` is `position: fixed; bottom: -76px` and DomPDF repeats it on every page, so it is already a real repeating footer. It looks like it "lands at the bottom of a mostly blank page" because the last page (and every page after a pushed card) is mostly empty while the footer is pinned to the bottom. "Page X of Y" is painted separately on the canvas.
- Contributing: two-column image-left layout uses absolute positioning plus manual `min-height`, which inflates card height (170–240px image box even for short text). Body font is 10.5pt (`bodyFontSize`), below your 11pt floor; helper text is 7.5–9.5pt.
- Fix direction (Phase 2): make every card avoid-break (with a hard cap so one giant card cannot create an empty page), drop the absolute image column in favor of a full-width stacked media block, and keep the fixed footer.

## 7. Existing Pest tests

`tests/Feature/Domains/Exercises/ExerciseProgramPdfTest.php` (one file, ~900 lines, untracked):

- `ExerciseImageEmbedder` (6): animated-WebP first frame, jpeg data URI, real library image (skips if folder missing), 600px cap, missing file, bucket throws, pdf-only.
- `ArabicTextShaper wrapping` (5).
- **`ExerciseVideoQr` (3): will be deleted** (builds QR URI, rejects non-links, "prints short link when no QR").
- `ExportExerciseProgramAction` (12): full row (**asserts QR, "Scan to watch", `Do these exercises as your therapist showed you.`**), dose only for existing values, empty row, no image box, **two-column layout `margin-left: 186px`** (will change), humanized equipment, multi-page, file name, 60 cap, audit entry, no session notes.
- `authorization` (1), `session panel` (5), `Arabic spike` and `Review samples` (write files into `storage/app/tmp`, which is gitignored; assert only `%PDF`).

Will need rewriting: the QR assertions, the 186px two-column assertions, the intro-sentence assertion, and the embedder tests (new frame service). Existing helpers (`programContext`, `programExercise`, `programAnimatedWebp`) are reusable; `programAnimatedWebp()` builds one full-canvas frame, so I will need a multi-frame delta fixture for the compositor tests.

Pest runs on its own DB via `artisan test` (`PEST_DB_DATABASE`). I did not run the suite in Phase 1.

## 8. Notes and risks for Phase 2

- **Arabic**: names, steps and notes can be Arabic (shaper + RTL handling already in the view). New "How to use this program" text and button labels are English; keep RTL step handling untouched.
- **Cache**: default store is Redis (`CACHE_STORE=redis`). Cached frames keyed by `exercise_documents.id + updated_at` fit there (3 JPEGs of 180×180 ≈ 15–25 KB). Never write back to R2 or modify the original.
- **Strip scale**: source frames are 180×180. A 3-frame strip across a ~480pt card is ~150pt per frame, so 180px is about right at 1×; no upscaling needed.
- **Full-width "button" link**: DomPDF supports a bordered/padded block `<a>`; it needs `display:block` on the anchor or a wrapping table cell. Will verify when building.
- **Existing "Do these exercises..." intro line** gets replaced by the "How to use this program" block.
- The confirm modal text ("Your patient will only see the name and instructions") is tied to dose presence; unaffected unless D1 changes what counts as a dose.

## Decisions I need from you before Phase 2

1. **D1 — frequency and side:** add nullable `frequency` and `side` columns to `session_exercise` (plus form fields), or ship now with sets/reps/weight/hold only?
2. **D2 — "Watch how to do it" without a `video_url`:** no button (recommended), or build a stable hosted-animation route?
3. **D3 — extraction engine:** add Imagick to the Dockerfile (recommended, needs image rebuild) or pure PHP + GD compositor (no rebuild, more code, WebP only)?
4. **D4 — GIF:** GIF is not an accepted upload today. Confirm GIF handling is only needed if you also want to allow GIF uploads (extra work in the resolver, validation and UI); otherwise the "GIF" branch stays untested-only.
5. **D5 — body font:** raising body text to 11pt+ and removing the 7.5–9.5pt helper text will lengthen the document; confirm that is acceptable.
