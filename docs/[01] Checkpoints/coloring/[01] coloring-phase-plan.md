# TheraLink — Coloring audit & phase plan

**Date:** 2026-10-03  
**Type:** Baseline color audit + phased remediation tracker (⬜ todo · 🟡 in progress · ✅ done · ⚠️ leftover · ⛔ skip / low ROI)  
**Scope:** Panel shells (Admin / Physio / Patient), shared Pattern A / loading / toast / notification chrome, public marketing, auth (`login.css`).  
**Out of scope:** Chart series redesign as a product feature, print/PDF layout redesign (token alignment only), third-party widget skins (SurveyJS/FullCalendar deep themes beyond brand hooks).  
**Authority:**

| Source | Role |
|--------|------|
| `docs/[01] Checkpoints/coloring/skill.md` | **60-30-10** visual balance (this program’s ratio law) |
| `docs/[01] Checkpoints/tech-stack-consistency-audit.md` + workspace TheraLink rules | Panel brand table: Admin `#3E6AB3` · Physio `#4CAF93` · Patient `#0EA5E9` |
| Existing CSS variables under `public/css/filament/` | Runtime truth today (often diverges from the brand table) |

---

## 0. Definitions (how we use the terms)

| Term | Meaning here |
|------|----------------|
| **60% — Dominant** | Quiet page/panel backgrounds and large surfaces (`#F8FAFC` / white / cream). Must stay visually calm. |
| **30% — Secondary** | Structure: cards, nav chrome, section bands, table headers — hierarchy without screaming. |
| **10% — Accent** | Brand primary + emphasis: primary buttons, active nav, links, sparse highlights. Not large solid fills. |
| **Brand primary** | The one hue that identifies a panel (Admin blue / Physio green / Patient sky). |
| **Semantic status** | Success / warning / danger / neutral — must not silently equal “brand primary” unless documented. |
| **Color leak** | Wrong panel’s hue appears on another surface, or a one-off hex bypasses tokens. |
| **Competing palette** | Tailwind defaults (`blue-600`, `emerald-*`, `violet-*`, purple event chips) fighting brand tokens. |

**Rule of thumb**

```
Quiet surfaces (60) → structured secondary chrome (30) → sparse brand accent (10)
One brand primary per panel · status colors ≠ brand by accident · tokens > hardcoded hex
```

Percentages are **visual balance**, not pixel math. Healthcare UI: calm dominant/secondary; accent carefully.

---

## 1. Verdict (current baseline)

Theralink has a **usable token layer** (Admin is closest to the written brand), but **runtime identity does not match the documented three-panel split**. Physio and Patient currently share clinical blue `#1A6B9E`; documented Physio green and Patient sky appear only in shells, status bits, notifications, or marketing.

### 1.1 Documented vs runtime primaries

| Surface | Documented brand | Runtime primary (verified) | Match? |
|---------|------------------|----------------------------|--------|
| **Admin** | `#3E6AB3` | `#3E6AB3` (`AdminPanelProvider`, `admin-panel.css`) | ✅ |
| **Physio** | `#1A6B9E` | `#1A6B9E` (`PhysioPanelProvider`, `--tl-panel-accent`, `--tm-brand`) | ✅ |
| **Patient** | `#0EA5E9` | `#0EA5E9` (`PatientPanelProvider`, `--pt-primary`, `--tm-brand`) | ✅ |
| **Public / Auth** | Physio clinical blue | `#1A6B9E` (`home.css`, `login.css`) | ✅ |
| **Patient notifs / toasts / some PDFs** | `#0EA5E9` | `#0EA5E9` in those files only | ⚠️ Split personality |

### 1.2 60-30-10 snapshot (qualitative)

| Surface | Dominant (60) | Secondary (30) | Accent (10) | Balance |
|---------|---------------|----------------|-------------|---------|
| Admin content | Slate page bg + white cards | Light sidebar / borders | `#3E6AB3` CTAs | Mostly healthy |
| Physio shell | Slate content | **Saturated blue sidebar** (`#2080BE` frame) | Blue CTAs + green clinical bits | Accent/secondary **overweight** in chrome |
| Patient shell | Light surfaces | Same blue/green frame language as Physio | Blue CTAs; hover jumps to green `#3d9a80` | Leak + overweight chrome |
| Public | Cream / pale green wash | Solid blue/green section fills | Dual blue+green CTAs | Section solids push accent past ~10% |
| Auth | Calm form surface | Muted labels (`#5B6472` — good contrast) | Public blue primary | OK if marketing-owned |

**Net:** Fix coloring by **locking one authority brand table**, remapping **panel providers + shared `--tm-*` / `--tl-*` / `--pt-*` once**, then sweeping **leaks, hardcoded hex, and Tailwind competing hues** — not by painting individual screens.

---

## 2. Goals & success metrics

### 2.1 Product goals

1. A user can tell Admin / Physio / Patient apart by **accent alone**, without reading the URL.
2. Every surface obeys **60-30-10**: quiet foundation, structured secondary, sparse accent.
3. **One token owns each role** per panel; Blade/CSS rarely ship raw hex for brand colors.
4. Semantic success/warning/danger remain readable and **not** aliased to the wrong brand by default.
5. Public + auth stay intentional (document as marketing dual-brand **or** align to one product primary).

### 2.2 Exit metrics (after Phase 4)

| Check | Target |
|-------|--------|
| Filament `colors.primary` per panel | Matches authority table |
| `--tm-brand` under `html:has(.fi-panel-*)` | Matches same table |
| Patient primary CTA hover | Same family as Patient primary (no Physio green jump) |
| Hardcoded `#1a6b9e` / `#4caf93` / `#0ea5e9` outside token files | Trend to zero on touched pages; no new literals in PRs |
| Purple/indigo “decorative” accents on clinical lists | Removed or mapped to documented status taxonomy |
| Muted text on white | ≥ ~4.5:1 for body/label text (prefer `#64748B` / `#5B6472` over `#94A3B8` for copy) |

---

## 3. Non-goals / anti-patterns

| Do | Don’t |
|----|--------|
| Change tokens at the panel root, then let pages inherit | Repaint one Blade file with a new hex while providers stay wrong |
| Keep 60% surfaces quiet (off-white / cream) | Flood sidebars and section bands with solid brand fills |
| Use accent for primary actions + active states | Use accent as full-page or full-sidebar background |
| Keep status green/amber/red semantic | Set `--*-success` = brand blue “because Filament” without a decision |
| Align public dual-brand in writing if you keep it | Pretend panels and marketing already share one primary |
| Healthcare-calm hierarchy | Introduce purple/violet “AI chic” or rainbow Tailwind chips |

---

## 4. Authority brand card (lock in Phase 0)

Locked 2026-10-11. The live Physio panel is the reference: clinical blue is the Physio accent, olive is success, surfaces stay quiet.

| Role | Hex | 60-30-10 use |
|------|-----|--------------|
| Admin primary | `#3E6AB3` | ≤10% accent in Admin |
| Physio primary | `#1A6B9E` | ≤10% accent in Physio. Hover `#155A7F`. Soft chip `#E8F2F8` / text `#155A7F` |
| Patient primary | `#0EA5E9` | ≤10% accent in Patient. Hover `#0284C7` |
| Shared surfaces | `#FFFFFF` / `#F8FAFC` | ~60% dominant |
| Shared structure | borders `#E5E7EB`, muted text, card elevation | ~30% secondary |
| Danger | `#DC2626` (+ soft tints) | Status only |
| Warning | Existing `--tl-panel-status-warning-*` family | Status only |
| Success (semantic) | Olive `#639922`, background `#EAF3DE`, text `#3B6D11` | Status on every panel. Separate from the accent |

**Public / auth:** Option B. Public and login accent is Physio clinical blue `#1A6B9E`. Olive is the success color, not a second brand fill.

---

## 5. Phase tracker

| Phase | Name | Depends on | Status | Outcome |
|------:|------|------------|--------|---------|
| 0 | Authority lock + inventory | — | ✅ | Physio live blue is the signed accent |
| 1 | Panel token remap (providers + roots) | 0 | ✅ | Admin blue, Physio blue, Patient sky |
| 2 | 60-30-10 shell rebalance | 1 | ✅ | Sidebars are quiet surfaces |
| 3 | Leak & competing-palette sweep | 1 | ✅ | Green, purple, and default Tailwind accents now follow the locked palette |
| 4 | Contrast, status semantics, guards | 2–3 | ⚠️ | Success is olive and Patient labels are darker. No CI guard yet |
| 5 | Public + auth alignment | 0 | ✅ | Public and login use clinical blue |
| 6 | Hardening / drift prevention | 4–5 | ⚠️ | Checklist not installed |

Mark ✅ in this table as each phase closes; keep finding-level detail in §7–§8.

---

## 6. Priority fix order (cross-phase)

1. **Lock authority** — stop debating hex in PRs (Phase 0).  
2. **Remap Physio + Patient providers and `--tm-brand` / `--pt-*` / `--tl-panel-accent`** (Phase 1) — highest identity ROI.  
3. **Fix Patient primary hover leak** (`#1a6b9e` → hover `#3d9a80`) and white-theme Admin contamination (Phase 1–3).  
4. **Quiet Physio/Patient sidebars** — stop using full-height saturated brand as secondary chrome (Phase 2).  
5. **Decouple success from brand blue** on Physio/Patient Filament `success` colors (Phase 4).  
6. **Sweep hardcoded PCD/page hex + Tailwind `blue-*/emerald-*/violet-*`** on lists/modals (Phase 3).  
7. **Public/auth decision** and solid-section accent diet (Phase 5).

---

## 7. Findings (baseline audit)

Severity: **Critical** = wrong identity at scale · **High** = clear 60-30-10 or cross-panel failure · **Medium** = real drift/competing palette · **Low** = hygiene.

### Phase-mapped finding index

The live Physio panel is the reference. ✅ means the root cause is fixed. ⚠️ means copied colors on individual screens can still disagree with that root.

| ID | Sev | Surface | Short problem | Primary phase |
|----|-----|---------|---------------|---------------|
| ✅ C-01 | Critical | Physio | Written brand now matches runtime `#1A6B9E` | 1 |
| ✅ C-02 | Critical | Patient | Runtime primary is sky `#0EA5E9` | 1 |
| ✅ C-03 | Critical | Shared | Patient popup brand is sky; Physio popup brand stays clinical blue | 1 |
| ✅ C-04 | High | Physio | Sidebar is a quiet white surface; accent is the active item | 2 |
| ✅ C-05 | High | Patient | Shell is quiet, with sky on the active item | 2 |
| ✅ C-06 | High | Patient | Primary button hover stays in the sky family | 3 |
| ✅ C-07 | High | Patient | Shell, notifications, and toasts share sky | 1 |
| ✅ C-08 | High | Physio | Success is olive `#639922`, separate from the blue accent | 4 |
| ✅ C-09 | High | Physio | Shared clinical colors match clinical blue. Green and purple section accents are gone | 3 |
| ✅ C-10 | High | Public/Auth | Public and login accent is clinical blue `#1A6B9E` | 5 |
| ✅ C-11 | High | Docs | Rules and the audit now say Physio `#1A6B9E` | 0 |
| ✅ C-12 | Medium | Physio/Patient | Light theme keeps each panel’s own accent | 1 |
| ✅ C-13 | Medium | Physio | Assessment, template, and session accents stay in slate or clinical blue | 3 |
| ✅ C-14 | Medium | Admin/Physio | Included checks and the admin select action no longer use default emerald or blue | 3 |
| ⚠️ C-15 | Medium | Admin | `--panel-primary` exists. Older `--physio-primary` name is still shared | 3 |
| ✅ C-16 | Medium | Public | Solid green section fill is a tint. Hero stays in one blue family | 5 |
| ✅ C-17 | Medium | Patient | Muted label text is `#5B6472` | 4 |
| ✅ C-18 | Medium | Admin | Activity type color uses Admin blue | 3 |
| ✅ C-19 | Low | Admin | Admin page CSS uses `var(--admin-primary)` | 6 |
| ✅ C-20 | Low | Public/Auth | Text selection uses clinical blue | 5 |

---

### 7.1 Critical / high detail

#### C-01 · Physio primary is clinical blue, not documented green
| | |
|--|--|
| **Severity** | Critical |
| **Where** | `app/Providers/Filament/PhysioPanelProvider.php` (~48–49); `public/css/filament/Physio/theme-tokens.css` (~17–20); `physio-panel.css` (~2–14); `form-modal.css` (~33–44) |
| **Problem** | Filament `primary` + `--tl-panel-accent` + `--tm-brand` are `#1A6B9E`. Documented Physio brand is `#4CAF93` (green appears as `--tl-panel-brand-green` / clinical accent / frame end only). |
| **Rule** | Brand identity; 60-30-10 “one accent system per product surface”. |
| **Fix** | After Phase 0 lock: set provider + `--tl-panel-accent` (+ hover/soft) to Physio green; keep blue only if explicitly demoted to secondary frame (or remove). |

#### C-02 · Patient primary is the same blue as Physio
| | |
|--|--|
| **Severity** | Critical |
| **Where** | `PatientPanelProvider.php` (~43–45); `patient-panel.css` (~2–28); `form-modal.css` (~47–58) |
| **Problem** | Patient identity collapses into Physio’s runtime blue. Documented Patient sky `#0EA5E9` is not the shell primary. |
| **Rule** | Brand identity; cross-panel differentiation. |
| **Fix** | Remap `--pt-primary` / Filament colors / patient `--tm-brand` to `#0EA5E9` (+ hover/soft derived). |

#### C-03 · Shared Pattern A tokens duplicate the collapse
| | |
|--|--|
| **Severity** | Critical |
| **Where** | `public/css/filament/form-modal.css` (~10–58) |
| **Problem** | Teleported modals inherit `--tm-brand`. Physio and Patient blocks are identical `#1a6b9e` stacks, so modal chrome cannot express panel identity. |
| **Rule** | Token single-source; accent = panel brand. |
| **Fix** | Patient block → sky scale; Physio block → locked Physio primary; Admin unchanged. |

#### C-04 · Physio sidebar consumes accent budget
| | |
|--|--|
| **Severity** | High |
| **Where** | `theme-tokens.css` (`--tl-panel-sidebar-bg: var(--tl-panel-frame-from)` → `#2080BE`); laralcn sidebar consumption |
| **Problem** | Full-height saturated brand fill reads as a second “primary surface”, crowding the 10% accent allowance and stressing a healthcare UI. |
| **Rule** | 60-30-10 — accent sparingly; secondary for structure. |
| **Fix** | Sidebar = surface/muted secondary; brand on active item + CTAs only (or a thin edge accent). |

#### C-05 · Patient shell clones Physio frame
| | |
|--|--|
| **Severity** | High |
| **Where** | `Patient/laralcn-sidebar.css` frame tokens (~14–18, ~67) |
| **Problem** | Shared `#2080BE` / `#4EAE92` frame language makes Patient feel like Physio with different copy. |
| **Rule** | Cross-panel leak; 60-30-10 consistency across product. |
| **Fix** | Patient-owned quiet shell + sky accent; do not reuse Physio gradient frame. |

#### C-06 · Patient primary button hover → Physio green
| | |
|--|--|
| **Severity** | High |
| **Where** | `patient-panel.css` (~288–298) — comment even says “patient primary green” while idle fill is blue |
| **Problem** | Idle `#1a6b9e`, hover `#3d9a80`. Classic leak + confused brand story on the most important control. |
| **Rule** | Accent family continuity; no cross-panel hover. |
| **Fix** | Hover = darker Patient primary (`--pt-primary-dark`). |

#### C-07 · Patient split personality (shell vs notifications)
| | |
|--|--|
| **Severity** | High |
| **Where** | `notifications.css` (~1461–1465); `filament-toast.css` (~152–157); patient export accents `#0ea5e9` vs shell `#1A6B9E` |
| **Problem** | Some Patient-adjacent surfaces already use documented sky; the shell does not. Users see two Patient brands. |
| **Rule** | Apply rule consistently across the product (`skill.md`). |
| **Fix** | Make sky the global Patient primary (Phase 1); notifications become the reference, not the exception. |

#### C-08 · Success color = brand blue (Physio/Patient)
| | |
|--|--|
| **Severity** | High |
| **Where** | `PhysioPanelProvider` / `PatientPanelProvider` `success => '#1A6B9E'`; `--physio-success` / `--pt-success` aliases |
| **Problem** | “Success” cannot be distinguished from “brand”. Admin correctly uses green success `#4CAF93` beside blue primary. |
| **Rule** | Status semantics; calm clinical hierarchy. |
| **Fix** | Semantic success green (or status tokens); brand primary only on `primary`. |

#### C-09 · Hardcoded hex drift in Physio PCD / pages
| | |
|--|--|
| **Severity** | High |
| **Where** | `physio-pcd-components.css` (many literals); page CSS with mixed `#1a6b9e` / `#4caf93` fallbacks |
| **Problem** | Even after token remap, literals will keep the old blue alive. |
| **Rule** | Tokens > hex; one pattern per concern. |
| **Fix** | Replace with `var(--physio-primary)` / `--tl-panel-*`; unify fallbacks. |

#### C-10 · Public/auth fourth primary
| | |
|--|--|
| **Severity** | High |
| **Where** | `public/css/filament/public/home.css` (~47–50, ~92–94); `login.css` |
| **Problem** | Marketing `#207FBF` matches neither Admin `#3E6AB3` nor panel runtime `#1A6B9E`. |
| **Rule** | Consistency across product **or** explicit documented exception. |
| **Fix** | Phase 0 option A or B; implement in Phase 5. |

#### C-11 · Docs ≠ code authority conflict
| | |
|--|--|
| **Severity** | High |
| **Where** | Workspace rules + tech-stack audit (~272) vs Filament providers vs some QA notes (`#207FBF`) |
| **Problem** | Engineers cannot know which hex is “correct”. |
| **Rule** | Single source of truth. |
| **Fix** | Phase 0 brand card; update audit line + this folder’s card in the same change that remaps code. |

---

### 7.2 Medium / low (summary)

- **C-12** White themes on Physio/Patient adopt Admin `#3E6AB3` — desaturate own brand instead.  
- **C-13 / C-14 / C-18** Purple/indigo/violet Tailwind and Admin activity purple — replace with brand-tint or status taxonomy.  
- **C-15** Admin remaps `--physio-primary` for shared PCD — rename to panel-neutral `--panel-primary` when touching.  
- **C-16 / C-20** Public solid sections + green selection — soft tints; accent on CTAs.  
- **C-17** Patient muted `#94A3B8` — align toward auth’s `#5B6472` for copy.  
- **C-19** Admin page-level hex redeclarations — `var(--admin-primary)` opportunistically.

### 7.3 Already in good shape (not findings)

- Admin primary token + provider alignment with docs.  
- Shared loading primary hooks (`--tl-loading-primary`) exist per panel (values wrong where brand wrong — structure OK).  
- Public marketing token layer (`--tl-*` / `--marketing-*`) is centralized even if values need a decision.  
- Auth muted text contrast is a good reference for panels.

---

## 8. Phases (detailed)

### Phase 0 — Authority lock + inventory · ⚠️

**Goal:** One signed brand card; no more conflicting “correct” hexes.

**Work**

1. Confirm §4 table (or explicitly revise it if product wants runtime blue as the new Physio brand — then **update** tech-stack audit + rules, do not leave both).  
2. Choose public/auth **Option A or B**.  
3. Inventory complete: providers, `form-modal.css` `--tm-*`, `theme-tokens.css`, `patient-panel.css` `:root`, `notifications.css` / toasts, `login.css` / `home.css`.  
4. Paste the signed card into this folder (keep `skill.md` as ratio law only).

**Exit criteria**

- [ ] Brand card approved (hex + public option)  
- [ ] Finding C-11 closed in docs  
- [ ] No open “which blue?” questions for implementers  

**Estimate:** 0.5–1 day (decision), not a paint job.

---

### Phase 1 — Panel token remap · ⚠️

**Goal:** Runtime primaries match the authority card end-to-end for Filament + Pattern A + Patient `--pt-*`.

**Work**

1. Update `PhysioPanelProvider` / `PatientPanelProvider` `colors.primary` (and stop mirroring primary into `success` — see Phase 4 if split across PRs).  
2. Remap `--tl-panel-accent*` (Physio) and `--pt-primary*` (Patient).  
3. Remap `form-modal.css` `html:has(.fi-panel-physio|patient)` `--tm-brand*` blocks.  
4. Align `notifications.css` / `filament-toast.css` to the **same** variables (Patient sky becomes universal, not special-case).  
5. Fix white-theme remaps (C-12): own brand desaturated, not Admin primary.  
6. Smoke: open create/edit Pattern A modal in each panel — accent matches panel.

**Exit criteria**

- [ ] C-01, C-02, C-03, C-07 addressed  
- [ ] Screenshot or checklist: Admin blue / Physio green / Patient sky on primary buttons  

**Estimate:** 1–2 days  
**Code touchpoints:** Filament providers; `theme-tokens.css`; `patient-panel.css`; `form-modal.css`; toast/notification panel blocks.

---

### Phase 2 — 60-30-10 shell rebalance · ⚠️

**Goal:** Chrome stops eating the accent budget; healthcare calm restored.

**Work**

1. Physio/Patient sidebars → quiet secondary surfaces; brand on active nav + CTAs (C-04, C-05).  
2. Revisit frame gradients: thin accent edge OK; full-bleed saturated column not OK under the skill.  
3. Audit topbar/header chips for accent spam.  
4. Spot-check dashboards: dominant bg still slate/cream; cards white; accent sparse.

**Exit criteria**

- [ ] Sidebar no longer full-height primary fill  
- [ ] Visual pass: accent feels ~10% on dashboard + one list page per panel  

**Estimate:** 1–2 days

---

### Phase 3 — Leak & competing-palette sweep · ✅

**Goal:** Kill cross-panel contamination and Tailwind/default rainbows on hot paths.

**Work**

1. Fix Patient `tm-btn--primary:hover` leak (C-06).  
2. Replace high-traffic hardcoded hex in `physio-pcd-components.css` and worst page CSS (C-09).  
3. Blade sweep: `bg-blue-600`, `emerald-*`, `violet-*`, `indigo-*` on Admin/Physio/Patient lists & modals → tokens (C-14).  
4. Remove/replace purple assessment/template/activity accents (C-13, C-18).  
5. Start renaming shared `--physio-primary` coupling toward `--panel-primary` when files are touched (C-15).

**Exit criteria**

- [ ] C-06 gone  
- [ ] No purple decorative accents on clinical list chrome without a documented status role  
- [ ] Touched PCD paths use CSS variables  

**Estimate:** 3–5 days (opportunistic OK if prioritized hot paths first)

---

### Phase 4 — Contrast, status semantics, guards · ⚠️

**Goal:** Status means status; text stays readable; drift gets harder.

**Work**

1. Filament + CSS: `success` ≠ brand blue on Physio/Patient (C-08); Admin pattern is the reference.  
2. Patient/Admin muted text for labels/body → AA-minded tokens (C-17).  
3. Optional Pest/architecture guard: forbid new raw panel-brand hex outside allowlisted token files (mirror spirit of `InlineStylesGuardTest`).  
4. Document status taxonomy (success/warn/danger/neutral + optional clinical accent).

**Exit criteria**

- [ ] C-08, C-17 closed  
- [ ] Status legend documented  
- [ ] Guard merged **or** explicit ⛔ with reason  

**Estimate:** 1–2 days (+ guard extra)

---

### Phase 5 — Public + auth alignment · ⚠️

**Goal:** Marketing and login obey the Phase 0 decision without breaking the public composition.

**Work**

1. Implement Option A (document dual-brand) or B (align accents).  
2. Soften solid section fills / selection green if they still violate 60-30-10 (C-16, C-20).  
3. Ensure waitlist/contact/about consume the same `--tl-*` / `--marketing-*` roots.

**Exit criteria**

- [ ] C-10 closed per chosen option  
- [ ] Public first viewport still one composition (no panel chrome bleed)  

**Estimate:** 1–3 days depending on Option B scope

---

### Phase 6 — Hardening / drift prevention · ⚠️

**Goal:** New UI cannot reintroduce a fourth blue.

**Work**

1. PR checklist: token vars only for brand; no new `#1a6b9e` / random Tailwind palette.  
2. Opportunistic `var(--admin-primary)` cleanup (C-19).  
3. When touching leftovers, migrate to Pattern A tokens + panel vars (workspace “touch a leftover → migrate”).  
4. Re-run a short visual checklist quarterly (one dashboard + one modal per panel + public home).

**Exit criteria**

- [ ] Checklist linked from this doc  
- [ ] C-19 trending down on touched Admin CSS  

**Estimate:** ongoing; 0.5 day to install habits

---

## 9. Suggested PR slicing

| PR | Contents |
|----|----------|
| PR1 | Phase 0 docs only (brand card + this tracker status) |
| PR2 | Phase 1 token remap (providers + root CSS) — no page redesign |
| PR3 | Phase 2 shell/sidebar quieting |
| PR4 | Phase 3 leaks (Patient hover + hot-path hex/Tailwind) |
| PR5 | Phase 4 status + muted contrast (+ optional guard) |
| PR6 | Phase 5 public/auth |

Keep Blade method names / layout structure stable inside token PRs — **color tokens only**, no UI redesign piggybacks.

---

## 10. Reference — skill reminder

From `skill.md`:

- Keep the dominant color visually quiet.  
- Use the secondary color for hierarchy and structure.  
- Reserve the accent for things that deserve attention.  
- Prefer calm dominant/secondary in healthcare/therapy UI.  
- Apply consistently across the product — not a new palette per screen.

**Example mapping for panels**

```
60% → --*-surface / page background
30% → cards, quiet sidebar, borders, table headers
10% → primary buttons, active nav, links, sparse highlights
```

---

## 11. Physio panel — where to fix (page map)

**Yes — Physio is the worst offender.** Almost every Physio page hardcodes clinical blue `#1A6B9E` (or inherits it), while the documented Physio accent is `#4CAF93`. Fixing globals alone is necessary but **not enough**: page CSS re-hardcodes the wrong blue (~400+ literals across Physio CSS).

**How to read this section**

| Column | Meaning |
|--------|---------|
| **Fix type** | `Global` = wrong for every page until tokens change · `Page-local` = file still wrong after global remap · `Mixed` = both |
| **Route** | Under `/physio-dashboard/…` |
| **#1a6b9e density** | Approx hardcoded count in that CSS (signal only) |

### 11.1 Global chrome (affects every Physio page)

Clinical blue `#1A6B9E` is the locked Physio accent. Success is olive. The sidebar frame is a quiet surface.

| Surface | Files | What’s wrong | Sev |
|---------|-------|--------------|-----|
| ✅ Filament colors | `app/Providers/Filament/PhysioPanelProvider.php` (~47–50) | Primary `#1A6B9E`. Success `#639922` | Critical |
| ✅ Theme tokens | `public/css/filament/Physio/theme-tokens.css` | Accent is clinical blue. Sidebar is white. Assessment is slate. Light theme keeps Physio blue | Critical |
| ✅ Panel aliases | `public/css/filament/Physio/physio-panel.css` | `--physio-primary` is the accent. `--physio-success` is olive | Critical |
| ✅ Sidebar | `public/css/filament/Physio/laralcn-sidebar.css` | Quiet frame. Active item uses the soft blue chip | High |
| ✅ FOUC bootstrap | `resources/views/filament/physio/theme-bootstrap.blade.php` | First paint matches the quiet shell | High |
| ✅ Pattern A modals | `public/css/filament/form-modal.css` (`html:has(.fi-panel-physio)` ~33–44) | `--tm-brand: #1a6b9e` matches the locked accent | Critical |
| ✅ Loading / toasts | `loading.css`, `shared/filament-toast.css` | Physio primary stack = `#1a6b9e` | High |
| ✅ PCD shared | `public/css/filament/Physio/physio-pcd-components.css` | Accent is clinical blue. No leftover green or purple | High |
| ✅ Daily briefing | `daily-briefing.css` + mount on every page | `--briefing-primary` follows `--physio-primary` | Medium |
| ✅ Shared fallbacks | `breadcrumb.css`, notifications, nationality select | Missing-token fallback is clinical blue `#1A6B9E` | Medium |

**60-30-10 on the Physio shell:** page and sidebar are quiet. Accent sits on the active item, links, and the main button.

### 11.2 Page-by-page inventory

**Pass key (2026-10-09):** ✅ means the named Physio surface got the 60-30-10 pass: quiet `#F8FAFC`, clinical blue `#1A6B9E` as the in-page accent, olive for completed/positive status, red and amber left semantic. ⚠️ means that surface was not passed. This pass did **not** switch Physio to documented green `#4CAF93`.

| Priority | Page | Route | Blade (main) | CSS (main) | Problems | Fix type | Sev |
|---------:|------|-------|--------------|------------|----------|----------|-----|
| 1 | ✅ **Patients list** | `/patients` | `pages/patients.blade.php`, `partials/add-patient-modal.blade.php` | `Pages/patients.css` (~55×) | Passed under `.physio-patients-layout` | Page-local | Critical |
| 2 | ✅ **Case detail** | `/patients/case` | `patients/cases/detail.blade.php` + PCD islands | `Patient/patientCaseDetail.css` (~47×) + `physio-pcd-components.css` | Passed under `.pcd-case-page`, including the session body on this page | Mixed | Critical |
| 3 | ✅ **Appointments** | `/appointments` | `pages/appointments.blade.php` | `Pages/appointments.css` (~21×), `appointments-fullcalendar.css` | Calendar only, under `.appointments-page`. Chain is row 13 | Page-local | Critical |
| 4 | ✅ **Patient profile** | `/patients/profile` | `patients/profile.blade.php` | `Patient/patientDetails.css` (~37×), `patientCase.css` | Passed under `.pp-profile` | Page-local | Critical |
| 5 | ✅ **Templates library** | `/templates` | `pages/templates.blade.php` | `Pages/templates.css` | Accent fallback is clinical blue. Type chips are slate or soft blue | Page-local | Critical |
| 6 | ✅ **Template builder / SurveyJS** | `/templates/create` | `templates/edit-template.blade.php` | `Pages/surveyjs-physio.css`, `templates.css` | Builder accent is clinical blue. Shared template CSS no longer falls back to green | Page-local | Critical |
| 7 | ✅ **Session workspace** | on case / legacy `/patients/session` | `patients/livewire/*` session hosts | `Patient/patientSessionDetail.css` | Treatment and template sections use clinical blue, including off the case page | Page-local | High |
| 8 | ✅ **Exercises** | `/exercises` | `pages/exercises.blade.php` | `Pages/exercises.css` (~28×) | Library only, under `.exercises-library-page` | Page-local | High |
| 9 | ✅ **Exercise details** | `/exercises/details` | `pages/exercise-details.blade.php` | `Pages/exercise-details.css` (~12×) | Passed under `.exercise-details-page` | Page-local | High |
| 10 | ✅ **Dashboard** | `/` (`/physio-dashboard`) | `pages/dashboard.blade.php` | `Pages/dashboard.css` | Passed, including the Physio header | Mixed | High |
| 11 | ✅ **Medical history** | `/patients/medical-history` | `patients/folders/medical-history.blade.php` | `Patient/patientMedicalHistory.css` (~9×) | Bodies and `nav.mh-tabs` chips passed | Page-local | High |
| 12 | ✅ **Subjective info** | `/patients/subjective-info` | `patients/folders/subjective-info.blade.php` | `Patient/patientSubjectiveInfo.css` | Passed under `.si-page` | Page-local | High |
| 13 | ✅ **Patient appointments chain** | `/patients/appointments` | `patients/folders/appointments-chain.blade.php` | `Patient/patientAppointmentsChain.css` + appointments CSS | Type dots match the calendar: blue, deeper blue, amber, slate | Page-local | High |
| 14 | ✅ **Assigned templates** | case/session section | assigned-templates section blades | `Patient/assigned-templates.css` | Links use clinical blue. The section head is no longer indigo | Page-local | High |
| 15 | ✅ **Template fillout** | case/session modals | fill-template hosts | `Patient/template-fillout.css` (~12×) | Scale selection is a soft chip. SurveyJS builder is row 6 | Page-local | High |
| 16 | ✅ **Analytics** | `/analysis` | `pages/analysis.blade.php` | `Pages/analytics.css` | Volume is clinical blue; closed/completed are olive | Page-local | High |
| 17 | ✅ **My Income** | `/income-statement` | `pages/finance/income-statement.blade.php` | `Pages/income-statement.css` | Quiet cards; profit is olive. Donut slices stay categorical | Page-local | High |
| 18 | ✅ **Subscription** | `/subscription` | `pages/subscription.blade.php` | `Pages/subscription.css` | Soft billing chips; active/discount badges olive | Page-local | High |
| 19 | ✅ **Settings** | `/settings` | `pages/settings.blade.php` + Livewire tabs | `Pages/settings.css` (~12×) | Passed. WhatsApp message bubble in the reminder preview stays green on purpose | Page-local | High |
| 20 | ✅ **Notifications** | `/notifications` | `filament/shared/pages/notifications.blade.php` | `shared/notifications.css` (Physio block ~1432+) | Physio block only. Admin and Patient blocks untouched | Mixed | Medium |
| 21 | ✅ **Pain map** | case modal | `patients/partials/pain-map-modal.blade.php` | `Patient/painMap.css` + PCD pain vars | Active severity chip is soft blue. Marker dots stay semantic | Page-local | Medium |
| 22 | ✅ **Daily briefing** | every page mount | `daily-briefing-mount.blade.php` | `daily-briefing.css` | Primary follows the Physio accent token | Global local | Medium |
| 23 | ✅ **Mobile patient flow** | list/profile/folders/case | blades with `data-physio-patient-flow` | `Patient/mobile-flow.css` | Uses `var(--physio-primary)`, which is clinical blue | Global | Medium |
| 24 | ✅ **Case documents** | `/patients/case-documents` | `patients/cases/documents.blade.php` | inherits PCD / MH | Inherits the locked clinical-blue primaries | Inherits | Medium |
| 25 | ✅ **Responsive utils** | patient helpers | `patients/_responsive-utils.blade.php` | `Patient/responsive-utils.css` | `.bg-blue-600` follows `var(--physio-primary)` | Page-local | Medium |
| — | ✅ **Case agent brief** | case sheet | `patients/livewire/case-agent-brief-sheet.blade.php` | `Patient/case-agent-brief.css` | `--agent-brief-primary` moved from `#4caf93` to `#1a6b9e` | Page-local | Low |

### 11.3 Physio fix order (what you should do in the UI)

1. ⚠️ **Globals** (§11.1) — provider + `theme-tokens` + `physio-panel` + sidebar quieting + `form-modal` `--tm-brand` + loading/toasts.  
2. ✅ **Patients list** — densest hard blues, daily traffic.  
3. ✅ **Case detail + PCD** — clinical core, including the session body on that page.  
4. ✅ **Appointments** calendar. ⚠️ Patient appointments chain still open.  
5. ✅ **Patient profile, medical history, subjective info.** ⚠️ Appointments chain still open.  
6. ✅ **Template fillout.** ⚠️ Templates library and SurveyJS still open.  
7. ⚠️ **Session workspace** off the case page (indigo `#6366f1` still in `patientSessionDetail.css`).  
8. ✅ **Exercises / exercise details**.  
9. ✅ **Dashboard** and Physio header.  
10. ✅ **Analytics / Income / Subscription / Settings / Notifications**.  
11. ✅ Pain map and case brief. ⚠️ Briefing, `responsive-utils`, FOUC bootstrap, case documents, assigned templates, mobile flow.

### 11.4 Why “most of Physio” looks wrong

```
Wrong Filament primary (#1A6B9E)
  → --tl-panel-accent / --physio-primary / --tm-brand
  → page CSS re-declares the same blue as --*-primary
  → Blade Tailwind blue/emerald/violet on top
  → saturated blue sidebar eats 60-30-10 budget
```

Until steps 1–3 in §11.3 land, **every** Physio screen will keep failing the skill — even pages that only use `var(--physio-primary)`.

---

## 12. Changelog

| Date | Note |
|------|------|
| 2026-10-03 | Baseline audit + phase plan created from live CSS/providers against `skill.md` + stack brand table. |
| 2026-10-03 | Added §11 Physio page-by-page fix map (routes, Blade/CSS, severity, fix order). |
| 2026-10-09 | Marked the Physio page pass in §11. ✅ = 60-30-10 landed with in-page clinical blue `#1A6B9E` and olive status. ⚠️ = not passed. |
| 2026-10-11 | Locked the live Physio theme as the brand: Physio `#1A6B9E`, Patient `#0EA5E9`, success olive `#639922`. Quieted both sidebars. Public and login accent follows clinical blue. |
| 2026-10-11 | Cleared the leftover green, purple, and Tailwind accents on templates, sessions, appointments, the patient profile, and Admin. |
