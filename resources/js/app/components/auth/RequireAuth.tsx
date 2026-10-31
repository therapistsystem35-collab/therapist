import { Outlet } from 'react-router-dom';
import { AuthGate } from './AuthGate';

export function RequireAuth() {
    return (
        <AuthGate>
            <Outlet />
        </AuthGate>
    );
}
