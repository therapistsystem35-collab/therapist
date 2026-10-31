<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio;

use App\Core\Support\EncryptedId;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Services\TemplateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

final class PhysioTemplatesLibraryController extends Controller
{
    public function index(Request $request, TemplateService $templates): JsonResponse
    {
        Gate::authorize('viewAny', Template::class);

        $rows = $templates->listVisibleToTherapist((int) $request->user()->getAuthIdentifier());

        return response()->json([
            'data' => $rows->map(static fn (Template $template): array => [
                'id' => EncryptedId::encode((int) $template->id),
                'name' => (string) $template->name,
                'is_active' => (bool) ($template->is_active ?? true),
                'owner_user_id' => $template->user_id
                    ? EncryptedId::encode((int) $template->user_id)
                    : null,
            ])->values()->all(),
        ]);
    }
}
