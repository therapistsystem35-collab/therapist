<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Support\UserPhoneNormalized;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MigratePhoneToUsers extends Command
{
    protected $signature = 'theralink:migrate-phone-to-users';

    protected $description = 'One-time: copies phone from patients into users.phone (run before dropping patients.phone).';

    public function handle(): int
    {
        DB::transaction(function (): void {
            $this->migratePatients();
        });

        $this->info('Done. Run the second migration to drop patients.phone: php artisan migrate');

        return self::SUCCESS;
    }

    private function migratePatients(): void
    {
        if (! Schema::hasColumn('patients', 'phone')) {
            $this->warn('patients.phone column not found — nothing to migrate.');

            return;
        }

        $patients = Patient::withTrashed()
            ->with('user')
            ->whereNotNull('phone')
            ->get();

        $migrated = 0;
        $skipped = 0;

        foreach ($patients as $patient) {
            if ($patient->user === null) {
                $this->warn("Patient ID {$patient->id} has no users row — skipping.");
                $skipped++;

                continue;
            }

            $plainPhone = $patient->getRawOriginal('phone');

            if (blank($plainPhone)) {
                $skipped++;

                continue;
            }

            $payload = ['phone' => $plainPhone];

            if (Schema::hasColumn('users', 'phone_normalized')) {
                $payload['phone_normalized'] = UserPhoneNormalized::fromRawPhone((string) $plainPhone);
            }

            $updated = DB::table('users')
                ->where('id', $patient->user_id)
                ->whereNull('phone')
                ->update($payload);

            if ($updated > 0) {
                $migrated++;
            } else {
                $skipped++;
            }
        }

        $this->info("Patients migrated: {$migrated} | Skipped: {$skipped}");
    }
}
