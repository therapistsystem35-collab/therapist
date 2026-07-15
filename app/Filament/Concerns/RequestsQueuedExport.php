<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Domains\Exports\Actions\RequestExportAction;
use App\Domains\Exports\DTO\RequestExportData;
use App\Domains\Exports\Enums\ExportKind;
use Filament\Notifications\Notification;

trait RequestsQueuedExport
{
    /**
     * @param  array<string, mixed>  $payload
     */
    protected function queueExport(ExportKind $kind, array $payload): void
    {
        app(RequestExportAction::class)->execute(new RequestExportData(
            userId: (int) auth()->id(),
            kind: $kind,
            payload: $payload,
        ));

        Notification::make()
            ->title('Export queued')
            ->body("Your export is being prepared — we'll notify you when it's ready.")
            ->success()
            ->send();
    }
}
