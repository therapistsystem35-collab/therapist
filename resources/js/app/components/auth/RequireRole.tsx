import { Outlet } from 'react-router-dom';
import type { UserRole } from '../../lib/auth/types';
import { AuthGate } from './AuthGate';

type RequireRoleProps = {
    roles: UserRole[];
};

export function RequireRole({ roles }: RequireRoleProps) {
    return (
        <AuthGate roles={roles} loadingLabel="Checking access…">
            <Outlet />
        </AuthGate>
    );
}
