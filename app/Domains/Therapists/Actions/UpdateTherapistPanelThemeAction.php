<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Therapists\DTO\UpdateTherapistPanelThemeData;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Repositories\TherapistRepository;
use Illuminate\Validation\ValidationException;

final class UpdateTherapistPanelThemeAction
{
    /** @var list<string> */
    public const array ALLOWED_THEMES = ['colored', 'white', 'dark'];

    public function __construct(
        private readonly TherapistRepository $therapistRepository,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(UpdateTherapistPanelThemeData $data): TherapistProfile
    {
        $theme = strtolower(trim($data->theme));

        if (! in_array($theme, self::ALLOWED_THEMES, true)) {
            throw ValidationException::withMessages([
                'theme' => 'Please select a valid panel theme.',
            ]);
        }

        $profile = $this->therapistRepository->findByUserId($data->therapistUserId);

        if ($profile === null) {
            throw ValidationException::withMessages([
                'therapistUserId' => 'Therapist profile not found.',
            ]);
        }

        $oldTheme = $this->normalizeStoredTheme($profile->panel_theme);

        if ($oldTheme === $theme) {
            return $profile;
        }

        $updated = $this->therapistRepository->updatePanelTheme($profile, $theme);

        $this->auditLogService->log(
            AuditAction::TherapistPanelThemeUpdated,
            $updated,
            actorId: $data->therapistUserId,
            oldValues: ['panel_theme' => $oldTheme],
            newValues: ['panel_theme' => $theme],
        );

        return $updated;
    }

    private function normalizeStoredTheme(?string $theme): string
    {
        $normalized = strtolower(trim((string) $theme));

        return in_array($normalized, self::ALLOWED_THEMES, true) ? $normalized : 'colored';
    }
}
