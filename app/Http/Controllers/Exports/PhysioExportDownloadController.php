<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exports;

use App\Domains\Exports\Actions\GeneratePhysioExportDownloadUrlAction;
use App\Domains\Exports\Exceptions\PhysioExportNotAvailableException;
use App\Domains\Exports\Models\PhysioExportRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;

final class PhysioExportDownloadController extends Controller
{
    public function __invoke(
        PhysioExportRequest $exportRequest,
        GeneratePhysioExportDownloadUrlAction $action,
    ): RedirectResponse {
        abort_unless(auth()->check(), 403);

        try {
            $url = $action->execute($exportRequest, (int) auth()->id());
        } catch (PhysioExportNotAvailableException $exception) {
            abort(409, $exception->getMessage());
        }

        return redirect()->away($url);
    }
}
