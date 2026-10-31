import { Bars3Icon } from '@heroicons/react/24/outline';
import { useLocation } from 'react-router-dom';
import { titleFromPath } from '../../lib/navIcons';

type TopbarProps = {
    onOpenMobile: () => void;
};

export function Topbar({ onOpenMobile }: TopbarProps) {
    const location = useLocation();
    const title = titleFromPath(location.pathname);

    return (
        <header className="tl-shell__topbar">
            <button
                type="button"
                className="tl-shell__mobile-toggle"
                aria-label="Open navigation"
                onClick={onOpenMobile}
            >
                <Bars3Icon className="h-5 w-5" />
            </button>
            <h1 className="tl-shell__topbar-title">{title}</h1>
        </header>
    );
}
