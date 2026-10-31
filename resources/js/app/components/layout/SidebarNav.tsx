import { useQuery } from '@tanstack/react-query';
import { NavLink } from 'react-router-dom';
import { useAuth } from '../../lib/auth/AuthContext';
import { NavIcon } from '../../lib/navIcons';
import { fetchUnreadCount } from '../../lib/notifications/api';
import { navForRole } from '../../lib/routing';
import { Badge } from '../ui';

export function SidebarNav({ onNavigate }: { onNavigate?: () => void }) {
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
    const unread = unreadQuery.data ?? 0;

    return (
        <nav className="tl-shell__nav" aria-label="Primary">
            {items.map((item) => {
                const isNotifications = item.to.endsWith('/notifications');
                const end = item.to === '/admin' || item.to === '/physio' || item.to === '/patient';

                return (
                    <NavLink
                        key={item.to}
                        to={item.to}
                        end={end}
                        onClick={onNavigate}
                        className={({ isActive }) =>
                            isActive ? 'tl-shell__nav-link tl-shell__nav-link--active' : 'tl-shell__nav-link'
                        }
                    >
                        <NavIcon name={item.icon} className="tl-shell__nav-icon" />
                        <span className="tl-shell__nav-label">{item.label}</span>
                        {isNotifications && unread > 0 ? (
                            <span className="tl-shell__nav-badge ml-auto">
                                <Badge tone="info">{unread > 99 ? '99+' : unread}</Badge>
                            </span>
                        ) : null}
                    </NavLink>
                );
            })}
        </nav>
    );
}
