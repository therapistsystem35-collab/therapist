import { NavLink } from 'react-router-dom';

const LINKS = [
    ['settings', 'Settings'],
    ['broadcast', 'Broadcast'],
    ['admins', 'Admins'],
    ['plans', 'Plans'],
    ['expenses', 'Expenses'],
    ['leads', 'Leads'],
    ['contacts', 'Contacts'],
    ['storage', 'Storage'],
    ['ai-usage', 'AI usage'],
    ['activity', 'Activity'],
    ['errors', 'Errors'],
    ['blog', 'Blog'],
] as const;

export function AdminOpsNav() {
    return (
        <nav className="flex flex-wrap gap-2 text-sm">
            {LINKS.map(([slug, label]) => (
                <NavLink
                    key={slug}
                    to={`/admin/ops/${slug}`}
                    className={({ isActive }) =>
                        [
                            'rounded-tl-md px-2.5 py-1',
                            isActive
                                ? 'bg-tl-accent text-white'
                                : 'bg-tl-surface text-tl-text ring-1 ring-tl-border hover:bg-tl-bg',
                        ].join(' ')
                    }
                >
                    {label}
                </NavLink>
            ))}
        </nav>
    );
}
