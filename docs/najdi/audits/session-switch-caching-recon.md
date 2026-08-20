# Session Tab Switch — Caching & Prefetch Recon

**Date:** 2026-08-20  
**Scope:** Case Detail session carousel → embedded `CaseSessionPanel`  
**Status:** Phase 1 complete — implementation follows in same task.

---

## 1. Tab-switch mechanism

| Layer | Location | Behavior |
|-------|----------|----------|
| UI | `resources/views/filament/physio/patients/cases/detail.blade.php` | Session cards call `wire:click="selectSession({id})"` |
| Page | `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php` | `selectSession()` sets `$selectedSessionId` after ownership check |
| Panel | `app/Filament/Physio/Patients/Livewire/CaseSessionPanel.php` | Nested Livewire child mounted with `:key="'session-'.$selectedSessionId"` |

**Carousel:** All sessions for the case render as horizontal scroll tabs (`pcd-session-carousel__track` + prev/next nav). No server-side pagination — only CSS scroll.

---

## 2. Why every switch felt like a full reload

1. **`wire:key` destroyed the child on every switch** — changing `$selectedSessionId` replaced the single `<livewire:case-session-panel>` instance, forcing a full child `mount()` + render.
2. **No client-side cache** — previously viewed sessions were not retained in Livewire state or DOM.
3. **Spinner was parent-scoped** — `wire:loading wire:target="selectSession"` fired on *every* tab click, including returns to an already-loaded session (UI-only annoyance even if fetch were instant).

Each `CaseSessionPanel` mount re-runs authorization, loads session + exercises + templates + payment summary (multiple queries per panel).

---

## 3. Session counts

| Source | Count |
|--------|-------|
| `SessionRepository::listForCase()` | **Unbounded** — `get()` all rows for `injury_id`, ordered newest-first |
| Demo analytics seed | Up to **70 sessions** per case cited in perf docs |
| Typical UI | Carousel scroll (`>` arrow) when many tabs overflow — no tab pagination |

**Implication:** Unconditional preload of all sessions on case open would repeat the medical-history lazy-load mistake (see `physio-medical-history-lazyload-recon-2026-08-03.md`).

---

## 4. Per-session data weight (`CaseSessionPanel`)

| Data | Load trigger | Weight |
|------|--------------|--------|
| Session row + therapist | `getSessionProperty()` | Light |
| Session exercises + exercise names | `sessionExercises.exercise` eager load | Medium (all exercises for session, paginated in UI only) |
| Assigned templates + answers | `listForSession()` | Medium |
| Payment summary | Transaction sum query | Light |
| Available exercises catalog | `allOrderedByName()` on create/edit modal open | Heavy but modal-scoped |

Prefetching **2 adjacent sessions** (each side) is ~3–5 panel mounts — acceptable. Prefetching 70 is not.

---

## 5. Recommended caps

| Constant | Value | Rationale |
|----------|-------|-----------|
| `SESSION_PREFETCH_RADIUS` | **2** | Current + 2 left + 2 right = max **5** panels prefetched per center |
| `SESSION_CACHE_MAX_PANELS` | **10** | LRU cap on mounted panels per visit — evicts least-recently-used (never the selected session) |
| Prefetch trigger | After selected session mounts (`session-panel-mounted`) | Does not compete with initial panel load; cached switches prefetch immediately |
| Cache scope | `$cachedSessionIds` (LRU order) for page visit | Panels stay mounted (hidden) until eviction, delete, or page unmount |

Sessions beyond prefetch radius: first click shows spinner (uncached), then cache — same as Phase 2 spec.

---

## 6. Implementation approach (no backend changes)

- Track `$cachedSessionIds` on `PatientCaseDetail` (LRU-ordered; max **10** panels).
- Render one `CaseSessionPanel` per cached id; toggle visibility with `hidden` class instead of destroying components.
- Show loading overlay only when selecting an **uncached** session (`$sessionPanelLoading`).
- `prefetchAdjacentSessions()` adds neighbors after the selected panel mounts; respects LRU cap.
- `CaseSessionPanel` dispatches `session-panel-mounted` to clear loading state and trigger prefetch.
- `onSessionDeleted` evicts deleted session from cache.
- `enforceSessionCacheLimit()` evicts LRU entries when manual browsing exceeds the cap.

No new API endpoints required — prefetch uses the same nested Livewire mount path.
