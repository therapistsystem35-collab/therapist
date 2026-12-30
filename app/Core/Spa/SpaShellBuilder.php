<?php

declare(strict_types=1);

namespace App\Core\Spa;

use App\Domains\Notifications\Services\NotificationService;
use App\Domains\PublicIntake\Submissions\Services\ContactSubmissionAdminService;
use App\Domains\Settings\Services\MaintenanceModeService;
use App\Domains\Subscriptions\Enums\PhysioPlanFeature;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;

/**
 * Sidebar, header, and page search for the React shells.
 * The item list is the panel navigation the portal pages registered
 * (groups, order, icons, lockout visibility, and active paths).
 */
final class SpaShellBuilder
{
    /** @var array<string, string> */
    private const array PANEL_LABELS = ['admin' => 'Admin', 'physio' => 'Physio', 'patient' => 'Patient'];

    /** @var array<string, array{logo: string, logo_light: string|null, icon: string, icon_light: string|null}> */
    private const array BRAND_ASSETS = [
        // logo / icon: the white artwork for the colored and dark themes; *_light: the dark artwork for the white theme.
        'admin' => [
            'logo' => 'Images/white-logo-dashbaord.png',
            'logo_light' => 'Images/Logo-dashboards.webp',
            'icon' => 'Images/white icon.png',
            'icon_light' => 'Images/black icon.png',
        ],
        'physio' => [
            'logo' => 'Images/white-logo-dashbaord.png',
            'logo_light' => 'Images/Logo-dashboards.svg',
            'icon' => 'Images/white icon.png',
            'icon_light' => 'Images/black icon.png',
        ],
        'patient' => [
            'logo' => 'Images/white-logo-dashbaord.png',
            'logo_light' => 'Images/Logo-dashboards.webp',
            'icon' => 'Images/white icon.png',
            'icon_light' => 'Images/black icon.png',
        ],
    ];

    public function __construct(
        private readonly NotificationService $notifications,
        private readonly ContactSubmissionAdminService $contactSubmissions,
        private readonly TheraLinkUiAvatarsProvider $avatars,
        private readonly MaintenanceModeService $maintenance,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(string $panelId, User $user): array
    {
        $dashboardPath = '/'.$panelId.'-dashboard';
        $navigation = $this->navigation($panelId, $user, $dashboardPath);

        return [
            'panel' => $panelId,
            'panel_label' => self::PANEL_LABELS[$panelId] ?? $panelId,
            'user' => [
                'name' => $user->fullName(),
                'email' => (string) ($user->email ?? ''),
                'avatar_url' => $this->avatars->get($user, $panelId),
            ],
            'urls' => [
                'dashboard' => $dashboardPath,
                'logout' => $dashboardPath.'/logout',
                'settings' => $this->settingsPath($panelId, $user),
            ],
            'brand' => $this->brand($panelId),
            'navigation' => $navigation,
            'badges' => [
                'notifications' => $this->hasBadge($navigation, 'notifications')
                    ? $this->notifications->unreadCount((int) $user->id)
                    : null,
                'contact_submissions' => $this->hasBadge($navigation, 'contact-submissions')
                    ? $this->contactSubmissions->getUnviewedCount()
                    : null,
            ],
            'search' => $this->search($navigation),
            'maintenance_mode' => $panelId === 'admin' ? $this->maintenance->isOn() : null,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $navigation
     */
    private function hasBadge(array $navigation, string $badge): bool
    {
        foreach ($navigation as $group) {
            foreach ($group['items'] as $item) {
                if ($item['badge'] === $badge) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  list<array<string, mixed>>  $navigation
     * @return list<array{label: string, url: string, group: string|null, icon: string|null}>
     */
    private function search(array $navigation): array
    {
        $pages = [];

        foreach ($navigation as $group) {
            foreach ($group['items'] as $item) {
                if ($item['ghost'] || $item['url'] === null || str_contains((string) $item['url'], '{')) {
                    continue;
                }

                $pages[] = [
                    'label' => (string) $item['label'],
                    'url' => (string) $item['url'],
                    'group' => $group['label'],
                    'icon' => $item['icon'],
                ];
            }
        }

        usort($pages, static fn (array $left, array $right): int => strcasecmp($left['label'], $right['label']));

        return $pages;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function navigation(string $panelId, User $user, string $dashboardPath): array
    {
        $grouped = [];

        foreach ($this->items($panelId) as $item) {
            $grouped[$item['group']][] = $item;
        }

        $groups = [];

        foreach ($this->groupMeta($panelId) as $meta) {
            $rows = $grouped[$meta['label']] ?? [];

            if ($rows === []) {
                continue;
            }

            usort($rows, static fn (array $left, array $right): int => $left['sort'] <=> $right['sort']);

            $items = [];

            foreach ($rows as $row) {
                // A page the plan does not include is left out of the sidebar (and search), not shown
                // with an upsell: pilots should not see WhatsApp reminders at all.
                if ($this->planLockPayload($row['plan_feature'] ?? null) !== null) {
                    continue;
                }

                $path = $row['path'];
                $trimmed = trim($path, '/');
                $active = $row['active'] !== [] ? $row['active'] : [$path];

                if ($panelId === 'patient' && $path === $dashboardPath.'/care') {
                    $active = [...$active, '/patient-dashboard/therapist/*', '/patient-dashboard/case/*'];
                }

                $items[] = [
                    'label' => $row['label'],
                    'url' => $path,
                    'icon' => $row['icon'],
                    'new_tab' => false,
                    'ghost' => false,
                    'badge' => match (true) {
                        str_ends_with($trimmed, '/notifications') => 'notifications',
                        str_ends_with($trimmed, '/contact-submissions') => 'contact-submissions',
                        default => null,
                    },
                    'active_paths' => array_values(array_unique($active)),
                    'plan_lock' => $this->planLockPayload($row['plan_feature'] ?? null),
                ];
            }

            $collapsible = $meta['label'] !== null && $meta['collapsible'];

            $groups[] = [
                'label' => $meta['label'],
                'collapsible' => $collapsible,
                'collapsed' => $meta['collapsed'],
                'persist_key' => $collapsible ? 'laralcn.navGroup.'.$panelId.'.'.md5((string) $meta['label']) : null,
                'items' => $items,
            ];
        }

        return $groups;
    }

    private function settingsPath(string $panelId, User $user): ?string
    {
        return match ($panelId) {
            'admin' => '/admin-dashboard/settings',
            'patient' => '/patient-dashboard/profile',
            'physio' => $user->isPhysioTherapist()
                && (bool) $user->is_active
                && (TherapistSubscriptionGuard::canUsePanelFeatures($user) || TherapistSubscriptionGuard::isLockedOut($user))
                    ? '/physio-dashboard/settings?section=account'
                    : null,
            default => null,
        };
    }

    /**
     * @return array<string, string|null>
     */
    private function brand(string $panelId): array
    {
        return array_map(
            fn (?string $asset): ?string => $asset === null ? null : $this->versionedAsset($asset),
            self::BRAND_ASSETS[$panelId],
        );
    }

    private function versionedAsset(string $asset): string
    {
        $file = public_path($asset);

        return '/'.ltrim($asset, '/').(is_file($file) ? '?v='.filemtime($file) : '');
    }

    /**
     * @return list<array{label: string|null, collapsible: bool, collapsed: bool}>
     */
    private function groupMeta(string $panelId): array
    {
        return match ($panelId) {
            'admin' => [
                ['label' => null, 'collapsible' => false, 'collapsed' => false],
                ['label' => 'People', 'collapsible' => true, 'collapsed' => true],
                ['label' => 'Library', 'collapsible' => true, 'collapsed' => true],
                ['label' => 'Content', 'collapsible' => true, 'collapsed' => true],
                ['label' => 'Business', 'collapsible' => true, 'collapsed' => true],
                ['label' => 'System', 'collapsible' => true, 'collapsed' => true],
            ],
            'physio' => [
                ['label' => 'Clinical', 'collapsible' => true, 'collapsed' => false],
                ['label' => 'Business', 'collapsible' => true, 'collapsed' => false],
                ['label' => 'Account', 'collapsible' => true, 'collapsed' => false],
            ],
            default => [
                ['label' => null, 'collapsible' => false, 'collapsed' => false],
            ],
        };
    }

    /**
     * @return list<array{group: string|null, label: string, path: string, icon: string, sort: int, hide_when_locked: bool, active: list<string>, plan_feature: PhysioPlanFeature|null}>
     */
    private function items(string $panelId): array
    {
        return match ($panelId) {
            'admin' => $this->adminItems(),
            'physio' => $this->physioItems(),
            default => $this->patientItems(),
        };
    }

    /**
     * @return list<array{group: string|null, label: string, path: string, icon: string, sort: int, hide_when_locked: bool, active: list<string>, plan_feature: PhysioPlanFeature|null}>
     */
    private function adminItems(): array
    {
        $base = '/admin-dashboard';

        return [
            $this->item(null, 'Dashboard', $base, 'heroicon-o-squares-2x2', 1),
            $this->item('People', 'Admins', $base.'/admins', 'heroicon-o-shield-check', 9),
            $this->item('People', 'Therapists', $base.'/therapists', 'heroicon-o-user-group', 10),
            $this->item('People', 'Patients', $base.'/patients', 'heroicon-o-heart', 11),
            $this->item('People', 'Leads', $base.'/leads', 'heroicon-o-phone-arrow-up-right', 12),
            $this->item('People', 'Blocked numbers', $base.'/blocked-numbers', 'heroicon-o-no-symbol', 13),
            $this->item('Library', 'Templates', $base.'/templates', 'heroicon-o-clipboard-document-check', 12),
            $this->item('Library', 'Exercises', $base.'/exercises', 'heroicon-o-rectangle-stack', 13),
            $this->item('Library', 'Library import', $base.'/exercise-library-import', 'heroicon-o-arrow-down-tray', 14),
            $this->item('Library', 'Assessment dictionary', $base.'/assessment-dictionary', 'heroicon-o-book-open', 15),
            $this->item('Content', 'Blog Posts', $base.'/blog-posts', 'heroicon-o-newspaper', 10, active: [$base.'/blog-posts', $base.'/blog-posts/*']),
            $this->item('Content', 'Blog Categories', $base.'/blog-categories', 'heroicon-o-tag', 11, active: [$base.'/blog-categories', $base.'/blog-categories/*']),
            $this->item('Business', 'Analytics', $base.'/analytics', 'heroicon-o-chart-bar-square', 5),
            $this->item('Business', 'AI Usage', $base.'/ai-usage', 'heroicon-o-cpu-chip', 6),
            $this->item('Business', 'AI Brief Limits', $base.'/ai-brief-limits', 'heroicon-o-sparkles', 7),
            $this->item('Business', 'Subscription Plans', $base.'/subscription-plans', 'heroicon-o-credit-card', 20),
            $this->item('Business', 'Billing', $base.'/billing', 'heroicon-o-banknotes', 21),
            $this->item('Business', 'Whish Pay', $base.'/whish-pay', 'heroicon-o-beaker', 22),
            $this->item('Business', 'Company Expenses', $base.'/company-expenses', 'heroicon-o-receipt-percent', 23),
            $this->item('System', 'Errors', $base.'/system-errors', 'heroicon-o-exclamation-triangle', 31),
            $this->item('System', 'Storage', $base.'/storage', 'heroicon-o-circle-stack', 31),
            $this->item('System', 'Contact Submissions', $base.'/contact-submissions', 'heroicon-o-inbox-stack', 32),
            $this->item('System', 'System Activity', $base.'/system-activity', 'heroicon-o-clipboard-document-list', 33),
            $this->item('System', 'WhatsApp Messages', $base.'/whatsapp-messages', 'heroicon-o-chat-bubble-left-right', 33),
            $this->item('System', 'Notifications', $base.'/notifications', 'heroicon-o-bell', 34),
            $this->item('System', 'Settings', $base.'/settings', 'heroicon-o-cog-6-tooth', 35),
            $this->item('System', 'Seeds', $base.'/seeds', 'heroicon-o-archive-box', 36),
        ];
    }

    /**
     * @return list<array{group: string|null, label: string, path: string, icon: string, sort: int, hide_when_locked: bool, active: list<string>, plan_feature: PhysioPlanFeature|null}>
     */
    private function physioItems(): array
    {
        $base = '/physio-dashboard';

        return [
            $this->item('Clinical', 'Dashboard', $base, 'heroicon-o-home', 10, hideWhenLocked: true),
            $this->item('Clinical', 'Patients', $base.'/patients', 'heroicon-o-users', 15, hideWhenLocked: true, active: [$base.'/patients', $base.'/patients/*']),
            $this->item('Clinical', 'Appointments', $base.'/appointments', 'heroicon-o-calendar-days', 20, hideWhenLocked: true),
            $this->item('Clinical', 'Exercises', $base.'/exercises', 'heroicon-o-play-circle', 40, hideWhenLocked: true, active: [$base.'/exercises', $base.'/exercises/*']),
            $this->item('Clinical', 'Templates', $base.'/templates', 'heroicon-o-rectangle-stack', 50, hideWhenLocked: true, active: [$base.'/templates', $base.'/templates/*']),
            $this->item('Clinical', 'Library', $base.'/library', 'heroicon-o-book-open', 55, hideWhenLocked: true),
            $this->item('Business', 'Analytics', $base.'/analysis', 'heroicon-o-chart-bar-square', 60, hideWhenLocked: true),
            $this->item('Business', 'My Income', $base.'/income-statement', 'heroicon-o-document-chart-bar', 70, hideWhenLocked: true),
            $this->item('Business', 'Subscription', $base.'/subscription', 'heroicon-o-credit-card', 80),
            $this->item('Account', 'WhatsApp reminders', $base.'/reminders', 'heroicon-o-chat-bubble-left-right', 900, hideWhenLocked: true, planFeature: PhysioPlanFeature::WhatsAppReminders),
            $this->item('Account', 'Notifications', $base.'/notifications', 'heroicon-o-bell', 910, hideWhenLocked: true),
            $this->item('Account', 'Settings', $base.'/settings', 'heroicon-o-cog-6-tooth', 920),
        ];
    }

    /**
     * @return list<array{group: string|null, label: string, path: string, icon: string, sort: int, hide_when_locked: bool, active: list<string>, plan_feature: PhysioPlanFeature|null}>
     */
    private function patientItems(): array
    {
        $base = '/patient-dashboard';

        return [
            $this->item(null, 'Home', $base, 'heroicon-o-home', 1),
            ...((bool) config('booking.enabled') ? [
                $this->item(null, 'Visits', $base.'/visits', 'heroicon-o-calendar-days', 2, active: [$base.'/visits', $base.'/online-booking', $base.'/book-appointment']),
            ] : []),
            $this->item(null, 'Care', $base.'/care', 'heroicon-o-heart', 3),
            $this->item(null, 'Notifications', $base.'/notifications', 'heroicon-o-bell', 4),
            $this->item(null, 'Profile', $base.'/profile', 'heroicon-o-user-circle', 5),
        ];
    }

    /**
     * Upsell copy for a plan-gated nav item, or null when the feature is unlocked / ungated.
     *
     * @return array{title: string, body: string, chip: string, upgrade_url: string}|null
     */
    private function planLockPayload(?PhysioPlanFeature $feature): ?array
    {
        if ($feature === null) {
            return null;
        }

        $lock = PhysioFeatureLock::current();

        if (! $lock->locks($feature)) {
            return null;
        }

        $plan = $lock->unlockingPlan($feature);

        return [
            'title' => $lock->lockedTitle($feature),
            'body' => $feature->upsellDescription(),
            'chip' => $plan !== null ? $plan.' plan' : 'Locked',
            'upgrade_url' => '/physio-dashboard/subscription',
        ];
    }

    /**
     * @param  list<string>  $active
     * @return array{group: string|null, label: string, path: string, icon: string, sort: int, hide_when_locked: bool, active: list<string>, plan_feature: PhysioPlanFeature|null}
     */
    private function item(
        ?string $group,
        string $label,
        string $path,
        string $icon,
        int $sort,
        bool $hideWhenLocked = false,
        array $active = [],
        ?PhysioPlanFeature $planFeature = null,
    ): array {
        return [
            'group' => $group,
            'label' => $label,
            'path' => $path,
            'icon' => $icon,
            'sort' => $sort,
            'hide_when_locked' => $hideWhenLocked,
            'active' => $active,
            'plan_feature' => $planFeature,
        ];
    }
}
