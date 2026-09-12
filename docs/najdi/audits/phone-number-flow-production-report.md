# Phone Number Flow — Phase A Production-Safe Data Report

**Date:** 2026-09-12  
**Phase:** A (read-only — no schema changes, no application code changes)  
**Status:** **BLOCKED — awaiting production dry-run output from Najdi**  
**Depends on:** Approved decisions (canonical E.164 on `users.phone`, public contact normalized on save, location/Whish exempt, Lebanese display `xx xxx xxx`).

---

## 1. Executive summary

| Step | Requirement | Result in this environment |
|------|-------------|----------------------------|
| A.1 | `theralink:backfill-phone-normalized` dry-run on **production** | **Not run on production.** Fly CLI has no auth token (`flyctl auth login` required). No production DB tunnel or snapshot mounted in this workspace. |
| A.2 | Collision / ambiguous / rewrite lists from **production** | **Empty pending production run.** See §5 for Najdi runbook + analysis script. |
| A.3 | WhatsApp gate regression simulation on **production** phones | **Not run on production.** Local Docker simulation in §6 (appendix only). |
| A.4 | Document written | This file. |

**Stop gate:** Phase B must **not** start until Najdi reviews **production** §2–§4 lists (after running §5) and returns explicit resolution decisions for every flagged row.

**Safety (Phase A):** This pass only **read** the local Docker database and documented commands. No `users.phone` values were updated, nulled, or deleted.

---

## 2. `phone_normalized` collision groups (production)

*(Populate after §5.1–5.2 on production.)*

| Comparable key | Users in group | Resolution (Najdi — fill in) |
|----------------|----------------|------------------------------|
| — | *No production data in this report yet* | — |

**Expected command output to paste here:** lines beginning with `Comparable collision groups` from `theralink:backfill-phone-normalized`, plus the per-group detail (user id + masked phone from command). For manual review, also paste JSON `collisions` from §5.3 script (includes id, role, name, raw phone).

---

## 3. Ambiguous / non-classifiable numbers (production)

Rows where the **current** `PhoneE164Normalizer` cannot produce a confident comparable or canonical E.164 without human judgment. These must **stay stored as-is** until Najdi decides.

*(Populate after §5.3 on production.)*

| User id | Role | Name | Raw `users.phone` | Reason | Resolution |
|---------|------|------|-------------------|--------|------------|
| — | *Pending production script output* | | | | |

**Local appendix only (NOT production):** 0 ambiguous rows on Docker dev DB (55 users with phone). See §6.

---

## 4. Canonical E.164 rewrite candidates (production)

Side-by-side review list only — **nothing applied in Phase A.**

**Rewrite rule used in simulation (approved direction):**

- Target storage: compact **E.164** (`+` + country code + NSN), Lebanon via `PhoneNumberRules::stripLebanonTrunkZero()` after valid Lebanon E.164 is formed.
- A row appears here when **proposed E.164** ≠ current stored value (whitespace-normalized).
- Rows with `ambiguous: true` in the script must not be bulk-rewritten without manual decision.

*(Populate after §5.3 on production.)*

| User id | Role | Name | Current stored | Proposed E.164 | Script reason | Apply? (Najdi) |
|---------|------|------|----------------|----------------|---------------|----------------|
| — | *Pending production script output* | | | | | |

---

## 5. WhatsApp unified gate — regression risk (production)

### 5.1 Gate definition (simulation = Phase B target)

Aligned with today’s **appointment reminder** path (`AppointmentReminderRecipientResolver::validPhone`):

1. `PhoneE164Normalizer::formatOrBlank($storedPhone)` → `$normalized`
2. Pass iff `$normalized !== null` **and** `preg_match('/^\+[1-9]\d{6,14}$/', $normalized) === 1`

**Current loose path (six send sites):** `trim($phone) !== ''` only (`NotificationDispatcher`, password OTP, lockout, login-ready, therapist activation, subscription expiry).

**Regression row:** loose pass **and** strict fail → person at risk if the unified gate ships without prior data fix or gate exception.

Guardian **activation fallback** phones: all distinct `guardian_user_id` on active `guardian_patients` links, same strict vs loose check on `users.phone`.

*(Populate production table after §5.3.)*

| User id | Role | Name | Context | Stored phone | `formatOrBlank` | Strict gate | Loose gate | Resolution |
|---------|------|------|---------|--------------|-----------------|-------------|------------|------------|
| — | *Pending production script output* | | | | | | | |

### 5.2 Production runbook (Najdi)

**Prerequisites**

- Fly access: `flyctl auth login`
- App name: **`thera-link`** (per project audits; confirm with `fly apps list` if renamed)
- SSH/console on a machine/container running **PHP 8.4+** app code matching this branch

**Step 1 — Backfill dry-run (comparable collisions + normalization failures)**

Default is dry-run (no `--write`):

```bash
fly ssh console -a thera-link
cd /var/www/html   # adjust if deploy path differs
php artisan theralink:backfill-phone-normalized
```

Copy full stdout into §2 (collision groups + normalization failure section). Mask phones in any external share if needed; keep full values in Najdi-only copy for resolution.

**Optional — export collision detail as JSON from Postgres (read-only):**

```sql
-- Run via fly postgres connect or approved read-only client — do not mutate.
SELECT id, role, first_name, last_name, phone, phone_normalized
FROM users
WHERE phone IS NOT NULL AND btrim(phone) <> ''
ORDER BY id;
```

**Step 2 — Full Phase A analysis script (collisions, ambiguous, rewrites, gate regressions)**

On the **production app container**, create a temporary file (example `/tmp/phone-phase-a-analysis.php`) with the contents of **Appendix A** below, then:

```bash
php /tmp/phone-phase-a-analysis.php > /tmp/phone-phase-a-report.json
```

Transfer `phone-phase-a-report.json` securely to Najdi, then transcribe into §2–§5 tables (or attach JSON to this doc in your internal store).

**Step 3 — Return to implementer**

Paste or attach:

1. Artisan dry-run stdout  
2. `phone-phase-a-report.json`  
3. Explicit resolution per flagged user id (collisions, ambiguous, rewrites, gate regressions)

**Phase B remains blocked until step 3 is complete.**

### 5.3 Alternative: Docker production snapshot

If Najdi imports a **sanitized production dump** into local Docker (read-only volume):

```bash
docker compose -f docker-compose.yml -f docker-compose.local.yml exec -T app \
  php artisan theralink:backfill-phone-normalized

docker compose -f docker-compose.yml -f docker-compose.local.yml exec -T app \
  php /var/www/html/docs/najdi/audits/scripts/phone-phase-a-analysis.php
```

*(Script path optional — Najdi may use Appendix A inline on `/tmp` only; no repo commit required for Phase A.)*

---

## 6. Appendix — LOCAL Docker dev data (NOT PRODUCTION)

**Do not use for Phase B/C go/no-go.** Included only to validate runbook and show output shape.

| Metric | Local Docker (`APP_ENV=local`, DB `therapist@postgres.`) |
|--------|--------------------------------------------------------|
| Users with non-empty `phone` | 55 |
| `theralink:backfill-phone-normalized` dry-run | Would update: **52**; Already correct: **3**; Normalization failures: **0**; Skipped empty: **0**; **Collision groups: 0** |
| Users with `phone_normalized` NULL but phone set | 52 (dev DB largely never backfilled) |
| Raw shape (regex bucket) | 55 × `+961` + digits (includes one malformed) |

### 6.1 Local collision groups

None.

### 6.2 Local ambiguous rows

None (script reported 0).

### 6.3 Local rewrite candidates (review only)

| User id | Role | Name | Current stored | Proposed E.164 | Reason |
|---------|------|------|----------------|----------------|--------|
| 2 | admin | Operations Admin | `+96109896482` | `+9619896482` | Lebanese E.164 with erroneous trunk digit in NSN (`098…` → strip to valid `+9619896482`) |

*Note:* `PhoneNumberRules::isValid()` returns **true** for this stored value today; strict WhatsApp gate still **fails** because `formatOrBlank` yields `09896482` (8-digit local), not `+…` E.164.

### 6.4 Local WhatsApp gate regressions (loose pass, strict fail)

| User id | Role | Name | Context | Stored phone | `formatOrBlank` | `PhoneNumberRules::isValid` |
|---------|------|------|---------|--------------|-----------------|----------------------------|
| 2 | admin | Operations Admin | user.phone (activation/OTP/etc.) | `+96109896482` | `09896482` | true |

Guardian fallback phones: **0** active guardian links with non-empty phone in local DB.

### 6.5 Interpretation for production

Production may contain:

- Legacy 7/8-digit **local** `users.phone` (supported in code; recon backfill command exists)
- Unbackfilled `phone_normalized` (collision detection still works via comparable in dry-run)
- Malformed `+9610…` values similar to local user **2** — high priority on gate regression list

---

## Appendix A — Phase A analysis script (read-only)

Save as `/tmp/phone-phase-a-analysis.php` on the target environment. **Does not write to the database.**

```php
<?php

declare(strict_types=1);

require '/var/www/html/vendor/autoload.php';

$app = require_once '/var/www/html/bootstrap/app.php';

$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Support\PhoneE164Normalizer;
use App\Domains\Patients\Support\PhoneNumberRules;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\UserPhoneNormalized;

$normalizer = app(PhoneE164Normalizer::class);

function looseWhatsAppPass(?string $phone): bool
{
    return trim((string) ($phone ?? '')) !== '';
}

function strictGatePass(PhoneE164Normalizer $n, ?string $phone): bool
{
    $normalized = $n->formatOrBlank($phone);

    if ($normalized === null) {
        return false;
    }

    return preg_match('/^\+[1-9]\d{6,14}$/', $normalized) === 1;
}

/**
 * @return array{proposed: ?string, ambiguous: bool, reason: string}
 */
function proposeCanonicalE164(PhoneE164Normalizer $n, string $raw): array
{
    $trimmed = trim($raw);
    if ($trimmed === '') {
        return ['proposed' => null, 'ambiguous' => false, 'reason' => 'empty'];
    }

    $formatted = $n->formatOrBlank($trimmed);
    if ($formatted === null) {
        return ['proposed' => null, 'ambiguous' => true, 'reason' => 'formatOrBlank returned null'];
    }

    if (preg_match('/^\d{7,8}$/', $formatted) === 1) {
        $local = strlen($formatted) === 7 ? '0' . $formatted : $formatted;
        $proposed = '+961' . ltrim($local, '0');
        if (PhoneNumberRules::isLebanonE164($proposed) && PhoneNumberRules::isValid($proposed)) {
            return [
                'proposed' => PhoneNumberRules::stripLebanonTrunkZero($proposed),
                'ambiguous' => false,
                'reason' => 'lebanese_local_to_e164',
            ];
        }

        return [
            'proposed' => $proposed,
            'ambiguous' => true,
            'reason' => '8-digit local but invalid lebanon e164 after conversion',
        ];
    }

    if (str_starts_with($formatted, '+')) {
        $proposed = PhoneNumberRules::isLebanonE164($formatted)
            ? PhoneNumberRules::stripLebanonTrunkZero($formatted)
            : '+' . preg_replace('/\D+/', '', $formatted);
        $ambiguous = preg_match(PhoneNumberRules::E164_PATTERN, $proposed) !== 1;

        return [
            'proposed' => $proposed,
            'ambiguous' => $ambiguous,
            'reason' => $ambiguous ? 'international shape fails E164_PATTERN' : 'already_e164_or_intl',
        ];
    }

    return ['proposed' => null, 'ambiguous' => true, 'reason' => 'unclassified stored shape: ' . $formatted];
}

/** @return array<string, mixed> */
function userRow(User $u): array
{
    return [
        'id' => (int) $u->id,
        'role' => $u->role?->value ?? (string) $u->role,
        'name' => trim(($u->first_name ?? '') . ' ' . ($u->last_name ?? '')),
        'phone' => (string) $u->phone,
        'phone_normalized' => $u->phone_normalized,
    ];
}

$users = User::query()
    ->withTrashed()
    ->whereNotNull('phone')
    ->where('phone', '!=', '')
    ->orderBy('id')
    ->get();

/** @var array<string, list<array<string, mixed>>> $collisionGroups */
$collisionGroups = [];
$normalizationFailures = [];
$ambiguousRows = [];
$rewriteCandidates = [];
$gateRegressions = [];

foreach ($users as $user) {
    $raw = trim((string) $user->phone);
    if ($raw === '') {
        continue;
    }

    $target = UserPhoneNormalized::fromRawPhone($raw);
    if ($target === null) {
        $normalizationFailures[] = userRow($user) + ['issue' => 'comparable empty'];

        continue;
    }

    $collisionGroups[$target][] = userRow($user);

    $prop = proposeCanonicalE164($normalizer, $raw);
    if ($prop['ambiguous']) {
        $ambiguousRows[] = userRow($user) + [
            'reason' => $prop['reason'],
            'formatOrBlank' => $normalizer->formatOrBlank($raw),
        ];
    }

    $proposed = $prop['proposed'];
    $compactRaw = preg_replace('/\s+/', '', $raw) ?? $raw;
    if ($proposed !== null && $proposed !== $compactRaw && $proposed !== $raw) {
        $rewriteCandidates[] = userRow($user) + [
            'proposed_e164' => $proposed,
            'reason' => $prop['reason'],
            'ambiguous' => $prop['ambiguous'],
        ];
    }

    if (looseWhatsAppPass($raw) && ! strictGatePass($normalizer, $raw)) {
        $gateRegressions[] = userRow($user) + [
            'context' => 'user.phone',
            'formatOrBlank' => $normalizer->formatOrBlank($raw),
            'isValid' => PhoneNumberRules::isValid($raw),
        ];
    }
}

$collisions = array_filter($collisionGroups, static fn (array $g): bool => count($g) > 1);

$guardianIds = GuardianPatient::query()
    ->whereNull('revoked_at')
    ->distinct()
    ->pluck('guardian_user_id');

User::query()
    ->whereIn('id', $guardianIds)
    ->whereNotNull('phone')
    ->each(function (User $user) use ($normalizer, &$gateRegressions): void {
        $raw = trim((string) $user->phone);
        if ($raw === '') {
            return;
        }
        if (looseWhatsAppPass($raw) && ! strictGatePass($normalizer, $raw)) {
            $gateRegressions[] = userRow($user) + [
                'context' => 'guardian_whatsapp_fallback',
                'formatOrBlank' => $normalizer->formatOrBlank($raw),
                'isValid' => PhoneNumberRules::isValid($raw),
            ];
        }
    });

echo json_encode([
    'generated_at' => now()->toIso8601String(),
    'environment' => config('app.env'),
    'database' => config('database.connections.' . config('database.default') . '.database'),
    'host' => config('database.connections.' . config('database.default') . '.host'),
    'users_with_phone' => $users->count(),
    'collision_group_count' => count($collisions),
    'collisions' => $collisions,
    'normalization_failures' => $normalizationFailures,
    'ambiguous_count' => count($ambiguousRows),
    'ambiguous' => $ambiguousRows,
    'rewrite_candidate_count' => count($rewriteCandidates),
    'rewrite_candidates' => $rewriteCandidates,
    'gate_regression_count' => count($gateRegressions),
    'gate_regressions' => $gateRegressions,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
```

**Fly path fix:** When saving under `/tmp/phone-phase-a-analysis.php`, set:

```php
require '/var/www/html/vendor/autoload.php';
$app = require_once '/var/www/html/bootstrap/app.php';
```

---

## 7. Phase checklist

| Phase | Status |
|-------|--------|
| **A** — This report | **Blocked** on production §2–§5 data |
| **B** — Normalizer / gate / UI | **Not started** |
| **C** — Data migration + unique index | **Not started** |

---

*End of Phase A document. Update §2–§5 when production JSON and artisan output are available.*
