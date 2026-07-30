# Follow-up: Contact submission read / unread state

**Date logged:** 2026-07-23  
**Status:** Open — deferred from Contact Submissions UI/UX Phase 2  
**Parent recon:** [task-contact-submissions-ui-recon.md](./task-contact-submissions-ui-recon.md)

---

## Why deferred

Phase 2 was scoped to presentation-only fixes (badge colors, filter collapse, modal layout, metadata de-emphasis). Read/unread requires a **schema change** (`viewed_at` or equivalent) plus model, repository, and Action wiring — a separate task per workflow, not a line item inside a UI pass.

Product decisions are **not yet spec'd**. Do not implement until answered below.

---

## Open product questions (must answer before build)

1. **Nav badge:** Should unread contact submissions appear as a count on the Admin sidebar “Contact Submissions” nav item (like notifications), or only as in-table row indicators?
2. **First open vs re-open:** Does opening “View Details” set `viewed_at` only on **first** open, or update on every open?
3. **Legacy rows:** Treat all existing submissions as unread until opened, or backfill `viewed_at = submitted_at` for historical rows?
4. **Export / filters:** Should CSV export or filters include a “Unread only” dimension?

---

## Technical sketch (for the follow-up task only)

| Layer | Proposed change |
|-------|-----------------|
| Migration | Nullable `viewed_at` timestamp on `contact_submissions` |
| Model | Add to `$fillable` + `immutable_datetime` cast |
| Repository | `markViewed(int $id): void` (idempotent if first-open-only) |
| Action | `MarkContactSubmissionViewedAction` |
| Presenter | Expose `is_unread` for row styling |
| Page | Call Action from `viewDetails()` after authorize |
| UI | Bold name + dot and/or left-border accent on unread rows |
| Tests | Feature test: open modal → `viewed_at` set; indicator clears |

**Precedent:** Admin notifications use `read_at` — similar pattern, but **do not modify notifications** as part of this follow-up.

---

## Out of scope for follow-up unless product says otherwise

- Push/email alerts for new submissions
- Multi-admin “assigned to” workflow
- Undo delete

---

## Acceptance criteria (draft)

- [ ] Product questions above answered and recorded in this doc
- [ ] Migration approved and applied
- [ ] Unread rows visually distinct on list page
- [ ] Opening detail modal marks submission viewed per spec
- [ ] Nav badge behavior matches spec (or explicitly excluded)
- [ ] Pest feature tests cover happy + idempotency paths

**Gate:** Do not start implementation until product sign-off on the questions above.
