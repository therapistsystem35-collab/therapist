# Task 24 Recon — Alpine `x-html` & Unescaped Rendering

**Scope:** Every `x-html` directive and equivalent unescaped rendering patterns (`{!! !!}`, `innerHTML`, Htmlable `getHtml()`). Trace whether user-supplied or clinical text reaches these paths.  
**Date:** 2026-07-14  
**Mode:** Read-only recon (facts only, no fix recommendations).

---

## Summary

| Item | Finding |
|---|---|
| **`x-html` occurrences** | **0** — no matches anywhere in the repo (Blade, Livewire, JS, `public/`, `resources/`, `app/`) |
| **Application `{!! !!}`** | **5 lines / 3 files** — all developer- or framework-controlled |
| **Htmlable `getHtml()` via `{{ }}`** | **6 lines / 2 files** — Filament theme/font/asset tags |
| **App-owned `innerHTML =`** | **1** — `edit-template.js:196`, with manual `escapeHtml()` on all dynamic values |
| **Vendor `innerHTML =`** | **11 files** (~23 assignment sites in minified Filament/ApexCharts/Curator bundles) |
| **HTMLPurifier / Purifier in app** | **Not used** — no `composer.json` dependency; no app sanitization pipeline for HTML output |
| **Clinical columns → unescaped paths** | **None** — all traced clinical free-text uses `{{ }}` or Alpine `x-text` |
| **Prior recon alignment** | Matches `docs/[05] Najdi/audits/security-recon-report.md` (lines 427–429) on `{!! !!}` count |

### Risk category totals

| Classification | Count |
|---|---|
| **Safe** | **12** (5 `{!! !!}` + 6 Htmlable `getHtml()` + 1 `escape: false` body merge) |
| **Needs sanitization confirmation** | **1** (`edit-template.js` `innerHTML` — manual `escapeHtml()`, no HTMLPurifier) |
| **Actual risk** | **0** |
| **`x-html`** | **0** |

---

## 1. Search methodology

Searched the full project tree for:

- `x-html`, `xHtml`, `v-html`, `wire:html`, `@html`, `x-bind:innerHTML`, `:innerHTML`
- Blade `{!! !!}` (all `*.blade.php`, `*.php`)
- `innerHTML =`, `insertAdjacentHTML`, `outerHTML =`, `document.write`
- `HtmlString`, `->html()`, `getHtml()`, `implements Htmlable`
- `Purifier`, `HTMLPurifier`, `strip_tags`, `Str::markdown`
- Cross-reference columns: `reffered_by`, `medicationm_name`, `eequipment`, `target_munscle`, `difficulety_klevel`, `diagnose`, `family_tel`, `alchohol_use`, session/assessment/medical notes

---

## 2. `x-html` occurrences

**Result: zero.**

No `x-html` directive exists in Blade views, Livewire/Volt components, Filament pages, `resources/js/`, or `public/js/` (including Filament bundles). Alpine in this project uses `x-text`, `x-show`, `x-bind:class`, etc., but never `x-html`.

---

## 3. Blade `{!! !!}` unescaped output

| # | File | Line | Bound expression | Data source | Sanitization on this path | Classification |
|---|---|---|---|---|---|---|
| 1 | `resources/views/vendor/filament-panels/components/layout/base.blade.php` | 75 | `filament()->getFontFamily()` | Filament panel config (developer-controlled font name string) | None; static config value in CSS custom property | **Safe** |
| 2 | `resources/views/vendor/filament-panels/components/layout/base.blade.php` | 76 | `filament()->getMonoFontFamily()` | Filament panel config | None | **Safe** |
| 3 | `resources/views/vendor/filament-panels/components/layout/base.blade.php` | 77 | `filament()->getSerifFontFamily()` | Filament panel config | None | **Safe** |
| 4 | `resources/views/filament/admin/pages/plan-details.blade.php` | 114 | `json_encode($subscriptionsById, JSON_HEX_TAG \| JSON_HEX_APOS \| JSON_HEX_AMP \| JSON_HEX_QUOT \| …)` | Built in same file (lines 96–110) from `Subscription` model: therapist name/email, plan name, prices, dates, **`notes`** (`subscriptions.notes`, admin-entered free text) | `json_encode` with `JSON_HEX_*` flags escapes `<>&"'` for JS literal context; consumed client-side via Alpine **`x-text`** (not `x-html`/`innerHTML`) in `view-subscription-modal.blade.php:44` | **Safe** |
| 5 | `resources/views/livewire/settings/two-factor.blade.php` | 328 | `$qrCodeSvg` | Livewire property set at line 72: `$user->twoFactorQrCodeSvg()` (Laravel Fortify / Google2FA server-generated SVG from TOTP secret + user email) | Algorithmic server output; not free-text user input | **Safe** |

**`$qrCodeSvg` data flow:**

```72:72:resources/views/livewire/settings/two-factor.blade.php
            $this->qrCodeSvg = $user?->twoFactorQrCodeSvg();
```

---

## 4. Equivalent patterns — Htmlable `getHtml()` (unescaped via `{{ }}`)

Laravel renders `Htmlable` objects without `e()` even inside `{{ }}`.

| # | File | Line | Expression | Data source | Sanitization | Classification |
|---|---|---|---|---|---|---|
| 6 | `resources/views/vendor/filament-panels/components/layout/base.blade.php` | 68 | `filament()->getTheme()->getHtml()` | Filament theme CSS (`<style>` block) | Framework-generated | **Safe** |
| 7 | `resources/views/vendor/filament-panels/components/layout/base.blade.php` | 69 | `filament()->getFontHtml()` | Filament font `<link>` tags | Framework-generated | **Safe** |
| 8 | `resources/views/vendor/filament-panels/components/layout/base.blade.php` | 70 | `filament()->getMonoFontHtml()` | Filament mono font links | Framework-generated | **Safe** |
| 9 | `resources/views/vendor/filament-panels/components/layout/base.blade.php` | 71 | `filament()->getSerifFontHtml()` | Filament serif font links | Framework-generated | **Safe** |
| 10 | `resources/views/vendor/filament/assets.blade.php` | 9 | `$asset->getHtml()` | Filament registered JS/CSS asset tags | Framework-generated | **Safe** |

---

## 5. Equivalent patterns — `escape: false` attribute merge

| # | File | Line | Expression | Data source | Sanitization | Classification |
|---|---|---|---|---|---|---|
| 11 | `resources/views/vendor/filament-panels/components/layout/base.blade.php` | 127–128 | `$attributes->merge($livewire?->getExtraBodyAttributes() ?? [], escape: false)` | Filament Livewire page extra body attributes | No app overrides of `getExtraBodyAttributes()` found; default Filament page attrs only | **Safe** |

---

## 6. `innerHTML =` assignments

### 6.1 Application-owned JavaScript

| # | File | Line | Expression / pattern | Data source | Sanitization on this path | Classification |
|---|---|---|---|---|---|---|
| 12 | `public/js/filament/filament/edit-template.js` | 196 | `questionsList.innerHTML = questions.map(…).join('')` | In-browser template editor state: `question.title`, `question.options[]` (physio-authored template field labels/options, not patient clinical data) | Local `escapeHtml()` (lines 121–127) applied to `question.title`, each `option`, and type labels before string concatenation; no HTMLPurifier/strip_tags | **Needs sanitization confirmation** (manual entity escape only; sufficient for text-node context but not a formal sanitizer) |

`escapeHtml` implementation:

```121:127:public/js/filament/filament/edit-template.js
        function escapeHtml(value) {
            return String(value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }
```

### 6.2 Vendor / bundled JavaScript (not app-authored)

| File | `innerHTML =` count | Role | User/clinical data on path? | Classification |
|---|---|---|---|---|
| `public/js/filament/forms/components/rich-editor.js` | 6 | Filament TipTap rich editor (not used in app `Filament` form schemas — no `RichEditor` in `app/Filament/`) | N/A for current app surfaces | **Safe** (vendor; unused for clinical display) |
| `public/js/app/components/apexcharts.js` | 5 | ApexCharts chart rendering | Chart labels from app use Chart.js on analysis page, not Apex with user HTML | **Safe** (vendor) |
| `public/js/filament/forms/components/markdown-editor.js` | 3 | EasyMDE / CodeMirror | Editor chrome only | **Safe** (vendor) |
| `public/js/filament/forms/components/file-upload.js` | 3 | FilePond upload UI | File metadata display in upload widget | **Safe** (vendor) |
| `public/js/filament/tables/components/columns/select.js` | 1 | Filament table select column | Selected option labels (escaped by Filament) | **Safe** (vendor) |
| `public/js/filament/support/support.js` | 1 | Tippy.js tooltip DOM | Tooltip content from Filament internals | **Safe** (vendor) |
| `public/js/filament/forms/components/select.js` | 1 | Filament form select | Option labels | **Safe** (vendor) |
| `public/js/filament/forms/components/color-picker.js` | 1 | Color picker UI | None | **Safe** (vendor) |
| `public/js/filament/forms/components/slider.js` | 1 | Slider UI | None | **Safe** (vendor) |
| `public/js/awcodes/curator/components/curation.js` | 1 | Curator media curation | Media library metadata | **Safe** (vendor) |

**App-owned JS outside vendor bundles:** `resources/js/filament/appointments-calendar.js` — FullCalendar import only; **no `innerHTML`**.

---

## 7. Related patterns checked (not unescaped HTML output)

| Pattern | Finding |
|---|---|
| Alpine `x-text` with clinical/user data | Used extensively (e.g. `row.notes`, `validityNoteText`, `ex.desc`); Alpine `x-text` sets `textContent` (auto-escaped) |
| Blade `{{ }}` with clinical fields | All clinical free-text in patient views uses `{{ }}` (HTML-entity escaped) |
| `@js()` in Blade | JSON-encodes for JS literals; used for Alpine state — not HTML injection vector when consumed via `x-text` |
| `data-plan-row="{{ e(json_encode(...)) }}"` | `subscription-plans.blade.php:269` — `e()` + JSON hex flags; attribute-safe |
| `new HtmlString` / `HtmlString::` in `app/` | **0** occurrences |
| Filament `RichEditor` in app forms | **0** — rich-editor bundle present but not wired to clinical forms |
| `Summarizer` (Filament CVE-2026-33080 vector) | **0** usages in app |
| Email Blade templates with `{!! !!}` | No `resources/views/mail/` directory |

---

## 8. Clinical / user free-text cross-reference

Checked whether named columns or similar free-text ever reach `x-html`, `{!! !!}`, or app `innerHTML`:

| Field / content type | Example render path | Unescaped? | Reaches audit patterns? |
|---|---|---|---|
| `patients.reffered_by` | `profile.blade.php:768` `{{ $patient->reffered_by }}` | No | **No** |
| `patients.family_tel` | `profile.blade.php:498` `{{ $patient->family_tel }}` | No | **No** |
| `patients.diagnosis`, `clinical_note`, `pmh`, `note` | `profile.blade.php:781–1100` `{{ … }}` with `white-space:pre-wrap` | No | **No** |
| `medication_history.medicationm_name` | `profile.blade.php:1012` `{{ $medication->medicationm_name }}` | No | **No** |
| `injuries.diagnose`, `injuries.notes` | `cases/detail.blade.php:175,180` `{{ $case->diagnose }}`, `{{ $case->notes }}` | No | **No** |
| `workout_sessions.notes` | `sessions/detail.blade.php:168` `{{ $session->notes }}`; `cases/detail.blade.php:319` `Str::limit` | No | **No** |
| `session_exercise.notes`, `eequipment` | Session detail / exercise modals — `{{ }}` or `wire:model` inputs | No | **No** |
| `exercise.target_munscle`, `difficulety_klevel`, `desc` | `exercises.blade.php` Alpine `x-text="exercise.*"` / `x-text="ex.desc"` | No (`x-text`) | **No** |
| `medical_history.notes` | `medical-history.blade.php:101` `{{ $this->formatNotesPreview($record->notes) }}` | No | **No** |
| `form_answers.value` | `view-entry-modal.blade.php:32` `{{ $answer->value }}` | No | **No** |
| `add_validity_days.notes` | `ValidityDayRowFormatter.php:33` → `@js($row['notes_full'])` → `x-text="validityNoteText"` | No (`x-text`) | **No** |
| `subscriptions.notes` | `plan-details.blade.php:109` → `json_encode` → `x-text` in view modal | No (`x-text`) | **No** |
| `medical_history.alchohol_use` | **Dropped** (`2026_06_02_000003`); no render path | — | **No** |

**Assessment form answers, injury notes, session notes, medical history text:** all rendered via escaped Blade `{{ }}` or Alpine `x-text`. None flow into `x-html`, `{!! !!}`, or app `innerHTML`.

---

## 9. Sanitization infrastructure (context)

| Mechanism | Present in app? | Used on unescaped paths? |
|---|---|---|
| `HTMLPurifier` / `ezyang/htmlpurifier` | Transitive in `composer.lock` only; **not** in app code | No |
| `strip_tags` | `base.blade.php:30–31` on page title/brand for `<title>` truncation only | No (not on `{!! !!}` paths) |
| Markdown pipeline | Not found | No |
| Manual `escapeHtml()` in JS | `edit-template.js` only | Yes — on sole app `innerHTML` path |

---

## 10. Files referenced

| File | Relevance |
|---|---|
| `resources/views/vendor/filament-panels/components/layout/base.blade.php` | `{!! !!}` fonts; Htmlable theme/font HTML; `escape: false` body merge |
| `resources/views/filament/admin/pages/plan-details.blade.php` | `{!! json_encode !!}` subscription payload |
| `resources/views/livewire/settings/two-factor.blade.php` | `{!! $qrCodeSvg !!}` |
| `resources/views/vendor/filament/assets.blade.php` | `$asset->getHtml()` |
| `public/js/filament/filament/edit-template.js` | Sole app `innerHTML` |
| `resources/views/filament/physio/livewire/subscription-history-table.blade.php` | Validity notes via `@js` + `x-text` |
| `app/Domains/Subscriptions/Support/ValidityDayRowFormatter.php` | `notes_full` source |
| `resources/views/filament/physio/partials/assessments/view-entry-modal.blade.php` | Form answer display |
| `resources/views/filament/physio/patients/profile.blade.php` | Clinical column rendering |
| `docs/[05] Najdi/audits/security-recon-report.md` | Prior XSS/`{!! !!}` finding (lines 427–429) |

---

*End of Task 24 recon. No fix recommendations — facts only.*
