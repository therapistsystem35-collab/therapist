import type { ComponentType, SVGProps } from 'react';
import {
    BellIcon,
    CalendarDaysIcon,
    ChartBarIcon,
    ClipboardDocumentListIcon,
    Cog6ToothIcon,
    CreditCardIcon,
    CurrencyDollarIcon,
    DocumentTextIcon,
    HomeIcon,
    Squares2X2Icon,
    UserGroupIcon,
    UsersIcon,
} from '@heroicons/react/24/outline';

export type NavIconName =
    | 'home'
    | 'therapists'
    | 'patients'
    | 'appointments'
    | 'analytics'
    | 'income'
    | 'notifications'
    | 'settings'
    | 'subscription'
    | 'exercises'
    | 'templates'
    | 'ops';

type IconComponent = ComponentType<SVGProps<SVGSVGElement>>;

const ICONS: Record<NavIconName, IconComponent> = {
    home: HomeIcon,
    therapists: UserGroupIcon,
    patients: UsersIcon,
    appointments: CalendarDaysIcon,
    analytics: ChartBarIcon,
    income: CurrencyDollarIcon,
    notifications: BellIcon,
    settings: Cog6ToothIcon,
    subscription: CreditCardIcon,
    exercises: Squares2X2Icon,
    templates: ClipboardDocumentListIcon,
    ops: DocumentTextIcon,
};

export function NavIcon({ name, className }: { name: NavIconName; className?: string }) {
    const Icon = ICONS[name] ?? HomeIcon;

    return <Icon className={className} aria-hidden="true" />;
}

export function titleFromPath(pathname: string): string {
    const segments = pathname.split('/').filter(Boolean);
    if (segments.length === 0) {
        return 'Home';
    }

    const last = segments[segments.length - 1] ?? 'Home';
    if (/^[0-9a-zA-Z_-]{16,}$/.test(last)) {
        return segments[segments.length - 2]
            ? titleCase(segments[segments.length - 2]!)
            : 'Details';
    }

    return titleCase(last);
}

function titleCase(value: string): string {
    return value
        .replace(/[-_]/g, ' ')
        .replace(/\b\w/g, (c) => c.toUpperCase());
}
