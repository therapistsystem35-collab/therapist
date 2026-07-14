# Task 26 Recon — Weak Hash Usage (`md5`, `sha1`, `crc32`)

**Scope:** Every use of `md5()`, `hash('md5'`, `crc32()`, and `sha1(` across the TheraLink codebase (excluding `vendor/`).  
**Date:** 2026-07-14  
**Mode:** Read-only recon (facts only, no fix recommendations).

---

## Summary

| Item | Finding |
|---|---|
| **Search patterns** | `md5(`, `hash('md5'`, `crc32(`, `sha1(` — full repo grep excluding `vendor/` |
| **`md5(` in app code** | **15** occurrences (1 PHP service + 14 Blade `wire:key` helpers) |
| **`hash('md5'`** | **0** occurrences |
| **`crc32(`** | **0** occurrences |
| **`sha1(` in app code** | **3** occurrences (all in `EmailVerificationTest.php`) |
| **Known Task 21 usage confirmed** | `DeviceDetectionService.php:22-26` — still current |
| **Login idempotency** | Uses **SHA-256**, not MD5 (`LoginIdempotency.php:22`) |
| **R2 upload paths** | **UUID-based** via `R2PathBuilder`; content dedup uses **SHA-256** |
| **Activation / reset tokens** | `Str::random(64)` + `hash('sha256', …)` / `Hash::make()` + `random_int()` — no weak hashes |

### Classification totals (app-level occurrences)

| Classification | Count |
|---|---|
| **Safe (non-security use)** | **14** |
| **Needs replacement** | **0** |
| **Unclear / needs a decision** | **4** |
| **Total app-level occurrences** | **18** |

---

## 1. Search Methodology

Searched with ripgrep excluding `vendor/`:

| Pattern | Locations searched |
|---|---|
| `md5(` | `app/`, `resources/`, `tests/`, `config/`, `database/`, `routes/`, `bootstrap/`, `docs/` |
| `hash('md5'` | Same |
| `crc32(` | Same |
| `sha1(` | Same |

Each match was read in context to determine inputs, purpose, exposure, and security relevance.

---

## 2. Cross-Check: Security-Sensitive Flows (No Weak Hashes Found)

| Flow | Implementation | Weak hash? |
|---|---|---|
| **Login idempotency key** | `hash('sha256', email\|password\|ip\|csrf)` in `LoginIdempotency.php:22` | No |
| **Password-reset OTP** | `random_int(100000, 999999)` + `Hash::make($plainOtp)` in `PasswordRecoveryService.php:144-149` | No |
| **Password-reset submit rate limit** | `hash('sha256', email:ip)` in `PasswordResetSubmitGuard.php:41` | No |
| **Portal activation token** | `Str::random(64)` plain token; `hash('sha256', $plainToken)` stored in `AccountActivationService.php:104-108, 252-254` | No |
| **R2 patient document path** | `patients/{therapistId}/{patientId}/{uuid}.{ext}` in `R2PathBuilder.php:16-22` | No |
| **R2 case document path** | `cases/{therapistId}/{patientId}/{caseId}/{uuid}.{ext}` in `R2PathBuilder.php:31-38` | No |
| **File content dedup** | `hash('sha256', $contents)` in upload actions | No |
| **PDF/export download filenames** | Human-readable names with date/`file_no`/`case->id` — no hash in filename | No |

---

## 3. Complete Findings Table

| # | File | Line | Function | Inputs hashed | Purpose | Uniqueness/unpredictability for access control? | Exposed to users? | Classification |
|---|---|---|---|---|---|---|---|---|
| 1 | `app/Core/Auth/Services/DeviceDetectionService.php` | 22–26 | `md5()` | `$request->userAgent()` + `'|'` + `$request->input('timezone', 'unknown')` + `'|'` + `$request->input('screen_resolution', 'unknown')` | Therapist device fingerprint ID; stored as `fingerprint_hash` in `device_fingerprints`; used post-auth for known-device lookup and max-device (3) enforcement via `LoginResponse.php:114-121` | Partially — fingerprint participates in max-device gate, but value is deterministic from client-controllable inputs (not a secret bearer token); MD5 collision resistance not relied on for secrecy | No — stored in DB only; not returned in URLs, filenames, or API responses. Login form sends `timezone`/`screen_resolution` as hidden fields but not the hash itself | **Unclear / needs a decision** |
| 2 | `resources/views/filament/physio/pages/finance/income-statement.blade.php` | 496 | `md5()` | `json_encode($series)` | Livewire `wire:key` suffix for chart DOM reconciliation | No | Yes — rendered in HTML `wire:key` attribute to authenticated Physio panel users | **Safe (non-security use)** |
| 3 | `resources/views/filament/physio/pages/finance/income-statement.blade.php` | 520 | `md5()` | `json_encode($breakdown)` | Livewire `wire:key` suffix for donut chart | No | Yes — authenticated Physio users (HTML attribute) | **Safe (non-security use)** |
| 4 | `resources/views/filament/physio/pages/finance/income-statement.blade.php` | 699 | `md5()` | `json_encode($chartPayload)` | Livewire `wire:key` suffix for charts container | No | Yes — authenticated Physio users (HTML attribute) | **Safe (non-security use)** |
| 5 | `resources/views/filament/physio/pages/billing.blade.php` | 50 | `md5()` | `json_encode($this->usageTrends['patients'])` | Livewire `wire:key` for patients usage chart | No | Yes — authenticated Physio users (HTML attribute) | **Safe (non-security use)** |
| 6 | `resources/views/filament/physio/pages/billing.blade.php` | 94 | `md5()` | `json_encode($this->usageTrends['storage'])` | Livewire `wire:key` for storage usage chart | No | Yes — authenticated Physio users (HTML attribute) | **Safe (non-security use)** |
| 7 | `resources/views/filament/physio/pages/billing.blade.php` | 182 | `md5()` | `json_encode($usageTrendPayload)` | Livewire `wire:key` for usage trends wrapper | No | Yes — authenticated Physio users (HTML attribute) | **Safe (non-security use)** |
| 8 | `resources/views/filament/physio/pages/analysis.blade.php` | 207 | `md5()` | `json_encode($bookedVsCompleted)` | Livewire `wire:key` for booked-vs-completed chart | No | Yes — authenticated Physio users (HTML attribute) | **Safe (non-security use)** |
| 9 | `resources/views/filament/physio/pages/analysis.blade.php` | 223 | `md5()` | `json_encode($appointmentStatus)` | Livewire `wire:key` for appointment status chart | No | Yes — authenticated Physio users (HTML attribute) | **Safe (non-security use)** |
| 10 | `resources/views/filament/physio/pages/analysis.blade.php` | 263 | `md5()` | `json_encode($casesOpenedVsClosed)` | Livewire `wire:key` for cases chart | No | Yes — authenticated Physio users (HTML attribute) | **Safe (non-security use)** |
| 11 | `resources/views/filament/physio/pages/analysis.blade.php` | 279 | `md5()` | `json_encode($peakHours)` | Livewire `wire:key` for peak hours chart | No | Yes — authenticated Physio users (HTML attribute) | **Safe (non-security use)** |
| 12 | `resources/views/filament/physio/pages/analysis.blade.php` | 299 | `md5()` | `json_encode($bodyAreas)` | Livewire `wire:key` for body areas chart | No | Yes — authenticated Physio users (HTML attribute) | **Safe (non-security use)** |
| 13 | `resources/views/filament/physio/pages/analysis.blade.php` | 314 | `md5()` | `json_encode($caseSeverity)` | Livewire `wire:key` for case severity chart | No | Yes — authenticated Physio users (HTML attribute) | **Safe (non-security use)** |
| 14 | `resources/views/filament/physio/pages/analysis.blade.php` | 372 | `md5()` | `json_encode($busiestDays)` | Livewire `wire:key` for busiest days chart | No | Yes — authenticated Physio users (HTML attribute) | **Safe (non-security use)** |
| 15 | `resources/views/filament/physio/pages/analysis.blade.php` | 480 | `md5()` | `json_encode($chartPayload)` | Livewire `wire:key` for analytics charts container | No | Yes — authenticated Physio users (HTML attribute) | **Safe (non-security use)** |
| 16 | `tests/Feature/Auth/EmailVerificationTest.php` | 24 | `sha1()` | `$user->email` | Constructs signed verification URL `hash` route parameter matching Laravel's email verification contract | Yes — `hash` parameter is part of signed email-verification URL integrity check | Yes — appears in verification URL sent to / visited by the user | **Unclear / needs a decision** |
| 17 | `tests/Feature/Auth/EmailVerificationTest.php` | 41 | `sha1()` | `'wrong-email'` (literal) | Negative test: invalid hash in verification URL | Yes — tests rejection of mismatched email/hash pair | Yes — in test-constructed verification URL | **Unclear / needs a decision** |
| 18 | `tests/Feature/Auth/EmailVerificationTest.php` | 59 | `sha1()` | `$user->email` | Constructs verification URL for already-verified user redirect test | Yes — same Laravel verification URL contract | Yes — in test-constructed verification URL | **Unclear / needs a decision** |

---

## 4. Finding Details

### 4.1 Device fingerprint — `DeviceDetectionService.php` (confirmed from Task 21)

**Code:**

```22:26:app/Core/Auth/Services/DeviceDetectionService.php
 return md5(
 $request->userAgent() . '|' .
 $request->input('timezone', 'unknown') . '|' .
 $request->input('screen_resolution', 'unknown')
 );
```

**Call chain:** `LoginResponse.php:114` → `DeviceDetectionService::handle()` → `getFingerprint()` → DB lookup/insert on `device_fingerprints.fingerprint_hash`.

**Client inputs:** Hidden fields on login form (`resources/views/auth/login.blade.php:46-47`) populated by JS with timezone and screen resolution.

**Classification rationale:** Security-adjacent (max-device enforcement) but not a secret token; fingerprint is a compact identifier over spoofable client signals. Weakness of MD5 vs stronger hash is not the primary threat model here.

---

### 4.2 Livewire chart `wire:key` MD5 digests (14 occurrences)

**Pattern:** `md5(json_encode($chartData))` appended to `wire:key` on Physio dashboard Blade views (Analysis, Billing, Income Statement).

**Purpose:** Force Livewire/Alpine DOM re-mount when chart payload changes; avoids stale chart instances when filters/period change.

**Classification rationale:** Pure UI reconciliation key. No access control, no integrity verification, no token generation. MD5 used only for string compaction in DOM attributes.

---

### 4.3 Email verification test SHA-1 (3 occurrences)

**Pattern:** `['id' => $user->id, 'hash' => sha1($user->email)]` inside `URL::temporarySignedRoute('verification.verify', …)`.

**Production counterpart (vendor, not app-level):** `vendor/laravel/framework/src/Illuminate/Auth/Notifications/VerifyEmail.php:88` uses `sha1($notifiable->getEmailForVerification())` for the same route parameter.

**Classification rationale:** App test code mirrors Laravel framework behavior. Replacing SHA-1 in tests alone would not change production verification without framework/vendor changes.

---

## 5. Third-Party / Non-App Findings (not counted in buckets)

| Location | Function | Notes |
|---|---|---|
| `public/js/filament/support/support.js` | js-md5 library | Bundled Filament dependency; MD5 implementation for client-side Filament internals |
| `public/js/filament/forms/components/markdown-editor.js` | Possible MD5 reference | Minified Filament markdown-editor bundle |
| `vendor/laravel/framework/.../VerifyEmail.php:88` | `sha1(email)` | Laravel email verification URL hash parameter |
| `vendor/laravel/framework/.../SessionGuard.php:876,886` | `sha1(static::class)` | Laravel session/recaller cache key suffix |
| `docs/najdi/audits/task-21-recon.md` | Documentation reference | Mentions `DeviceDetectionService` MD5 usage |
| `docs/[05] Najdi/audits/security-recon-report.md:403` | Documentation reference | Prior audit noted device fingerprint MD5 |

**Note:** `docs/[04] Main/TheraLink-Project-Flows.md:145,271` now documents login idempotency as `{sha256(...)}` — the stale `{md5}` label noted in Task 21 recon appears corrected.

---

## 6. Areas Explicitly Checked With Zero Matches

| Area | Result |
|---|---|
| `config/` | No `md5`, `sha1`, `crc32`, or `hash('md5'` |
| `database/` (migrations, seeders) | No weak hash function calls |
| `routes/` | No weak hash function calls |
| `bootstrap/` | No weak hash function calls |
| `app/Console/` | No weak hash function calls |
| `app/Filament/` PHP classes | No weak hash function calls |
| `app/Domains/` (except DeviceDetection in Core) | No weak hash function calls |
| `hash('md5'` anywhere | **0 matches** |
| `crc32(` anywhere | **0 matches** |

---

## 7. Occurrence Index

| Path | Count | Algorithm |
|---|---|---|
| `app/Core/Auth/Services/DeviceDetectionService.php` | 1 | MD5 |
| `resources/views/filament/physio/pages/analysis.blade.php` | 8 | MD5 |
| `resources/views/filament/physio/pages/billing.blade.php` | 3 | MD5 |
| `resources/views/filament/physio/pages/finance/income-statement.blade.php` | 3 | MD5 |
| `tests/Feature/Auth/EmailVerificationTest.php` | 3 | SHA-1 |

---

## 8. Classification Summary

| Bucket | Count | Members |
|---|---|---|
| **Safe (non-security use)** | 14 | All Physio Blade `wire:key` MD5 digests (#2–15) |
| **Needs replacement** | 0 | — |
| **Unclear / needs a decision** | 4 | Device fingerprint MD5 (#1); email verification test SHA-1 (#16–18) |

---

*End of Task 26 recon. No fix recommendations — facts only.*
