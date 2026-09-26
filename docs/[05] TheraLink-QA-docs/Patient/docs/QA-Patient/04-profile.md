# Patient Panel — Page 4: Profile

`/patient-dashboard/profile` — identity editing (scoped to visible `patients.id` rows) + password change (`savePassword()`, scoped to `auth()->user()` only). Documented known drift: password logic lives in the Filament page, not a dedicated Action/service.

## 🔒 Security

- **The single most important scoping fact on this page: identity editing and password change use *two different ownership scopes*.** Identity fields are scoped per `patients.id` (a specific relationship/card); password change is scoped to `auth()->user()` (the whole account) with no `patients.id` parameter at all. Confirm the UI never implies these are the same scope — test editing identity on one child's card and confirm it has zero effect on the guardian's own password, and vice versa.
- **Guardian editing a ward's identity fields vs their own.** As a guardian with both their own `patients` row and a ward's, switch between contexts and edit identity fields in each. Confirm edits apply strictly to the correct `patients.id` row — a mistaken write here would corrupt one person's clinical identity record with another's data, which is about as serious a data-integrity bug as this system can produce.
- **Can a guardian change a ward's login password from the ward's Profile view?** Per the documented scope (`auth()->user()` only, no `patients.id` param), this strongly suggests **no** — a guardian viewing "as" a ward technically can't change a password that belongs to a `users.id` that isn't their own authenticated session. Confirm this exact boundary explicitly: does the password form even render in ward-context, and if it does, does submitting it silently do nothing, error, or (worst case) actually change the *guardian's own* password by mistake because the backend ignores the ward context and just operates on `auth()->user()`? This last failure mode is the most dangerous one to rule out.
- **Weak new password / mismatched confirmation** — confirm rejected with clear validation, current password unchanged, and no partial state (e.g. old password invalidated before the new one is confirmed valid).
- **`savePassword()` — confirm `Hash::check()` against `auth()->user()->password` can't be bypassed via a crafted request that omits or blanks the current-password field.**
- **Blade wiring regression check** — `wire:submit.prevent="savePassword"`, not `changePassword` (documented past bug source); confirm this hasn't regressed if the Profile page has been touched since.
- **Identity field edits — confirm scoped strictly to `patients.id` rows the authenticated user (or their guardian relationship) actually owns**, rejecting a crafted request targeting an unrelated `patients.id`.
- **Guardian phone number editable-by-ward question (the P0 flagged elsewhere)** — this page is *exactly* where that scenario plays out physically: a ward with independent portal access attempts to edit their own phone number from here. Confirm and document the actual, intended, and currently-enforced rule (guardian-controlled / ward-editable / editable-with-notification) rather than leaving it undefined.

## 🎨 UI

- **Password change and identity editing sharing one page** — confirm the two sections are visually and functionally distinct enough that a patient/guardian doesn't confuse "Save" on one section as also saving the other (a shared "Save" button spanning both would be a real UX/security-adjacent hazard).
- **Guardian context indicator** — confirm it's unambiguous which `patients.id` row's identity fields are currently being edited (which child, or "your own"), especially important given how serious a misdirected identity edit would be.
- **Field-level validation clarity** — DOB, gender, name fields; confirm sensible constraints (no future DOB, no empty required name fields) with specific inline errors.
- **Responsive form layout at 375px** — confirm both sections (identity + password) remain usable without fields overlapping or truncating on a small screen.
- **Success/confirmation feedback** — confirm a clear, section-specific success message after saving identity fields vs after changing password, so a patient knows exactly which action succeeded.

## ⚡ Performance

- **Confirm loading this page for a guardian with several wards doesn't eagerly load every ward's full identity/profile data just to populate a dropdown/selector for "which record am I editing"** — should be a lightweight list (name + id) until a specific context is selected.
- **Password change submission — confirm this is a single fast operation** (hash check + update), not incidentally triggering unrelated heavier queries (e.g. re-fetching the entire `visiblePatients` set) on every password-change attempt.

## 🔀 Logic Flow

- **Guardian edits a ward's identity fields; ward later claims their own account (`/claim-account`) using name + DOB matching.** Confirm the claim-matching logic uses the *current* (possibly guardian-edited) name/DOB values correctly — if a guardian corrected a typo in the child's name right before the child attempts to claim their account using their legal ID, confirm the claim flow isn't broken by an edit that happened moments earlier (e.g. a caching issue where claim-matching reads a stale pre-edit identity snapshot).
- **Password changed here — does it interact with the existing WhatsApp-based activation/login-ready message history at all?** Confirm changing a password via Profile doesn't somehow re-trigger or conflict with any of the activation-token-based flows (token-based activation is a separate mechanism from day-to-day password change) — these are two different systems and should never cross-talk.
- **Identity field edit on a `patients.id` row that belongs to a relationship currently in `pending` reports-access status.** Confirm identity editing is allowed regardless of consent status (consent only gates *reports visibility*, not the patient's ability to correct their own basic identity info) — or if it's actually blocked, confirm that's a deliberate, documented choice and not an accidental side effect of a status check that's scoped too broadly.
- **Two guardians of the same child both have Profile access to that child's identity fields simultaneously.** Guardian A edits the child's name; Guardian B, viewing a stale form, submits an edit to a different field moments later. Confirm this doesn't silently overwrite Guardian A's change with stale data from Guardian B's outdated form load (last-write-wins on a whole-record save vs a field-level merge — document which actually happens).
- **A guardian-only user (zero `patients` rows) opens Profile.** Confirm the page correctly shows only the password-change section (no identity fields to edit, since a guardian-only user has no `patients` row of their own) rather than erroring or showing a broken/empty identity form.
