<?php

declare(strict_types=1);

namespace App\Http\Data\Shared;

use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/me: the signed-in user. No numeric id: ids leave the API only as EncryptedId. */
#[MapOutputName(SnakeCaseMapper::class)]
final class MeData extends Data
{
    public function __construct(
        public string $name,
        public string $firstName,
        public string $initials,
        public ?string $email,
        /** admin, therapist or patient */
        public string $role,
        /** admin, physio or patient; null when the account cannot use any panel (inactive, non-physio therapist). */
        public ?string $panel,
        /** colored, white or dark */
        public ?string $theme,
        /** The private Echo channel of the notification inbox (routes/channels.php). */
        public string $inboxChannel,
        /** Physio only. */
        public ?MeSubscriptionData $subscription,
    ) {}

    public static function forUser(User $user): self
    {
        $panel = self::panelFor($user);

        return new self(
            name: $user->fullName(),
            firstName: (string) $user->first_name,
            initials: $user->initials(),
            email: $user->email,
            role: $user->role->value,
            panel: $panel,
            theme: self::themeFor($user, $panel),
            inboxChannel: 'App.Domains.Users.Models.User.'.$user->getAuthIdentifier(),
            subscription: $panel === 'physio' ? new MeSubscriptionData(
                lockedOut: TherapistSubscriptionGuard::isLockedOut($user),
                inGrace: TherapistSubscriptionGuard::isInGraceWindow($user),
                canUsePanelFeatures: TherapistSubscriptionGuard::canUsePanelFeatures($user),
            ) : null,
        );
    }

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
