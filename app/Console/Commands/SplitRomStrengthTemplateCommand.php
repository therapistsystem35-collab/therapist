<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Templates\Services\RomStrengthSplitService;
use Illuminate\Console\Command;

/**
 * Converts every "ROM & Strength Assessment" form into a "ROM Assessment" and a "Muscle Strength Assessment" form.
 * Dry run unless --execute; --rollback undoes the command's own copies. See RomStrengthSplitService.
 */
final class SplitRomStrengthTemplateCommand extends Command
{
    protected $signature = 'templates:split-rom-strength
        {--dry-run : Report what would change without writing (the default)}
        {--execute : Write the split}
        {--rollback : Remove the copies this command made and bring the old forms back}';

    protected $description = 'Split the ROM & Strength Assessment system template forms into ROM and Muscle Strength forms.';

    public function handle(RomStrengthSplitService $service): int
    {
        $execute = (bool) $this->option('execute');
        $rollback = (bool) $this->option('rollback');

        if ($execute && $rollback) {
            $this->error('Choose one of --execute or --rollback.');

            return self::INVALID;
        }

        $report = $rollback ? $service->rollback() : $service->split($execute);

        $this->info(match ($report['mode']) {
            'execute' => 'ROM & Strength split: EXECUTE (writes)',
            'rollback' => 'ROM & Strength split: ROLLBACK (writes)',
            default => 'ROM & Strength split: DRY RUN (no writes; pass --execute to apply)',
        });

        if ($report['run_id'] !== null) {
            $this->line('Run id: '.$report['run_id']);
        }

        foreach ($report['messages'] as $message) {
            $this->warn($message);
        }

        if ($report['before'] !== []) {
            $this->line('Before:');
            $this->table(['Metric', 'Count'], array_map(
                static fn (string $key, int $value): array => [str_replace('_', ' ', $key), (string) $value],
                array_keys($report['before']),
                array_values($report['before']),
            ));
        }

        $verb = $report['mode'] === 'dry-run' ? 'Would ' : '';
        $rows = $report['mode'] === 'rollback'
            ? [
                ['Old forms restored', (string) $report['restored']],
                ['Copies removed', (string) $report['removed']],
                ['Groups skipped (changed since)', (string) count($report['skipped'])],
                ['Old template reactivated', $report['template_reactivated'] ? 'yes' : 'no'],
            ]
            : [
                [$verb.'create ROM forms', (string) $report['created']['rom']],
                [$verb.'create Muscle Strength forms', (string) $report['created']['strength']],
                [$verb.'hide old forms', (string) $report['hidden']],
                ['Old filled forms with no values (no copy)', (string) $report['empty']],
                ['Values that are not grid data (copied as is)', (string) $report['undecodable_values']],
                [$verb.'deactivate old template', $report['template_deactivated'] ? 'yes' : 'no'],
            ];
        $rows[] = ['Failed cases', (string) count($report['failures'])];
        $this->table(['Result', 'Count'], $rows);

        if ($report['per_therapist'] !== []) {
            $this->line('Per therapist:');
            $this->table(['Therapist id', 'Old forms', 'ROM', 'Strength'], array_map(
                static fn (int $id, array $row): array => [(string) $id, (string) $row['forms'], (string) $row['rom'], (string) $row['strength']],
                array_keys($report['per_therapist']),
                array_values($report['per_therapist']),
            ));
        }

        foreach ($report['skipped'] as $skip) {
            $this->warn(sprintf('Skipped old form %d (case %s): %s', $skip['old_entry_id'], $skip['case_id'] ?? '-', $skip['reason']));
        }

        foreach ($report['failures'] as $failure) {
            $this->error(sprintf('Case %s (old forms %s): %s', $failure['case_id'] ?? '-', implode(', ', $failure['old_entry_ids']), $failure['reason']));
        }

        return $report['failures'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
