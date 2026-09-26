<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exports;

use App\Domains\Exports\Actions\GeneratePhysioExportDownloadUrlAction;
use App\Domains\Exports\Exceptions\PhysioExportNotAvailableException;
use App\Domains\Exports\Models\PhysioExportRequest;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;

final class PhysioExportDownloadController extends Controller
{
    use AuthorizesRequests;

    public function __invoke(
        PhysioExportRequest $exportRequest,
        GeneratePhysioExportDownloadUrlAction $action,
    ): RedirectResponse {
        abort_unless(auth()->check(), 403);

        $this->authorize('download', $exportRequest);

        try {
            $url = $action->execute($exportRequest, (int) auth()->id());
        } catch (PhysioExportNotAvailableException $exception) {
            abort(409, $exception->getMessage());
        }

        return redirect()->away($url);
    }
}
