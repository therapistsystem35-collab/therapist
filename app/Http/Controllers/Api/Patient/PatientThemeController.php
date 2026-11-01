<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Patient;

use App\Domains\Users\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * PUT /api/patient/theme — App\Livewire\PatientThemeSelector::setTheme.
 * Saves panel_theme on the logged-in user's own patients row, not the selected ward.
 */
final class PatientThemeController
{
    /** @var list<string> */
    public const array ALLOWED_THEMES = ['colored', 'white', 'dark', 'system', 'light'];

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isPatient(), 403);

        $validated = $request->validate([
            'theme' => ['required', 'string', Rule::in(self::ALLOWED_THEMES)],
        ]);

        $patient = $user->patient()->first();
        abort_if($patient === null, 404);

        $stored = (string) $validated['theme'];
        if ($stored === 'light') {
            $stored = 'white';
        }

        $patient->forceFill([
            'panel_theme' => $stored,
        ])->save();

        return response()->json(['data' => ['theme' => self::preference((string) $patient->panel_theme)]]);
    }

    public static function preference(string $stored): string
    {
        return match (strtolower(trim($stored))) {
            'white', 'light' => 'light',
            'dark' => 'dark',
            'system' => 'system',
            default => 'colored',
        };
    }
}
