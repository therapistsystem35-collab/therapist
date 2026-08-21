# Session Select Render Bug — Phase 1 Recon

**Date:** 2026-08-21  
**Scope:** Physio Case Detail session carousel → nested `CaseSessionPanel`  
**Status:** Phase 1 complete — no application code changed. Awaiting approval before Phase 2.

---

## Symptom (confirmed mechanism)

Clicking a session card (e.g. `#6 / Aug 03, 2026`) on `/physio-dashboard/patients/case`:

1. Full Case Detail Livewire remorph (flash).
2. Session Info panel does not stay rendered.
3. Visible text `< wire:id="…">` appears where session details should be.

That leaked string is **not** a broken Blade opening tag in the Session Info `<section>`. It is Livewire’s **nested-child skip-render stub** built with an **empty tag name**.

---

## 1. Sessions strip — click path

| Layer | Location | Behavior |
|-------|----------|----------|
| Strip | `resources/views/filament/physio/patients/cases/detail.blade.php:828-853` | Each card is a `<button>` with `wire:click="selectSession({{ (int) $session->id }})"` |
| Page action | `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:238-269` | Ownership check, cache insert, sets `$selectedSessionId`, may set `$sessionPanelLoading` |
| Embed | same Blade `:866-887` | `@foreach ($cachedSessionIds as $cachedSessionId)` mounts one nested `<livewire:app.filament.physio.patients.livewire.case-session-panel>` per cached id, `:key="'session-'.$cachedSessionId"` |
| Child | `app/Filament/Physio/Patients/Livewire/CaseSessionPanel.php` | Nested Livewire component; view `filament.physio.patients.livewire.case-session-panel` |
| Follow-up | `CaseSessionPanel.php:187` → `PatientCaseDetail.php:303-314` | `mount()` dispatches `session-panel-mounted`; parent clears the spinner and prefetches neighbors |

There is no Alpine click handler on the cards. Selection is a parent-page Livewire method. Because `selectSession` lives on `PatientCaseDetail`, the **entire Case Detail page** re-renders on every card click (Notes / Discharge / Pain Map included). That is the flash. It is not Filament `->spa()` / `wire:navigate`.

Empty state: `$selectedSessionId` starts `null`. The Session Info child is **not** on the page until the first successful `selectSession()` pushes an id into `$cachedSessionIds`. Condition is correct; the panel is meant to appear after the click.

---

## 2. Session Info child — root element and inclusion

**View:** `resources/views/filament/physio/patients/livewire/case-session-panel.blade.php`  
**Inclusion:** `<livewire:app.filament.physio.patients.livewire.case-session-panel … />` (not `@livewire()`, not Volt). Registered in `AppServiceProvider.php:279-282`.

The intended Livewire root is a single well-formed tag:

```162:190:resources/views/filament/physio/patients/livewire/case-session-panel.blade.php
<div class="pcd-session-panel"
     x-data="window.physioCaseSessionPanelPage ? physioCaseSessionPanelPage() : {
         ...
     }"
     ...>
```

Session Info (date, duration, pain, progression, therapist, notes, Add Payment / Edit / Delete) lives **inside** that div (`:238+`). The opening `<div>` itself is valid.

**The view does not start with that div.** Lines 1–160 run first:

- `:1` `@include('_responsive-utils')` — `@push('styles')` only, no HTML.
- `:14` `@include('fill-template-modal-store')` — `@script` captured via `ob_start()`, no HTML.
- `:20-160` `@if ($session !== null)` wrapping `@script` / `@endscript`.

Livewire’s morph-aware Blade compiler emits this **before** the root div (compiled view `storage/framework/views/ff7340b1b59cf9847fe2a8e38601932a.php:20`):

```
<!--[if BLOCK]><![endif]-->
```

`@script` is extracted and is not in the HTML. The `@if` comment **is**. So the first `<` in the child’s rendered HTML is the comment’s `<`, not `<div`.

`insertAttributesIntoHtmlRoot()` (used on first mount) uses `+` and still finds `div`, so the **first** nested mount HTML is valid: `<div wire:id="…" class="pcd-session-panel" …>`.

---

## 3. SPA / `DOMContentLoaded` class of bug — ruled out

Physio panel **does** use `->spa()` (`PhysioPanelProvider.php:122`). This click is `wire:click`, not `wire:navigate`.

| Check | Result |
|-------|--------|
| `DOMContentLoaded` / `livewire:navigated` in the session panel | None |
| `wire:ignore` on Session Info | None (only `wire:ignore` nearby is the New Session modal fieldset on the parent) |
| `@script` / `@endscript` | Present, and is the **correct** Livewire lifecycle for nested JS — not the SPA-chart failure mode |
| Chart `wire:ignore` + `$wire.on()` pattern | N/A — this is not a chart |

The `@script` block is involved only because it is wrapped in `@if` **before** the root, which plants the morph comment. That is a nested-component stub bug, not SPA navigation failing to re-init JS.

---

## 4. Server vs client — where `< wire:id>` is produced

Livewire 3.8.2 nested-child skip-render (`vendor/livewire/livewire/src/Features/SupportNestingComponents/SupportNestingComponents.php`):

On **first** mount of a given `:key`, the full child HTML is inlined in the parent response, and the parent memo stores `[$tag, $childId]`. The tag is parsed with:

```php
preg_match('/<([a-zA-Z0-9\-]*)/', $html, $matches, PREG_OFFSET_CAPTURE);
$tag = $matches[1][0];
```

Note `*` (zero or more). Against `<!--[if BLOCK]><![endif]-->`, the first `<` is followed by `!`, so the capture is **empty**.

On **later** parent renders (same `:key`), Livewire hijacks mount and returns only:

```php
$html = "<{$tag} wire:id=\"{$childId}\"></{$tag}>";
```

With `$tag === ''` that is exactly:

```html
< wire:id="vH1eIRoJhlA0gAwtmGtn"></>
```

PHP regex proof (same HTML the compiled view emits):

```
tag=[]
stub=< wire:id="vH1eIRoJhlA0gAwtmGtn"></>
insertAttributes tag=[div]
```

**Request timeline after clicking a card:**

| Request | What the server HTML contains |
|---------|-------------------------------|
| 1. `selectSession` | Full child HTML. Session Info can appear briefly. Parent memo stores tag `''`. |
| 2. `session-panel-mounted` (from child `mount()`) | Parent re-renders; child is “already rendered” → **stub** `< wire:id="…"></>` replaces the panel. Prefetch may mount more children. |
| Later `selectSession` / prefetch / any parent remorph | Cached keys keep using the empty-tag stub. Hidden cached panels are also stubs, so “instant cache switch” shows the leak instead of Session Info. |

This is a **server HTML** bug on request 2+, then the client morphs that fragment into the DOM. It is not a client-only hydration glitch, and not a missing `>` on the Session Info `<section>`.

Existing `Livewire::test()` coverage never asserts Session Info fields or absence of `< wire:id` after `onSessionPanelMounted`, so `tests/Feature/Filament/Physio/CaseSessionEmbedTest.php` can pass while this is broken.

---

## 5. Recent changes

| Commit | When | Relevance |
|--------|------|-----------|
| `2842a0f1` *Move case referral data onto injuries and persist physio modal drafts* | 2026-08-20 16:30 | Added `@if ($session !== null) @script … @endscript` **before** the root div (`case-session-panel.blade.php:20-21`). Plants the morph comment. |
| `8dc2e749` *Cache mounted session panels on case detail for faster switching* | 2026-08-20 23:45 | Replaced single `wire:key` remount with `$cachedSessionIds` loop, same `:key` kept across parent renders, plus `session-panel-mounted` second request + prefetch. **This is when the empty-tag stub became the click path.** |

Before caching, each selection changed `:key`, so Livewire fully remounted the child and rarely reused the stub. After caching, the whole point is to reuse the same key — which is exactly when the stub runs.

---

## 6. Scope

`CaseSessionPanel` is only referenced from Case Detail (`detail.blade.php:879-884`). `AppServiceProvider` registers that one alias. Legacy `PatientSessionDetail` redirects into Case Detail with `session_id` in the query string.

Isolated `Livewire::test(CaseSessionPanel::class, …)` still renders the real `<div>` (no parent stub path). Session Info tests that mount the child **alone** (payment, templates, closed case) do not exercise this bug.

**This is an embed/stub bug on Case Detail, not a defect in Session Info markup itself.**

Patient portal `case-detail.blade.php` has session **cards** but does not embed `CaseSessionPanel`. Out of scope.

---

## Root cause (exact)

1. **Trigger file/line:** `resources/views/filament/physio/patients/livewire/case-session-panel.blade.php:20-21` — `@if ($session !== null)` wrapping `@script` **before** `<div class="pcd-session-panel">` (line 162). Livewire emits `<!--[if BLOCK]><![endif]-->` as the first `<` in the child HTML.
2. **Explosion file/line:** `vendor/livewire/livewire/src/Features/SupportNestingComponents/SupportNestingComponents.php:40-42` stores tag `''`; `:22` later emits `< wire:id="{id}"></>`.
3. **Why every click hits it now:** `detail.blade.php:866-884` + `PatientCaseDetail::onSessionPanelMounted()` keep the same nested `:key` and immediately re-render the parent.

---

## Other observations (not the leak)

These are real, but they do **not** produce the literal `< wire:id>` text. Listed so Phase 2 can stay minimal.

| Item | Evidence | Role |
|------|----------|------|
| Full parent remorph on `selectSession` | Method is on `PatientCaseDetail`; no `skipRender` | Flash |
| Loading overlay | `detail.blade.php:872-877` + second request to clear it | Flash |
| Alpine `x-data="pcdSessionsInteractive(@js($selectedSessionId))"` | `detail.blade.php:809` — expression changes every selection | Possible extra Alpine reinit of the wrapper that contains nested Livewire; scroll already uses `session-carousel-scroll-to` |
| Overlay `x-show="false"` | `<x-loading.section-overlay>` defaults Alpine hide when not given `alpine-show` / `wire:loading` | Spinner may vanish even while `$sessionPanelLoading` is true |

---

## Proposed minimal fix (for approval)

**Do this only:**

1. In `case-session-panel.blade.php`, make `<div class="pcd-session-panel" …>` the **first HTML** in the view. Move `@if` / `@script` / `@endscript` (and, for safety, the two `@include`s) **inside** that root. Keep `@script` — do not invent a new JS lifecycle.
2. Do not touch Notes, Discharge, Referral, or Pain Map.
3. Do not change caching / prefetch / `selectSession` in this fix unless the leak remains after (1).
4. Add a Pest test on `CaseSessionEmbedTest` (or adjacent): `selectSession` → `onSessionPanelMounted` → assert Session Info fields (date, duration, pain, therapist, notes) and `assertDontSeeHtml('< wire:id')` (and ideally `assertSeeHtml('pcd-session-panel')`).

Optional follow-up (not required to fix the leak): stop passing `$selectedSessionId` into `pcdSessionsInteractive()` so `x-data` is stable.

**STOP — Phase 1 gate.** No Phase 2 until this root cause and the move-`@script`-inside-root fix are explicitly approved.
