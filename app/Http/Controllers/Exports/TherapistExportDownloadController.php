<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exports;

use App\Domains\Exports\Actions\GenerateTherapistExportDownloadUrlAction;
use App\Domains\Exports\Exceptions\TherapistExportNotAvailableException;
use App\Domains\Exports\Models\TherapistExportRequest;
use App\Http\Controllers\Api\Admin\Support\AdminRecords;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;

final class TherapistExportDownloadController extends Controller
{
    use AuthorizesRequests;

    public function __invoke(
        TherapistExportRequest $exportRequest,
        GenerateTherapistExportDownloadUrlAction $action,
    ): RedirectResponse {
        AdminRecords::admin();

        $this->authorize('download', $exportRequest);

        try {
            $url = $action->execute($exportRequest, (int) auth()->id());
        } catch (TherapistExportNotAvailableException $exception) {
            abort(409, $exception->getMessage());
        }

        return redirect()->away($url);
    }
}
