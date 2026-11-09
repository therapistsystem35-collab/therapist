<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * GET /api/me — who is signed in, for the SPA shells, role guards and Echo.
 *
 * No numeric id: IDs leave the API only as EncryptedId. Echo needs the private inbox channel name,
 * so it is sent as-is (it is the user's own channel, authorised by routes/channels.php).
 *
 * @mixin User
 */
final class MeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;
        $panel = self::panelFor($user);

        return [
            'name' => $user->fullName(),
            'first_name' => (string) $user->first_name,
            'initials' => $user->initials(),
            'email' => $user->email,
            'role' => $user->role->value,
            'panel' => $panel,
            'theme' => self::themeFor($user, $panel),
            'inbox_channel' => 'App.Domains.Users.Models.User.'.$user->getAuthIdentifier(),
            'subscription' => $panel === 'physio' ? [
                'locked_out' => TherapistSubscriptionGuard::isLockedOut($user),
                'in_grace' => TherapistSubscriptionGuard::isInGraceWindow($user),
                'can_use_panel_features' => TherapistSubscriptionGuard::canUsePanelFeatures($user),
            ] : null,
        ];
    }

    /**
     * Same rules as User::canAccessPanel(); null when the account cannot use any panel.
     */
    public static function panelFor(User $user): ?string
    {
        if (! $user->is_active) {
            return null;
        }

        return match (true) {
            $user->isAdmin() => 'admin',
            $user->isPhysioTherapist() => 'physio',
            $user->isPatient() => 'patient',
            default => null,
        };
    }

    /**
     * colored | white | dark for Physio, Admin and Patient (same stored values the theme-bootstrap views read).
     */
    private static function themeFor(User $user, ?string $panel): ?string
    {
        $stored = match ($panel) {
            'physio' => $user->therapistProfile?->panel_theme,
            'patient' => $user->patient?->panel_theme,
            'admin' => $user->admin_panel_theme,
            default => null,
        };

        if ($stored === null) {
            return in_array($panel, ['physio', 'patient', 'admin'], true) ? 'colored' : null;
        }

        $theme = strtolower(trim((string) $stored));

        return in_array($theme, ['colored', 'white', 'dark'], true) ? $theme : 'colored';
    }
}
