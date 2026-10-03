# Fat-page extraction — team contract

**Date:** 2026-09-12  
**Source:** `[01] phased-fat-pages-plan.md` §1  
**Status:** Agreed for Phase 1+ (Phase 0 complete)

These rules apply to **every** fat-page extraction PR. Violating them is grounds to reject the PR, not to “fix later.”

---

## Hard rules

1. **One vertical slice per PR** — one page cluster (or one shared extraction used by two pages). Do not thin everything in one PR.
2. **Behavior freeze** — same HTTP/Livewire method names Blade already calls (`saveAppointment`, `createNewPatient`, …) unless Blade is updated in the **same** PR. Prefer Page methods that become one-liners calling Actions.
3. **No UI redesign** in extraction PRs — Pattern A / Alpine / FullCalendar / chart event names stay identical.
4. **Authorize before Action** — keep `$this->authorize` / ownership checks in the Page (or Policy called from the Page). Never rely on “Action will notice.”
5. **Feature/Unit gate** — after every phase: `./vendor/bin/pest` green. Add or extend Feature tests **before** or **with** the extraction for happy path + one unhappy path of the moved logic.
6. **No silent catch** — do not wrap extractions that swallow; let failures hit the global reporter.
7. **Cache contracts** — if a page caches (Appointments 30s stats, session panel prefetch), document the cache key in the new Service and bust on the same mutations as today. See `[02] baseline-checklist.md`.
8. **Do not invent Filament Resources** mid-phase — stay on custom Pages.
9. **Do not expand DTO folder renames** (`DTO` vs `DTOs`) in these PRs — follow the domain’s existing folder.
10. **Rollback shape** — prefer additive Action + thin Page call in one commit so revert is safe.

---

## Explicitly forbidden in extraction PRs

- Converting Pages → Filament **Resources** / native Forms tables
- Pattern A → another modal pattern (or new plan-modal instances)
- Chart.js → ApexCharts migration
- Deleting Volt / Flux / orphaned JS / starter auth (separate dead-weight plan)
- Broad cross-domain Event rewrites unless the extraction **creates** a new cross-domain side effect
- UUID migration / EncryptedId removal

---

## PR checklist (copy into description)

```markdown
## Fat-page extraction PR

- [ ] Phase number: _
- [ ] Pages/Concerns touched: _
- [ ] New Actions/Queries/Repos (list): _
- [ ] Policies added/updated: _
- [ ] Blade/Livewire method names unchanged OR updated in-lockstep
- [ ] Cache keys documented / invalidation preserved
- [ ] Feature/Unit tests added for extracted path
- [ ] `./vendor/bin/pest` green
- [ ] Manual smoke (panel + flow): _
- [ ] No Filament Resource migration
- [ ] No Pattern A / chart library change
- [ ] No cross-domain Event rewrite unless new side effect requires it
```

---

## Thin-enough exit bar (reminder)

A page/concern is done when:

- No raw Eloquent `Model::query()` for business reads/writes (prefer repository)
- No multi-step domain orchestration inline — lives in one Action/Service
- Calculations that survive a UI rewrite live in Domain/Application
- Page public API used by Blade is unchanged or Blade updated in-lockstep
- Policy exists or is called consistently for mutations touched
- Feature test covers the extracted path

LOC reduction is a **symptom**, not the goal.
