import { useQuery } from '@tanstack/react-query';
import { NavLink } from 'react-router-dom';
import { useAuth } from '../../lib/auth/AuthContext';
import { fetchUnreadCount } from '../../lib/notifications/api';
import { navForRole } from '../../lib/routing';
import { Badge } from '../ui';

export function AppNav() {
    const { user, status } = useAuth();

    const unreadQuery = useQuery({
        queryKey: ['notifications', 'unread-count'],
        queryFn: fetchUnreadCount,
        enabled: status === 'authenticated',
        refetchInterval: 60_000,
    });

    if (status !== 'authenticated') {
        return null;
    }

    const items = navForRole(user?.role);

    if (items.length === 0) {
        return null;
    }

    const unread = unreadQuery.data ?? 0;

    return (
        <nav className="flex flex-wrap items-center gap-1" aria-label="Primary">
            {items.map((item) => {
                const isNotifications = item.to.endsWith('/notifications');

                return (
                    <NavLink
                        key={item.to}
                        to={item.to}
                        className={({ isActive }) =>
                            `inline-flex items-center gap-1.5 rounded-md px-2.5 py-1.5 text-sm font-medium transition ${
                                isActive
                                    ? 'bg-sky-50 text-sky-800'
                                    : 'text-zinc-600 hover:bg-zinc-100 hover:text-zinc-900'
                            }`
                        }
                    >
                        {item.label}
                        {isNotifications && unread > 0 ? (
                            <Badge tone="info">{unread > 99 ? '99+' : unread}</Badge>
                        ) : null}
                    </NavLink>
                );
            })}
        </nav>
    );
}
