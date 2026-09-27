<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Logging\LogRedactor;
use App\Domains\Patients\Support\PhoneE164Normalizer;
use App\Domains\Users\Support\UserPhoneNormalized;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Users\Models\User;
use Illuminate\Console\Command;

class BackfillLeadingZeroPhoneNumbers extends Command
{
    protected $signature = 'theralink:backfill-leading-zero-phone-numbers {--dry-run : Report changes without writing}';

    protected $description = 'Prepends a leading zero to legacy 7-digit users.phone values.';

    public function __construct(
        private readonly PhoneE164Normalizer $phoneNormalizer,
        private readonly IAuditLogService $auditLogService,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $this->info(
            $dryRun
                ? 'Running leading-zero phone backfill in dry-run mode.'
                : 'Running leading-zero phone backfill in write mode.'
        );

        $updated = 0;
        $skipped = 0;
        $alreadyNormalized = 0;

        User::query()
            ->withTrashed()
            ->whereNotNull('phone')
            ->orderBy('id')
            ->chunkById(200, function ($users) use ($dryRun, &$updated, &$skipped, &$alreadyNormalized): void {
                foreach ($users as $user) {
                    $current = trim((string) ($user->phone ?? ''));

                    if ($current === '') {
                        $skipped++;

                        continue;
                    }

                    if (! preg_match('/^\d+$/', $current)) {
                        $skipped++;

                        continue;
                    }

                    if (strlen($current) !== 7) {
                        $alreadyNormalized++;

                        continue;
                    }

                    $next = $this->phoneNormalizer->format($current);

                    if (! is_string($next) || $next === $current || ! preg_match('/^\d{8}$/', $next)) {
                        $skipped++;

                        continue;
                    }

                    $this->line(sprintf(
                        'User %d: %s -> %s',
                        (int) $user->id,
                        LogRedactor::maskPhone($current),
                        LogRedactor::maskPhone($next),
                    ));

                    if ($dryRun) {
                        $updated++;

                        continue;
                    }

                    User::withoutEvents(function () use ($user, $next, $current): void {
                        $user->forceFill([
                            'phone' => $next,
                            'phone_normalized' => UserPhoneNormalized::fromRawPhone($next),
                        ])->save();

                        $this->auditLogService->log(
                            'user.phone_leading_zero_backfilled',
                            $user->fresh(),
                            null,
                            ['phone' => LogRedactor::maskPhone($current)],
                            ['phone' => LogRedactor::maskPhone($next)],
                        );
                    });

                    $updated++;
                }
            });

        $this->info("Backfill complete. Updated: {$updated} | Already normalized: {$alreadyNormalized} | Skipped: {$skipped}");

        return self::SUCCESS;
    }
}
