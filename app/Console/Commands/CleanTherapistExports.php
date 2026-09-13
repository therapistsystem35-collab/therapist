<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Exports\Actions\ExpireTherapistExportsAction;
use Illuminate\Console\Command;

class CleanTherapistExports extends Command
{
    protected $signature = 'theralink:clean-therapist-exports';

    protected $description = 'Delete R2 objects and expire therapist export requests past their expires_at';

    public function handle(ExpireTherapistExportsAction $action): int
    {
        $result = $action->execute();

        foreach ($result->messages as $message) {
            $this->line($message);
        }

        $this->info("Expired {$result->processed} therapist export(s).");

        if ($result->failed > 0) {
            $this->line("{$result->failed} R2 object(s) could not be deleted (rows were expired anyway).");
        }

        return self::SUCCESS;
    }
}
