<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\PublicIntake\TherapistLeads\Interface\Repositories\ITherapistLeadRepository;
use Illuminate\Console\Command;

final class BackfillTherapistLeadLinksCommand extends Command
{
    protected $signature = 'theralink:backfill-therapist-lead-links {--dry-run : List matches without writing}';

    protected $description = 'Link existing therapist leads to therapist users by normalized phone. Never overwrites a link.';

    public function handle(ITherapistLeadRepository $leads): int
    {
        $matches = $leads->matchableUnlinkedLeads();
        $dry = (bool) $this->option('dry-run');

        foreach ($matches as $match) {
            $this->line(sprintf('%s lead #%d -> user #%d', $dry ? '[dry-run]' : 'link', $match->lead_id, $match->user_id));

            if (! $dry) {
                $leads->linkLead((int) $match->lead_id, (int) $match->user_id);
            }
        }

        $this->info(sprintf('%d lead(s) %s.', $matches->count(), $dry ? 'would be linked' : 'linked'));

        return self::SUCCESS;
    }
}
