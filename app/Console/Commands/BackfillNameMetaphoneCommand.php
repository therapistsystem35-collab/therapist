<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Users\Models\User;
use App\Domains\Users\Support\NameMetaphone;
use Illuminate\Console\Command;

class BackfillNameMetaphoneCommand extends Command
{
    protected $signature = 'theralink:backfill-name-metaphone';

    protected $description = 'Backfill users.name_metaphone from first_name + last_name (PHP metaphone).';

    public function handle(): int
    {
        $updated = 0;
        $unchanged = 0;

        User::query()
            ->withTrashed()
            ->orderBy('id')
            ->chunkById(200, function ($users) use (&$updated, &$unchanged): void {
                foreach ($users as $user) {
                    $next = NameMetaphone::fromNames(
                        (string) ($user->first_name ?? ''),
                        (string) ($user->last_name ?? ''),
                    );

                    if ($user->name_metaphone === $next) {
                        $unchanged++;

                        continue;
                    }

                    // Bypass the observer — we already have the final value.
                    User::withoutEvents(function () use ($user, $next): void {
                        $user->forceFill(['name_metaphone' => $next])->save();
                    });

                    $updated++;
                }
            });

        $this->info("name_metaphone backfill complete. Updated: {$updated} | Unchanged: {$unchanged}");

        return self::SUCCESS;
    }
}
