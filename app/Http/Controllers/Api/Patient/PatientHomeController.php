<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Patient;

use App\Domains\Users\Models\User;
use App\Http\Resources\Api\AuthUserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Thin React Batch A patient home (deepen in Batch I).
 */
final class PatientHomeController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->isPatient(), 403);

        return response()->json([
            'user' => AuthUserResource::make($user)->resolve(),
            'message' => 'Patient portal shell is ready. Reports and clinical tools land in a later batch.',
        ]);
    }
}
