import { Bars3BottomLeftIcon } from '@heroicons/react/24/outline';
import { Link } from 'react-router-dom';
import { useAuth } from '../../lib/auth/AuthContext';
import type { PanelTheme } from '../../lib/theme/tokens';
import { homeForRole, panelLabelForRole } from '../../lib/routing';
import { Button } from '../ui';
import { SidebarNav } from './SidebarNav';

type SidebarProps = {
    panel: PanelTheme;
    collapsed: boolean;
    onToggleCollapsed: () => void;
    onNavigate?: () => void;
};

function brandAssets(panel: PanelTheme): { logo: string; icon: string } {
    if (panel === 'admin') {
        return {
            logo: '/Images/Logo-dashboards.webp',
            icon: '/Images/black icon.png',
        };
    }

    return {
        logo: '/Images/white-logo-dashbaord.png',
        icon: '/Images/white icon.png',
    };
}

export function Sidebar({ panel, collapsed, onToggleCollapsed, onNavigate }: SidebarProps) {
    const { user, logout } = useAuth();
    const assets = brandAssets(panel);
    const home = homeForRole(user?.role);
    const label = panelLabelForRole(user?.role);

    return (
        <aside className="tl-shell__sidebar" aria-label={`${label} navigation`}>
            <div className="tl-shell__sidebar-header">
                <Link to={home} className="tl-shell__brand" onClick={onNavigate} title={label}>
                    <img
                        src={assets.logo}
                        alt="TheraLink"
                        className="tl-shell__brand-logo"
                        decoding="async"
                    />
                    <img
                        src={assets.icon}
                        alt=""
                        className="tl-shell__brand-icon"
                        decoding="async"
                    />
                </Link>
                <button
                    type="button"
                    className="tl-shell__collapse"
                    aria-label={collapsed ? 'Expand sidebar' : 'Collapse sidebar'}
                    aria-pressed={collapsed}
                    onClick={onToggleCollapsed}
                >
                    <Bars3BottomLeftIcon className="h-5 w-5" />
                </button>
            </div>

            <SidebarNav onNavigate={onNavigate} />

            <div className="tl-shell__account">
                {user ? (
                    <div className="tl-shell__account-meta">
                        <span className="tl-shell__account-name">{user.name}</span>
                        <span className="tl-shell__account-role">{user.role ?? 'user'}</span>
                    </div>
                ) : null}
                <Button
                    variant={panel === 'admin' ? 'secondary' : 'ghost'}
                    className="tl-shell__sign-out w-full !text-xs"
                    onClick={() => {
                        void logout().then(() => {
                            window.location.assign('/app/login');
                        });
                    }}
                >
                    Sign out
                </Button>
            </div>
        </aside>
    );
}
