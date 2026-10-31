import type { AuthUser, UserRole } from './auth/types';
import type { NavIconName } from './navIcons';

export type RoleNavItem = {
    to: string;
    label: string;
    icon: NavIconName;
};

/** Single map for home path, nav, and home CTAs. */
export const ROLE_ROUTES: Record<
    UserRole,
    { home: string; nav: RoleNavItem[]; primaryCtas?: RoleNavItem[]; panelLabel: string }
> = {
    admin: {
        home: '/admin',
        panelLabel: 'Admin',
        nav: [
            { to: '/admin', label: 'Home', icon: 'home' },
            { to: '/admin/therapists', label: 'Therapists', icon: 'therapists' },
            { to: '/admin/patients', label: 'Patients', icon: 'patients' },
            { to: '/admin/analytics', label: 'Analytics', icon: 'analytics' },
            { to: '/admin/ops/settings', label: 'Ops', icon: 'ops' },
            { to: '/admin/notifications', label: 'Notifications', icon: 'notifications' },
            { to: '/admin/settings', label: 'Settings', icon: 'settings' },
        ],
        primaryCtas: [
            { to: '/admin/therapists', label: 'Therapists', icon: 'therapists' },
            { to: '/admin/patients', label: 'Patients', icon: 'patients' },
        ],
    },
    therapist: {
        home: '/physio',
        panelLabel: 'Physio',
        nav: [
            { to: '/physio', label: 'Home', icon: 'home' },
            { to: '/physio/patients', label: 'Patients', icon: 'patients' },
            { to: '/physio/appointments', label: 'Appointments', icon: 'appointments' },
            { to: '/physio/exercises', label: 'Exercises', icon: 'exercises' },
            { to: '/physio/templates', label: 'Templates', icon: 'templates' },
            { to: '/physio/analytics', label: 'Analytics', icon: 'analytics' },
            { to: '/physio/income', label: 'Income', icon: 'income' },
            { to: '/physio/notifications', label: 'Notifications', icon: 'notifications' },
            { to: '/physio/settings', label: 'Settings', icon: 'settings' },
            { to: '/physio/subscription', label: 'Subscription', icon: 'subscription' },
        ],
        primaryCtas: [{ to: '/physio/patients', label: 'Open patients', icon: 'patients' }],
    },
    patient: {
        home: '/patient',
        panelLabel: 'Patient',
        nav: [
            { to: '/patient', label: 'Home', icon: 'home' },
            { to: '/patient/notifications', label: 'Notifications', icon: 'notifications' },
            { to: '/patient/settings', label: 'Settings', icon: 'settings' },
        ],
    },
};

export function panelLabelForRole(role: UserRole | null | undefined): string {
    if (!role) {
        return 'TheraLink';
    }

    return ROLE_ROUTES[role]?.panelLabel ?? 'TheraLink';
}

/** Normalize API/home values to a React Router path under basename `/app`. */
export function toSpaPath(home: string | null | undefined, fallback = '/'): string {
    if (!home) {
        return fallback;
    }

    const trimmed = home.trim();
    if (trimmed.startsWith('/app/')) {
        return trimmed.slice(4) || fallback;
    }
    if (trimmed === '/app') {
        return fallback;
    }
    if (trimmed.startsWith('/')) {
        return trimmed;
    }

    return `/${trimmed}`;
}

export function homeForRole(role: UserRole | null | undefined): string {
    if (!role) {
        return '/';
    }

    return ROLE_ROUTES[role]?.home ?? '/';
}

export function navForRole(role: UserRole | null | undefined): RoleNavItem[] {
    if (!role) {
        return [];
    }

    return ROLE_ROUTES[role]?.nav ?? [];
}

export function ctasForRole(role: UserRole | null | undefined): RoleNavItem[] {
    if (!role) {
        return [];
    }

    return ROLE_ROUTES[role]?.primaryCtas ?? [];
}

export function resolveHome(home: string | null | undefined, user: AuthUser | null): string {
    return toSpaPath(home, homeForRole(user?.role));
}
