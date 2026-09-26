<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Exports\Actions\ExpirePhysioExportsAction;
use Illuminate\Console\Command;

class CleanPhysioExports extends Command
{
    protected $signature = 'theralink:clean-physio-exports';

    protected $description = 'Delete R2 objects and expire physio export requests past their expires_at';

    public function handle(ExpirePhysioExportsAction $action): int
    {
        $result = $action->execute();

        foreach ($result->messages as $message) {
            $this->line($message);
        }

        $this->info("Expired {$result->processed} physio export(s).");

        if ($result->failed > 0) {
            $this->line("{$result->failed} R2 object(s) could not be deleted (rows were expired anyway).");
        }

        return self::SUCCESS;
    }
}
