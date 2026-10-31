import type { ReactNode } from 'react';
import { Navigate, useLocation } from 'react-router-dom';
import { useAuth } from '../../lib/auth/AuthContext';
import type { UserRole } from '../../lib/auth/types';
import { resolveHome } from '../../lib/routing';
import { Alert, Loading } from '../ui';

type AuthGateProps = {
    children: ReactNode;
    roles?: UserRole[];
    loadingLabel?: string;
};

/** Shared loading / guest / role gate for routes and index redirects. */
export function AuthGate({
    children,
    roles,
    loadingLabel = 'Checking session…',
}: AuthGateProps) {
    const { status, user, home } = useAuth();
    const location = useLocation();

    if (status === 'loading') {
        return (
            <div className="flex min-h-[40vh] items-center justify-center">
                <Loading label={loadingLabel} />
            </div>
        );
    }

    if (status === 'guest') {
        return <Navigate to="/login" replace state={{ from: location.pathname }} />;
    }

    if (roles && (!user?.role || !roles.includes(user.role))) {
        return (
            <div className="space-y-3">
                <Alert tone="danger" title="Access denied">
                    This area is not available for your role.
                </Alert>
                <Navigate to={resolveHome(home, user)} replace />
            </div>
        );
    }

    return <>{children}</>;
}
