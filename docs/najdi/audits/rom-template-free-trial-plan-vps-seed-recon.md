# Recon: Seed Default ROM Template + Free Trial Plan to VPS

**Date:** 2026-08-21
**Phase:** 1 — read-only recon. No seeders, migrations, INSERTs, or UPDATEs were run locally or on VPS.
**Status:** STOP GATE. Awaiting explicit approval before Phase 2.

Related prior recon (product design of the trial flag, already implemented in code): `docs/najdi/audits/free-trial-plan-recon-2026-08-15.md`. This document is the production-seed safety check, not a re-design of that feature.

---

## Executive summary

| Item | Local | VPS (what we could prove without DB SSH) | Seeder safe to run as-is on VPS? |
|---|---|---|---|
| **ROM & Strength Assessment** | One global `templates` row (`type=system`, `user_id=null`). Visible to every therapist at query time. | **Could not query the `templates` table.** Workspace SSH keys are not authorized on the VPS. | **Yes, with caveats.** `PhysicalExamTemplateSeeder` is idempotent by `(name, type)`. It also upserts Pain Assessment and Inspection & Palpation in the same run. |
| **Free Trial plan** | Present. `$0`, 3 days, `is_free_trial=true`, **Starter-tier features** (not top-tier). | **Not a public plan card.** Homepage shows only `starter` (id 1, $15) and `epic` (id 2, $30) plus a hardcoded Custom card. Admin screenshot (no Free Trial in the dropdown) is consistent with **no active Free Trial row**. | **No. Do not run `SubscriptionPlanSeeder` on VPS.** Match key is `name`. VPS’s $30 plan is named `Epic` (HTML source: `epic`), not `Basic`. A full seeder run would insert a new `Basic` row and could also insert a case-mismatched `Starter` beside existing `starter`. |

Visibility logic for Free Trial **already exists in code** (`is_free_trial`). It does **not** need to be built from scratch. What is missing on VPS is the **row** (and possibly the `is_free_trial` column, which deploy never migrates automatically).

The current Free Trial seeder does **not** match this task’s “all features unlocked = top-tier” requirement. That is a small seeder change, not a VPS data rewrite, and must happen **before** any production insert.

---

## VPS access (this Phase 1 run)

Production host: `theralink.cloud` → `186.240.156.156`.

Attempted, read-only:

```text
ssh -o BatchMode=yes -o ConnectTimeout=8 \
  -i ~/.ssh/id_ed25519 root@186.240.156.156
```

Result: host reachable, **`Permission denied (publickey,password)`**. Same denial for `ubuntu@` / `admin@` and for `~/.ssh/github_repo_deploy_key`. GitHub Actions secrets (`VPS_HOST` / `VPS_USER` / `VPS_SSH_KEY`) are not readable from this workspace.

What we **could** observe without SSH:

- Public homepage HTML at `https://theralink.cloud/home` (live plan cards).
- Local Docker `app` database (read-only tinker).
- Repo seeders, migrations, visibility code, and `.github/workflows/deploy.yml`.

**Templates table on VPS was not queried.** Plan catalog on VPS was inferred from the public homepage + the admin dropdown screenshot in the prompt, not from `SELECT` on `subscription_plans`.

Exact read-only queries to run on VPS (Najdi SSH) are in **§C.4**. Do not run them as writes.

---

## A. ROM & Strength Assessment template

### A.1 Where it is defined

Canonical seeder:

- `database/seeders/PhysicalExamTemplateSeeder.php`
- Support constant: `App\Domains\Templates\Support\PhysicalExamSystemTemplates::ROM_STRENGTH_NAME` = `'ROM & Strength Assessment'`

This is **not** an admin-UI-created template in local data. It is a code-defined **system** fixture. Grid field type (`TemplateFieldType::Grid`) is intentionally **not creatable** in admin/physio builders (`TemplateFieldType::creatable()` excludes `grid`). The ROM grids can only appear via this seeder (or a manual DB insert).

Related but **different** seeder:

- `database/seeders/DemoLibrarySeeder.php` seeds demo system templates named `Case Assessment` and `Session Progress Note`. It does **not** seed ROM. It is reached from `DemoDataSeeder`, not from a production-safe path. It also **returns early** if any `type=system` row already exists, so it cannot create ROM once PhysicalExamTemplateSeeder has run.

### A.2 How “available to all therapists” is implemented

**One global row. Not duplicated per therapist.**

Seeder writes:

- `type` = `system`
- `user_id` = `null`
- `is_default` = `true`
- `is_active` = `true`
- `applies_to_case` = `true`
- `applies_to_session` = `false`

Therapist visibility is query-time, in `TemplateRepository::listVisibleToTherapist()`:

- **System** templates: `type = system` AND `is_active = true` (no `user_id` / `therapist_id` filter).
- **Custom** templates: `type = custom` AND `user_id = $therapistId`.

Same rule in `findVisibleToTherapistWithFields()` (preview / fill).

Physio Templates list labels system rows as **“Shared template”** (`TemplatesList::templateOwnerLabel()`), not the PRD phrase “static templates”. PRD §4.4 “Static Templates — created by the admin, available to all therapists…” maps to `type=system` in this codebase. There is **no `discipline` column** on `templates`. A seeded system row is visible to **every** therapist, including ones created before or after the seed.

Admin-created “static” templates via Admin → Templates set `user_id` to the **admin user id** (not null) when `owner_type=admin`, but visibility still keys off `type=system`, not `user_id`. The seeder’s `user_id=null` is cleaner ownership metadata; it is not what makes the row global.

**Implication:** seeding the system row **once** is sufficient. Existing production therapists do not need a backfill copy.

### A.3 Wiring into `DatabaseSeeder`

```29:31:database/seeders/DatabaseSeeder.php
        $this->call(SubscriptionPlanSeeder::class);
        $this->call(AddonCatalogSeeder::class);
        $this->call(PhysicalExamTemplateSeeder::class);
```

- Called **unconditionally**. No `env()` / `app()->environment()` skip.
- First appeared in commit `e11b5260` (2026-07-30), with the seeder itself.

That does **not** mean it ran on VPS. `.github/workflows/deploy.yml` never runs `db:seed` (see §C).

### A.4 Idempotency

**Idempotent at application level. Safe against duplicate ROM rows when re-run, provided a matching `(name, type)` row already exists.**

Match key (no DB unique on this pair):

```php
Template::query()->updateOrCreate(
    ['name' => $name, 'type' => TemplateType::System->value],
    [ /* user_id null, desc, is_default, applies_to_*, is_active */ ],
);
```

Fields:

```php
TemplateField::query()->updateOrCreate(
    ['template_id' => $template->id, 'field_key' => $attributes['field_key']],
    $attributes,
);
```

DB constraints:

| Table | Unique | Consequence |
|---|---|---|
| `templates` | PK only. **No unique on `name` or `(name, type)`.** | Idempotency is Eloquent `updateOrCreate` (first match), not a unique index. Two system rows with the same name could theoretically exist if created outside this seeder; the seeder would update the first match only. |
| `template_fields` | `(template_id, field_key)` | Field upsert cannot duplicate `range_of_motion` / `muscle_strength` on the same template. |

Covered by `tests/Unit/Domains/Templates/Seeders/PhysicalExamTemplateSeederTest.php` (“re-running the seeder does not duplicate templates or fields”).

**Not deleted on re-run:** extra fields that exist on VPS under that template but are not in the seeder stay. Extra system templates with other names stay.

**Would be updated on re-run:** matching system templates’ `desc`, flags, and matching `field_key` rows (including `option_json` grid definitions).

### A.5 Exact seeded ROM structure (local, current)

Local Docker query (2026-08-21), one row:

| Column | Value |
|---|---|
| `id` | 1 |
| `user_id` | `null` |
| `name` | `ROM & Strength Assessment` |
| `desc` | `Range of motion and muscle strength, recorded left/right per joint and muscle group.` |
| `is_default` | true |
| `type` | `system` |
| `applies_to_case` | true |
| `applies_to_session` | false |
| `is_active` | true |

Fields (2):

1. **Range of Motion** — `field_key=range_of_motion`, `type=grid`, not required, `order_indx=1`
   - rows: neck, shoulder, elbow, wrist, hip, knee, ankle
   - columns: left, right
   - input: number, min 0, max 360, suffix `°`
2. **Muscle Strength** — `field_key=muscle_strength`, `type=grid`, not required, `order_indx=2`
   - rows: deltoid, bicep, tricep, hamstring, quadricep, gastroc, abd
   - columns: left, right
   - input: number, min 0, max 5, suffix `/5`

The same seeder also upserts:

- `Pain Assessment` (case + session, 5 fields)
- `Inspection & Palpation` (case only, 2 fields)

There is no scoped “ROM-only” artisan class today.

### A.6 What exists on VPS

**Not directly queried** (SSH key denied).

Cannot confirm from the public site: templates are behind physio auth.

What Phase 2 must `SELECT` before seeding is in §C.4. Three possible outcomes:

1. **Missing** — insert via seeder is additive; existing therapist data untouched.
2. **Present, same name+type+fields** — seeder is a no-op besides `updated_at`.
3. **Present, same name+type, different fields/desc** — seeder **would overwrite** those field definitions. Stop and compare before running if an admin customized that system template on VPS.

---

## B. Free Trial plan

### B.1 Where plans are defined and seeded

- Table: `subscription_plans` (unique on `name`; **no slug column**).
- Seeder: `database/seeders/SubscriptionPlanSeeder.php`
- Wired into `DatabaseSeeder` unconditionally (same as ROM). Comment on the class says “local/demo environments” but there is **no environment guard**.
- Free Trial row was added in commit `a86a7af2` (2026-08-15).

Match key:

```php
SubscriptionPlan::query()->updateOrCreate(
    ['name' => $plan['name']],
    $plan,
);
```

`name` is unique (`subscription_plans_name_unique`). Re-running against a DB that already has those exact names updates in place and does not duplicate. Re-running against a DB whose names **differ** (Epic vs Basic, or `starter` vs `Starter`) **inserts new rows**.

### B.2 Exact local Free Trial attributes

Local Docker (2026-08-21):

| Column | Free Trial (local id 1) | Starter (local id 2) | Basic (local id 3, local top tier) |
|---|---|---|---|
| `name` | `Free Trial` | `Starter` | `Basic` |
| `price` | `0.00` | `15.00` | `30.00` |
| `max_patients` | 50 | 50 | 150 |
| `max_storage_mb` | 1024 | 1024 | 3072 |
| `desc` | `3-day free demo access — admin-assigned only` | Starter copy | Basic copy |
| `is_active` | true | true | true |
| `has_1_month` | **false** | true | true |
| `has_12_month` | **false** | true | true |
| `duration_days` | **3** | null | null |
| `is_free_trial` | **true** | false | false |
| `features` | **`starterFeatures()`** | `starterFeatures()` | `basicFeatures()` |

Admin Add Therapist label is hardcoded as `"$x / mo"` for every plan (`AddTherapist.blade.php`). That is why local UI shows `Free Trial — $0/mo` even though the plan is **3 days, not monthly**. Duration options for this plan are `d:3` only (`duration_days`), not 1/12 months.

### B.3 Visibility flags — already implemented

Controlling flag: **`subscription_plans.is_free_trial`** (migration `2026_08_15_000001_add_is_free_trial_to_subscription_plans_table.php`, default `false`).

There is no `is_public` / `visible_on_pricing_page` / `admin_only` column. `is_active` must stay **true** so admin can assign it.

| Surface | How Free Trial is treated | Verdict |
|---|---|---|
| Public marketing homepage `/home` | `HomeController` → `SubscriptionPlanPreviewService::buildPreviewPayload(activeOnly: true)` → **rejects `is_free_trial`**. | Hidden. Test: `tests/Feature/Public/HomepageTest.php` |
| Physio Billing/Subscription `/physio-dashboard/subscription` | Same preview service with `excludeZeroPrice: true` **and** `is_free_trial` reject. | Hidden. Test: `tests/Feature/Filament/Physio/SubscriptionPageTest.php` |
| Therapist self-checkout (POST) | `TherapistSelfSubscriptionService` rejects `price <= 0` (“not available for self-service checkout”). Does **not** also check `is_free_trial`, but price 0 is sufficient today. | Blocked |
| Therapist self-signup | No public therapist registration path. Admins create therapists. | N/A |
| Admin Add therapist dropdown | `SubscriptionPlan::query()->where('is_active', true)` — **no** `is_free_trial` filter. | Shown |
| Admin therapist-details assign plan | Same active-plan query. | Shown |
| Admin Subscription Plans CRUD list | Shows Free Trial. CRUD DTOs **omit** `is_free_trial`, so admin edit cannot flip the flag. | Shown; flag preserved |

Hero CTA copy **“Start free trial”** on the public homepage is a link to `/contact`, not a purchasable plan card. That string is independent of the plan row.

`listActiveForPublicDisplay()` / `listPubliclyAvailablePlans()` do **not** filter `is_free_trial`. Grep shows **no UI caller** today; homepage/physio storefronts use the preview service. Residual risk only if a future caller switches to that repository method.

**Phase 2 does not need new visibility code** if the inserted row has `is_free_trial=true`, `price=0`, `is_active=true`. Confirm the `is_free_trial` **column** exists on VPS before insert (deploy never auto-migrates).

### B.4 What “all features” means

`quota_limits` is **not** the plan feature catalog. It is a per-therapist supplemental-grant ledger (`therapist_id`, `number`, `type`, `note`). Plan entitlements live on `subscription_plans`:

1. **Feature JSON** (`features` column), catalog in `SubscriptionPlanFeatureCatalog`:
   - **Starter:** `automation_enabled=false`, `analytics_exports_enabled=false`, 5 analytics metrics.
   - **Basic (local top tier):** `automation_enabled=true`, `analytics_exports_enabled=true`, **all 9** analytics metrics (`basicFeatures()`).
2. **Numeric caps** on the plan row: `max_patients`, `max_storage_mb`.

**Gap vs this task:** seeded Free Trial currently copies **Starter** features and **Starter** caps, not Basic/Epic. Tests never assert Free Trial’s feature JSON. Meeting “all features unlocked (same as the top-tier plan)” requires a **seeder code change** before VPS insert:

- Set `'features' => SubscriptionPlanFeatureCatalog::basicFeatures()`.
- Decide whether caps should stay 50 / 1024 (Starter-sized trial) or jump to 150 / 3072 (Basic/Epic-sized). This prompt says “features,” not “quotas”; flag for Najdi. Default recommendation: copy **feature JSON** from top tier; leave caps at current 50/1024 unless product wants a full-quota trial.

The features backfill migration (`2026_07_23_000001`) only updates rows named **exactly** `Starter` and `Basic`. A VPS row named `Epic` would **not** have been backfilled by that migration. Epic’s `features` on VPS may be null even if Starter’s are set. That does not block inserting Free Trial; it matters if Phase 2 copies “whatever the $30 plan has” from VPS rather than from `basicFeatures()`.

### B.5 Idempotency of `SubscriptionPlanSeeder`

Against **local** names (`Free Trial`, `Starter`, `Basic`): **idempotent** (`updateOrCreate` by `name`).

Against **VPS** names (`starter`/`Starter` + `Epic`, no Free Trial): **unsafe to run as-is.**

| Seeder name | VPS likely match | Effect of `updateOrCreate` |
|---|---|---|
| `Free Trial` | none | Insert (desired), **if** `is_free_trial` column exists |
| `Starter` | maybe `Starter`, or **no match** if DB is `starter` (Postgres unique is case-sensitive) | Update Starter in place **or insert a second paid Starter** |
| `Basic` | **no match** (`Epic` / `epic`) | **Insert a new $30 plan named Basic** beside Epic |

Updating Starter in place would also refresh `desc`, `features`, flags, and `updated_at` even when the row already exists. Not a delete, but it **is** a mutation of an existing production catalog row.

### B.6 Local vs VPS naming / pricing

Local admin dropdown (from DB + `ucfirst`): `Basic — $30/mo`, `Free Trial — $0/mo`, `Starter — $15/mo`.

VPS admin screenshot (prompt): `Epic — $30/mo`, `Starter — $15/mo`. No Free Trial.

Live public homepage HTML (2026-08-21), **source** names (not CSS):

| `data-plan-id` | `name` in HTML | Monthly price |
|---|---|---|
| 1 | `starter` | $15 |
| 2 | `epic` | $30 |

Third card `Custom` is a **hardcoded clinic contact card** (`tl-public-plans__card--custom`), not a `subscription_plans` row (no `data-plan-id`).

`ucfirst('epic')` → `Epic`, which matches the admin screenshot. Public CSS may uppercase the visual; the HTML/aria-label still used lowercase.

**Conclusion:** VPS `Epic` is **not** the same named row as local `Basic`. Same price and likely the same commercial tier, renamed in production (or created by admin CRUD). IDs are not comparable across databases (local Free Trial is id 1; VPS Starter is id 1). The seeder **cannot** treat them as one row. Blindly running `SubscriptionPlanSeeder` would **not** rename Epic → Basic; it would add Basic.

Recommended identity for Phase 2: treat VPS `Epic` (id 2, $30) as the production top-tier **peer** of local `Basic`. Do not rename it as part of seeding Free Trial.

### B.7 What exists on VPS (plans)

Direct table dump: **not obtained** (SSH denied).

Indirect, high confidence:

- At least two **active** paid plans, public ids 1 (`starter`, $15) and 2 (`epic`, $30).
- No public plan card named Free Trial.
- Admin dropdown (prompt screenshot) also lacks Free Trial → not present **or** present but `is_active=false`. An inactive trial would also be absent from Add Therapist. Either way it is not selectable today.
- Homepage working with current code does **not** prove the `is_free_trial` column exists. Preview service casts missing attributes to false; `SELECT *` without the column still loads plans. A seeder write that sets `is_free_trial` **would fail** if the column is missing.

---

## C. General seeding safety

### C.1 How production is seeded today

`.github/workflows/deploy.yml` after `git reset --hard origin/main`:

- build / up `--force-recreate` for `app queue scheduler nginx`
- `php artisan config:clear`
- `php artisan view:clear`

**No `migrate --force`. No `db:seed`.** Same CI/CD gap documented in `docs/najdi/audits/recon-deploy-pipeline-migrations-2026-08-12.md` and used for prior manual seeds (e.g. transaction categories).

Any VPS seed must be a **manual SSH** `docker compose … exec app` command, scoped `--class=…`, never a full `db:seed`.

Full `DatabaseSeeder` would also create demo accounts (`admin@example.com`, `physio@example.com`, patients) and demo clinical data. **Forbidden on VPS.**

### C.2 Proposed commands (do not run in Phase 1)

ROM (seeder is already idempotent; upserts **three** physical-exam system templates):

```bash
docker compose --env-file .env.production \
  -f docker-compose.prod.yml -f docker-compose.traefik.yml \
  exec -T app php artisan db:seed --class=PhysicalExamTemplateSeeder --force
```

Free Trial: **do not** run

```bash
php artisan db:seed --class=SubscriptionPlanSeeder --force
```

That class is the unsafe one on VPS.

### C.3 What would make Free Trial insert safe

Minimal code change (Phase 2, after approval — **not done now**):

1. Confirm VPS schema: `is_free_trial` (and `features`, `duration_days`) exist. If `is_free_trial` is missing, run **only** `2026_08_15_000001_add_is_free_trial_to_subscription_plans_table` (or `php artisan migrate --force` if Najdi accepts running all pending migrations — that is a wider decision).
2. Change Free Trial `'features'` from `starterFeatures()` to `basicFeatures()` if “all features = top tier” is confirmed.
3. Add a **narrow** seeder (e.g. `FreeTrialPlanSeeder`) that `firstOrCreate` / `updateOrCreate` **only** `['name' => 'Free Trial']`, and does not mention Starter/Basic/Epic. Alternatively a one-shot tinker `firstOrCreate` with the same payload.
4. Do not rename Epic. Do not upsert Starter/Basic.

`PhysicalExamTemplateSeeder` does **not** need an idempotency wrap; it already uses `updateOrCreate`.

### C.4 Read-only VPS queries for the operator (Phase 1 leftover)

Run inside `app` on VPS. Selects only.

```bash
docker compose --env-file .env.production \
  -f docker-compose.prod.yml -f docker-compose.traefik.yml \
  exec -T app php artisan tinker --execute="
echo 'has_is_free_trial=' . (\Illuminate\Support\Facades\Schema::hasColumn('subscription_plans', 'is_free_trial') ? 'yes' : 'no') . PHP_EOL;
echo 'has_features=' . (\Illuminate\Support\Facades\Schema::hasColumn('subscription_plans', 'features') ? 'yes' : 'no') . PHP_EOL;
foreach (\Illuminate\Support\Facades\DB::table('subscription_plans')->orderBy('id')->get() as \$p) {
    echo json_encode(\$p) . PHP_EOL;
}
echo '---TEMPLATES---' . PHP_EOL;
foreach (\Illuminate\Support\Facades\DB::table('templates')->orderBy('id')->get(['id','user_id','name','type','is_default','is_active','applies_to_case','applies_to_session','desc']) as \$t) {
    echo json_encode(\$t) . PHP_EOL;
}
echo '---ROM_FIELDS---' . PHP_EOL;
\$romIds = \Illuminate\Support\Facades\DB::table('templates')->where('name', 'ROM & Strength Assessment')->pluck('id');
foreach (\Illuminate\Support\Facades\DB::table('template_fields')->whereIn('template_id', \$romIds)->orderBy('order_indx')->get(['id','template_id','label','field_key','type','option_json','order_indx']) as \$f) {
    echo json_encode(\$f) . PHP_EOL;
}
"
```

---

## STOP GATE — findings checklist

### Seeders

| Seeder | Idempotent as-is? | Match key | Safe on VPS as-is? |
|---|---|---|---|
| `PhysicalExamTemplateSeeder` | Yes (`updateOrCreate`) | `templates.name` + `type=system`; fields: `template_id` + `field_key` | **Yes**, if Najdi accepts upserting Pain + Inspection too, and accepts overwriting a same-named system ROM if one already exists with different grids |
| `SubscriptionPlanSeeder` | Yes **only** when names already match exactly (case-sensitive) | `subscription_plans.name` (unique) | **No** — would insert `Basic` beside `Epic`, may duplicate `Starter` vs `starter`, and would mutate Starter if names match |

### VPS current state

| Item | Evidence | Result |
|---|---|---|
| ROM template | No DB access | **Unknown.** Must SELECT before seed. |
| Free Trial row | Public cards ids 1–2 only; admin dropdown screenshot has no Free Trial | **Absent as an active selectable plan.** Inactive-but-present is still possible until SELECT. |
| $30 plan identity | Public id 2 name `epic`; local $30 plan is `Basic` id 3 | **Different name, not the local Basic row.** Do not upsert Basic onto VPS. |

### Free Trial visibility

Already implemented via `is_free_trial` (preview hide) + `price <= 0` (self-checkout reject) + admin active-plan queries (show). **No new hide/show logic required** for a correctly flagged row. Confirm the column exists on VPS before insert.

Current seeder feature set is **Starter, not top-tier.** That is a product mismatch with this prompt; fix in seeder code before insert.

### Proposed Phase 2 (not executed)

1. Najdi runs the §C.4 read-only tinker on VPS and pastes results.
2. If `is_free_trial` column missing: migrate that column (or pending migrations, if explicitly approved). **Do not** `db:seed` yet.
3. ROM: if missing or incomplete, run **only** `PhysicalExamTemplateSeeder` (`--force`). One global system row; all existing therapists see it immediately. No per-therapist backfill.
4. Free Trial: **do not** run `SubscriptionPlanSeeder`. After a small seeder (or tinker) that inserts **only** `Free Trial` with `is_free_trial=true`, `price=0`, `duration_days=3`, `has_1_month/has_12_month=false`, and `basicFeatures()` if approved — then run that scoped class.
5. Do not rename `Epic`. Do not touch existing therapist/patient rows, `quota_limits`, or subscriptions.

**No existing production operational data (therapists, patients, cases, payments) is rewritten by either scoped seed.** Risk is limited to: (a) catalog upsert of the three physical-exam system templates, (b) inserting one new plan row, (c) accidentally inserting/updating Starter/Basic if the wrong seeder is used.

Wait for explicit approval before Phase 2.
