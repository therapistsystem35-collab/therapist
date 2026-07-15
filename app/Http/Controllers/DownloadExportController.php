<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domains\Exports\Actions\DownloadExportAction;
use App\Domains\Exports\Exceptions\ExportNotAvailableException;
use App\Domains\Exports\Models\GeneratedExport;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

final class DownloadExportController
{
    public function __invoke(string $uuid, DownloadExportAction $action): RedirectResponse
    {
        $userId = (int) Auth::id();
        abort_unless($userId > 0, 403);

        $export = GeneratedExport::query()->where('uuid', $uuid)->firstOrFail();

        try {
            $signedUrl = $action->execute($export, $userId);
        } catch (AuthorizationException) {
            abort(403);
        } catch (ExportNotAvailableException $exception) {
            abort(404, $exception->getMessage());
        }

        return redirect()->away($signedUrl);
    }
}
