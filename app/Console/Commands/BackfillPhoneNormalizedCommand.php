<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Logging\LogRedactor;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\UserPhoneNormalized;
use Illuminate\Console\Command;

class BackfillPhoneNormalizedCommand extends Command
{
    protected $signature = 'theralink:backfill-phone-normalized {--write : Persist phone_normalized (default is dry-run report only)}';

    protected $description = 'Backfill users.phone_normalized from users.phone using PhoneE164Normalizer::comparable().';

    public function handle(): int
    {
        $write = (bool) $this->option('write');

        $this->info(
            $write
                ? 'Running phone_normalized backfill in write mode.'
                : 'Running phone_normalized backfill in dry-run mode (no writes).'
        );

        /** @var array<string, list<array{id: int, masked: string}>> $collisionGroups */
        $collisionGroups = [];
        /** @var list<array{id: int, masked: string}> $normalizationFailures */
        $normalizationFailures = [];

        $wouldUpdate = 0;
        $unchanged = 0;
        $updated = 0;
        $skippedEmptyPhone = 0;

        User::query()
            ->withTrashed()
            ->whereNotNull('phone')
            ->orderBy('id')
            ->chunkById(200, function ($users) use (
                $write,
                &$collisionGroups,
                &$normalizationFailures,
                &$wouldUpdate,
                &$unchanged,
                &$updated,
                &$skippedEmptyPhone,
            ): void {
                foreach ($users as $user) {
                    $raw = trim((string) ($user->phone ?? ''));

                    if ($raw === '') {
                        $skippedEmptyPhone++;

                        continue;
                    }

                    $target = UserPhoneNormalized::fromRawPhone($raw);

                    if ($target === null) {
                        $normalizationFailures[] = [
                            'id' => (int) $user->id,
                            'masked' => LogRedactor::maskPhone($raw),
                        ];

                        continue;
                    }

                    $collisionGroups[$target][] = [
                        'id' => (int) $user->id,
                        'masked' => LogRedactor::maskPhone($raw),
                    ];

                    if ($user->phone_normalized === $target) {
                        $unchanged++;

                        continue;
                    }

                    if ($write) {
                        User::withoutEvents(function () use ($user, $target): void {
                            $user->forceFill(['phone_normalized' => $target])->save();
                        });
                        $updated++;
                    } else {
                        $wouldUpdate++;
                    }
                }
            });

        $collisions = array_filter(
            $collisionGroups,
            static fn (array $group): bool => count($group) > 1,
        );

        if ($normalizationFailures !== []) {
            $this->warn('Normalization failures (skipped, no value written):');
            foreach ($normalizationFailures as $failure) {
                $this->line(sprintf(
                    '  user_id=%d phone=%s',
                    $failure['id'],
                    $failure['masked'],
                ));
            }
        }

        if ($collisions !== []) {
            $this->warn('Comparable collision groups (2+ users share the same phone_normalized target):');
            foreach ($collisions as $comparable => $group) {
                $this->line('  comparable='.$comparable.' count='.count($group));
                foreach ($group as $entry) {
                    $this->line(sprintf(
                        '    user_id=%d phone=%s',
                        $entry['id'],
                        $entry['masked'],
                    ));
                }
            }
        }

        if ($write) {
            $this->info(sprintf(
                'Write complete. Updated: %d | Unchanged: %d | Normalization failures: %d | Skipped empty phone: %d | Collision groups: %d',
                $updated,
                $unchanged,
                count($normalizationFailures),
                $skippedEmptyPhone,
                count($collisions),
            ));
        } else {
            $this->info(sprintf(
                'Dry-run complete. Would update: %d | Already correct: %d | Normalization failures: %d | Skipped empty phone: %d | Collision groups: %d',
                $wouldUpdate,
                $unchanged,
                count($normalizationFailures),
                $skippedEmptyPhone,
                count($collisions),
            ));
        }

        return self::SUCCESS;
    }
}
