<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exports;

use App\Domains\Exports\Actions\GenerateAdminExportDownloadUrlAction;
use App\Domains\Exports\Exceptions\AdminExportNotAvailableException;
use App\Domains\Exports\Models\AdminExportRequest;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;

final class AdminExportDownloadController extends Controller
{
    use AuthorizesRequests;

    public function __invoke(
        AdminExportRequest $exportRequest,
        GenerateAdminExportDownloadUrlAction $action,
    ): RedirectResponse {
        abort_unless(auth()->check(), 403);

        $this->authorize('download', $exportRequest);

        try {
            $url = $action->execute($exportRequest, (int) auth()->id());
        } catch (AdminExportNotAvailableException $exception) {
            abort(409, $exception->getMessage());
        }

        return redirect()->away($url);
    }
}
