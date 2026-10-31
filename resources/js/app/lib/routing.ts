import type { AuthUser, UserRole } from './auth/types';

export type RoleNavItem = {
    to: string;
    label: string;
};

/** Single map for home path, nav, and home CTAs. */
export const ROLE_ROUTES: Record<
    UserRole,
    { home: string; nav: RoleNavItem[]; primaryCtas?: RoleNavItem[] }
> = {
    admin: {
        home: '/admin',
        nav: [
            { to: '/admin', label: 'Home' },
            { to: '/admin/therapists', label: 'Therapists' },
            { to: '/admin/patients', label: 'Patients' },
            { to: '/admin/analytics', label: 'Analytics' },
            { to: '/admin/notifications', label: 'Notifications' },
            { to: '/admin/settings', label: 'Settings' },
        ],
        primaryCtas: [
            { to: '/admin/therapists', label: 'Therapists' },
            { to: '/admin/patients', label: 'Patients' },
        ],
    },
    therapist: {
        home: '/physio',
        nav: [
            { to: '/physio', label: 'Home' },
            { to: '/physio/patients', label: 'Patients' },
            { to: '/physio/appointments', label: 'Appointments' },
            { to: '/physio/analytics', label: 'Analytics' },
            { to: '/physio/income', label: 'Income' },
            { to: '/physio/notifications', label: 'Notifications' },
            { to: '/physio/settings', label: 'Settings' },
            { to: '/physio/subscription', label: 'Subscription' },
        ],
        primaryCtas: [{ to: '/physio/patients', label: 'Open patients' }],
    },
    patient: {
        home: '/patient',
        nav: [
            { to: '/patient', label: 'Home' },
            { to: '/patient/notifications', label: 'Notifications' },
            { to: '/patient/settings', label: 'Settings' },
        ],
    },
};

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
