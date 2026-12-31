<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exports;

use App\Domains\Exports\Exceptions\AdminExportNotAvailableException;
use App\Domains\Exports\Models\AdminExportRequest;
use App\Domains\Exports\Support\ExportDownloadUrlEngine;
use App\Domains\Exports\Support\ExportTenantStrategy;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;

final class AdminExportDownloadController extends Controller
{
    use AuthorizesRequests;

    public function __invoke(
        AdminExportRequest $exportRequest,
        ExportDownloadUrlEngine $downloadUrls,
    ): RedirectResponse {
        abort_unless(auth()->check(), 403);

        $this->authorize('download', $exportRequest);

        try {
            $url = $downloadUrls->execute($exportRequest, (int) auth()->id(), ExportTenantStrategy::admin());
        } catch (AdminExportNotAvailableException $exception) {
            abort(409, $exception->getMessage());
        }

        return redirect()->away($url);
    }
}
