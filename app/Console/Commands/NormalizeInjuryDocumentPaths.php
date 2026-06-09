<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class NormalizeInjuryDocumentPaths extends Command
{
    protected $signature = 'theralink:normalize-injury-document-paths';

    protected $description = 'Strip full URLs from injury_documents.file_path, leaving only the storage path';

    public function handle(): int
    {
        $rows = DB::table('injury_documents')
            ->whereNotNull('file_path')
            ->get(['id', 'file_path']);

        $updated = 0;

        foreach ($rows as $row) {
            $path = $row->file_path;

            if (! str_starts_with($path, 'http://') && ! str_starts_with($path, 'https://')) {
                continue;
            }

            $parsed = parse_url($path, PHP_URL_PATH);
            $normalized = $parsed ? ltrim($parsed, '/') : $path;

            DB::table('injury_documents')
                ->where('id', $row->id)
                ->update(['file_path' => $normalized]);

            $updated++;
        }

        $this->info("Normalized {$updated} injury document path(s).");

        return self::SUCCESS;
    }
}
