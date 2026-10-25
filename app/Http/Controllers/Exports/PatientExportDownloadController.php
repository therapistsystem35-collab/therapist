<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exports;

use App\Domains\Exports\Actions\GeneratePatientExportDownloadUrlAction;
use App\Domains\Exports\Exceptions\PatientExportNotAvailableException;
use App\Domains\Exports\Models\PatientExportRequest;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\Response;

final class PatientExportDownloadController extends Controller
{
    use AuthorizesRequests;

    public function __invoke(
        PatientExportRequest $exportRequest,
        GeneratePatientExportDownloadUrlAction $action,
    ): RedirectResponse {
        $this->authorize('download', $exportRequest);

        try {
            $url = $action->execute($exportRequest, (int) auth()->id());
        } catch (PatientExportNotAvailableException $exception) {
            abort(Response::HTTP_GONE, $exception->getMessage());
        }

        return redirect()->away($url);
    }
}
