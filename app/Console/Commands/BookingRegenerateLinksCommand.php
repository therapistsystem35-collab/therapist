<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Booking\Actions\MoveBookingLinkToNameFormatAction;
use App\Domains\Booking\Models\BookingSettings;
use App\Domains\Booking\Services\BookingSlugService;
use Illuminate\Console\Command;

/**
 * Moves every older booking link (XXXX-XXXX code or bare name) to the name-and-digits format (HUS-81).
 * Only touches links not in that format, so a second run changes nothing. The old ending stays in the
 * history as a redirect, so shared links keep working.
 */
final class BookingRegenerateLinksCommand extends Command
{
    protected $signature = 'booking:regenerate-links
                            {--force : Run in production}';

    protected $description = 'Move every older booking link to the name and digits format and keep the old link as a redirect';

    public function handle(BookingSlugService $rules, MoveBookingLinkToNameFormatAction $move): int
    {
        if (app()->isProduction() && ! $this->option('force')) {
            $this->error('This changes live booking links. Add --force to run it in production.');

            return self::FAILURE;
        }

        $changed = 0;

        BookingSettings::query()->orderBy('id')->each(function (BookingSettings $settings) use ($rules, $move, &$changed): void {
            if ($rules->isCurrentFormat((string) $settings->slug)) {
                return;
            }

            $old = (string) $settings->slug;
            $new = (string) $move->execute($settings)->slug;
            $changed++;

            $this->line(sprintf('  %s -> %s', $old, $new));
        });

        $this->info($changed === 0 ? 'Every link is already in the new format.' : sprintf('%d link(s) moved. The old links redirect.', $changed));

        return self::SUCCESS;
    }
}
