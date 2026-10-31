import { useEffect, useState } from 'react';
import { Outlet } from 'react-router-dom';
import type { PanelTheme } from '../../lib/theme/tokens';
import { Sidebar } from './Sidebar';
import { Topbar } from './Topbar';

const COLLAPSE_KEY = 'tl-spa-sidebar-collapsed';

type PanelShellProps = {
    panel: PanelTheme;
};

export function PanelShell({ panel }: PanelShellProps) {
    const [collapsed, setCollapsed] = useState(() => {
        try {
            return window.localStorage.getItem(COLLAPSE_KEY) === '1';
        } catch {
            return false;
        }
    });
    const [mobileOpen, setMobileOpen] = useState(false);

    useEffect(() => {
        try {
            window.localStorage.setItem(COLLAPSE_KEY, collapsed ? '1' : '0');
        } catch {
            // ignore
        }
    }, [collapsed]);

    useEffect(() => {
        if (!mobileOpen) {
            return;
        }

        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setMobileOpen(false);
            }
        };

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [mobileOpen]);

    return (
        <div
            className="tl-shell"
            data-collapsed={collapsed ? 'true' : 'false'}
            data-mobile-open={mobileOpen ? 'true' : 'false'}
        >
            <button
                type="button"
                className="tl-shell__backdrop"
                aria-label="Close navigation"
                onClick={() => setMobileOpen(false)}
            />
            <Sidebar
                panel={panel}
                collapsed={collapsed}
                onToggleCollapsed={() => setCollapsed((value) => !value)}
                onNavigate={() => setMobileOpen(false)}
            />
            <div className="tl-shell__frame">
                <div className="tl-shell__inset">
                    <Topbar onOpenMobile={() => setMobileOpen(true)} />
                    <main className="tl-shell__body">
                        <Outlet />
                    </main>
                </div>
            </div>
        </div>
    );
}
