<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Booking\Actions\MigrateBookingSlugToCodeAction;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Services\BookingSlugService;
use Illuminate\Console\Command;

/**
 * One time move of older, name based booking links to random codes (spec 5.3). Only touches rows whose
 * link is not already a code. The old ending stays in the history as a redirect, so shared links
 * keep working.
 */
final class BookingRegenerateCodesCommand extends Command
{
    protected $signature = 'booking:regenerate-codes
                            {--force : Run in production}';

    protected $description = 'Give every name based booking link a random code and keep the old link as a redirect';

    public function handle(BookingSlugService $rules, MigrateBookingSlugToCodeAction $migrate): int
    {
        if (app()->isProduction() && ! $this->option('force')) {
            $this->error('This changes live booking links. Add --force to run it in production.');

            return self::FAILURE;
        }

        $changed = 0;

        BookingSettings::query()->orderBy('id')->each(function (BookingSettings $settings) use ($rules, $migrate, &$changed): void {
            if ($rules->isCode((string) $settings->slug)) {
                return;
            }

            $old = (string) $settings->slug;
            $new = (string) $migrate->execute($settings)->slug;
            $changed++;

            $this->line(sprintf('  %s -> %s', $old, $new));
        });

        $this->info($changed === 0 ? 'Every link is already a code.' : sprintf('%d link(s) moved to a code. The old links redirect.', $changed));

        return self::SUCCESS;
    }
}
