<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exports;

use App\Domains\Exports\Exceptions\PatientExportNotAvailableException;
use App\Domains\Exports\Models\PatientExportRequest;
use App\Domains\Exports\Support\ExportDownloadUrlEngine;
use App\Domains\Exports\Support\ExportTenantStrategy;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\Response;

final class PatientExportDownloadController extends Controller
{
    use AuthorizesRequests;

    public function __invoke(
        PatientExportRequest $exportRequest,
        ExportDownloadUrlEngine $downloadUrls,
    ): RedirectResponse {
        $this->authorize('download', $exportRequest);

        try {
            $url = $downloadUrls->execute($exportRequest, (int) auth()->id(), ExportTenantStrategy::patient());
        } catch (PatientExportNotAvailableException $exception) {
            abort(Response::HTTP_GONE, $exception->getMessage());
        }

        return redirect()->away($url);
    }
}
