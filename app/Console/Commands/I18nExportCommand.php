<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Localization\TranslationJsonExporter;
use Illuminate\Console\Command;

final class I18nExportCommand extends Command
{
    protected $signature = 'i18n:export
                            {--path= : Output folder (default: resources/js/generated/i18n)}';

    protected $description = 'Write lang/{locale}/{group}.php as JSON for the React app (run by npm run build)';

    public function handle(TranslationJsonExporter $exporter): int
    {
        $output = (string) ($this->option('path') ?: resource_path('js/generated/i18n'));

        $written = $exporter->export(lang_path(), $output);

        $this->info('Wrote '.count($written).' translation file(s) to '.$output.'.');

        return self::SUCCESS;
    }
}
