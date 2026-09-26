<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Exports\Actions\ExpireAdminExportsAction;
use Illuminate\Console\Command;

class CleanAdminExports extends Command
{
    protected $signature = 'theralink:clean-admin-exports';

    protected $description = 'Delete R2 objects and expire admin export requests past their expires_at';

    public function handle(ExpireAdminExportsAction $action): int
    {
        $result = $action->execute();

        foreach ($result->messages as $message) {
            $this->line($message);
        }

        $this->info("Expired {$result->processed} admin export(s).");

        if ($result->failed > 0) {
            $this->line("{$result->failed} R2 object(s) could not be deleted (rows were expired anyway).");
        }

        return self::SUCCESS;
    }
}
