# {Panel} · {Page name}

> Copy this file to `pages/{panel}/{NN}-{page}.md`. Fill every section; write "None" rather than deleting a section.
> How to fill it: `pages/README.md`. Shared context (shell, CSS order, components, scripts): `pages/_shared/*`.

| | |
|---|---|
| Tracker id | {P1 / F7 / A4 / X2} |
| URL | `/{panel}-dashboard/{slug}` |
| Page class | `app/Filament/...` |
| Main view | `resources/views/...` |
| Spec status | ☐ draft · 🟡 in review · ✅ reviewed |
| Inspected on | {date}, branch `play` @ {commit} |

---

## 1. Route and access

- **URL / params:** path, route params, query params read in `mount()` (and how they are decoded, e.g. `EncryptedId::decode`).
- **Panel guards:** role middleware, subscription gating, `canAccess()`.
- **Authorization:** every `authorize()` / `can()` / policy call, with ability and model.
- **Tenant scoping:** how the page makes sure the data belongs to the current user.
- **Redirects:** when and where the page redirects instead of rendering.
- **Title / heading / subheading / breadcrumbs:** exact text or method.

## 2. Source files

| Kind | File | Role |
|---|---|---|
| Page class | | |
| View | | |
| Partials | | |
| Livewire children | | (each child also gets sections 4–6 below, or its own spec if large) |
| Blade components | | |
| CSS (page + registry bundle) | | |
| JS | | |

## 3. Layout structure

Top-to-bottom tree of regions with root classes and the file each comes from.

```
.fi-page
└ .{page-root-class}                         ← view.blade.php:LINE
  ├ header …
  ├ …
```

**Mobile / tablet differences:**

## 4. Interactive elements

Every `wire:*`, `x-on:` / `@click`, `x-show` / `x-if`, `$dispatch`, `$wire.*` hit from `inspect_page` section 5 must appear here or in section 6.

| # | Trigger (what the user clicks / types) | Type | What opens or changes | File:line | Alpine only / Livewire |
|---|---|---|---|---|---|
| I1 | | dropdown · form modal · confirm modal · sheet · tab · dynamic section · accordion · filter/search · pagination · inline edit · toggle · upload · export · tooltip · link | | | |

**Browser events** (`$dispatch` / `x-on:*.window` / Livewire `dispatch`): name → who sends → who listens → effect.

## 5. Data loaded

| Block on screen | Source (Service / Repository method) | When (mount / lazy / tab / filter / page) | Cache key | Notes |
|---|---|---|---|---|

## 6. Actions and backend functions

| # | UI action | Livewire method | Validation (`*Rules` / rules) | DTO | Action / Service → Repository | Events → listeners / jobs / mail / notifications | Authorization | Result in UI |
|---|---|---|---|---|---|---|---|---|
| A1 | | | | | | | | toast text / close modal / redirect / refresh |

## 7. Logic flows

Numbered step-by-step flows for each important journey (happy path + main failure).

**Flow 1 — {name}**
1. …

## 8. States

| State | When | What is shown (component, copy) |
|---|---|---|
| Loading | | |
| True empty | | |
| Filtered empty | | |
| Validation error | | |
| Server error | | |
| Locked / no permission | | |
| Other | | |

## 9. Realtime and polling

Echo events, `#[On(...)]` listeners, `wire:poll`.

## 10. Rules and edge cases

Limits, quotas, tenant checks, encrypted IDs, timezones, translations, anything easy to miss.

## 11. React mapping

**API endpoints**

| Method | Path | Request | Response | Calls (existing backend) |
|---|---|---|---|---|

**Components:** shared components reused (from `_shared/components.md`) · new page components.
**CSS imports:** exact files, in order.
**Client state:** UI prefs keys, drafts, unsaved-changes keys.

## 12. Open questions

-
