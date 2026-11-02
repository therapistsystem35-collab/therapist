<?php

declare(strict_types=1);

/*
 * Read-only check for the one-off artisan commands in
 * docs/[09] Sweid/leftovers/1-dead-code-and-leftovers.md section 6.4.
 * For each command it counts the rows that command would still change.
 * 0 everywhere means the command already ran (or was never needed) and can be deleted.
 *
 * Run on the server:
 *   php artisan tinker --execute="require base_path('scripts/check-one-off-commands.php');"
 *
 * Everything runs inside a READ ONLY transaction that is rolled back.
 * The only side effect is the case-referral dry-run, which writes a JSON report under storage/app/reports.
 */

use App\Core\Support\NameMetaphone;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Services\BookingSlugService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryLifestyle;
use App\Domains\Injuries\Models\InjuryPsychological;
use App\Domains\Injuries\Services\CaseReferralBackfillService;
use App\Domains\Patients\Models\MedicalHistory;
use App\Domains\Patients\Models\MedicationHistory;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\PreviousRehabilation;
use App\Domains\Patients\Models\SurgicalHistory;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\UserPhoneNormalized;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$results = [];

DB::beginTransaction();
DB::statement('SET TRANSACTION READ ONLY');

try {
    $encrypted = [
        Patient::class => ['diagnosis', 'clinical_note', 'note', 'pmh', 'family_history', 'sleep_pattern', 'emergency_contact_name', 'emergency_contact_relation', 'insurance_provider', 'insurance_holder_name', 'insurance_phone', 'family_tel'],
        User::class => ['address'],
        MedicationHistory::class => ['medicationm_name', 'dosage'],
        MedicalHistory::class => ['chronic_disease', 'allergies', 'notes'],
        SurgicalHistory::class => ['surgery_name', 'hospital', 'surgeon', 'notes'],
        PreviousRehabilation::class => ['condition', 'clinic', 'notes'],
        Injury::class => ['diagnose', 'notes', 'cause'],
        InjuryPsychological::class => ['notes', 'mental_barriers'],
        InjuryLifestyle::class => ['notes'],
        WorkoutSession::class => ['progression_evaluation', 'notes', 'feedback', 'treatment'],
        FormAnswer::class => ['value'],
    ];

    $plaintext = 0;
    $plaintextDetail = [];

    foreach ($encrypted as $modelClass => $fields) {
        $table = (new $modelClass)->getTable();

        foreach ($fields as $field) {
            if (! Schema::hasColumn($table, $field)) {
                continue;
            }

            $count = DB::table($table)
                ->whereNotNull($field)
                ->whereRaw('TRIM(CAST("'.$field.'" AS TEXT)) <> \'\'')
                ->whereRaw('CAST("'.$field.'" AS TEXT) NOT LIKE \'eyJ%\'')
                ->count();

            if ($count > 0) {
                $plaintext += $count;
                $plaintextDetail[] = "{$table}.{$field}={$count}";
            }
        }
    }

    $results['theralink:encrypt-existing-data'] = [$plaintext, 'plaintext clinical values', implode(', ', $plaintextDetail)];

    if (Schema::hasColumn('patients', 'phone')) {
        $phonesToCopy = DB::table('patients')
            ->join('users', 'users.id', '=', 'patients.user_id')
            ->whereNotNull('patients.phone')
            ->whereNull('users.phone')
            ->count();
        $results['theralink:migrate-phone-to-users'] = [$phonesToCopy, 'patients.phone values not yet on users', ''];
    } else {
        $results['theralink:migrate-phone-to-users'] = [0, 'patients.phone column is already gone', ''];
    }

    $metaphoneStale = 0;
    $phoneNormalizedStale = 0;
    $sevenDigitPhones = 0;

    User::query()->withTrashed()->orderBy('id')->chunkById(200, function ($users) use (&$metaphoneStale, &$phoneNormalizedStale, &$sevenDigitPhones): void {
        foreach ($users as $user) {
            if ($user->name_metaphone !== NameMetaphone::fromNames((string) ($user->first_name ?? ''), (string) ($user->last_name ?? ''))) {
                $metaphoneStale++;
            }

            $phone = trim((string) ($user->phone ?? ''));

            if ($phone === '') {
                continue;
            }

            $target = UserPhoneNormalized::fromRawPhone($phone);

            if ($target !== null && $user->phone_normalized !== $target) {
                $phoneNormalizedStale++;
            }

            if (preg_match('/^\d{7}$/', $phone) === 1) {
                $sevenDigitPhones++;
            }
        }
    });

    $results['theralink:backfill-name-metaphone'] = [$metaphoneStale, 'users with a missing or stale name_metaphone', ''];
    $results['theralink:backfill-phone-normalized'] = [$phoneNormalizedStale, 'users with a missing or stale phone_normalized', ''];
    $results['theralink:backfill-leading-zero-phone-numbers'] = [$sevenDigitPhones, 'users with a 7-digit phone (missing leading 0)', ''];

    $urlPaths = DB::table('injury_documents')
        ->where(fn ($q) => $q->where('file_path', 'like', 'http://%')->orWhere('file_path', 'like', 'https://%'))
        ->count();
    $results['theralink:normalize-injury-document-paths'] = [$urlPaths, 'injury documents saved as full URLs', ''];

    $slugService = app(BookingSlugService::class);
    $nameLinks = BookingSettings::query()->get(['id', 'slug'])
        ->filter(fn (BookingSettings $s): bool => ! $slugService->isCode((string) $s->slug))
        ->count();
    $results['booking:regenerate-codes'] = [$nameLinks, 'booking links that are still names, not codes', ''];

    $referral = app(CaseReferralBackfillService::class)->run(true);
    $results['theralink:backfill-case-referral-data'] = [(int) $referral['backfilled_cases'], 'cases that would get referral/activity data', 'flagged for review: '.$referral['flagged_cases']];
} finally {
    DB::rollBack();
}

echo PHP_EOL.str_pad('Command', 48).str_pad('Left', 8).'Meaning'.PHP_EOL;
echo str_repeat('-', 110).PHP_EOL;

foreach ($results as $command => [$count, $meaning, $detail]) {
    $verdict = $count === 0 ? 'OK to delete' : 'STILL NEEDED';
    echo str_pad($command, 48).str_pad((string) $count, 8)."{$verdict}: {$meaning}".($detail !== '' ? " ({$detail})" : '').PHP_EOL;
}

echo PHP_EOL.'Not checked (no data to look for): reconcile-patient-limit-notifications (a one-time alert, nothing breaks if it never ran),'.PHP_EOL;
echo 'backfill-admin-analytics-snapshots, backfill-therapist-lead-links (re-runnable analytics tools), blog:demo-clear (local dev tool).'.PHP_EOL;
