import {
    createContext,
    useCallback,
    useContext,
    useEffect,
    useMemo,
    useState,
    type ReactNode,
} from 'react';
import { ApiError } from '../api/errors';
import { fetchSession, loginRequest, logoutRequest, twoFactorChallengeRequest } from './api';
import {
    isTwoFactorResponse,
    type AuthUser,
    type LoginPayload,
    type LoginResponse,
    type LoginSuccessResponse,
    type TwoFactorChallengePayload,
} from './types';

type AuthStatus = 'loading' | 'authenticated' | 'guest';

type AuthContextValue = {
    status: AuthStatus;
    user: AuthUser | null;
    home: string | null;
    login: (payload: LoginPayload) => Promise<LoginResponse>;
    completeTwoFactor: (payload: TwoFactorChallengePayload) => Promise<LoginSuccessResponse>;
    logout: () => Promise<void>;
    refreshSession: () => Promise<void>;
};

const AuthContext = createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: ReactNode }) {
    const [status, setStatus] = useState<AuthStatus>('loading');
    const [user, setUser] = useState<AuthUser | null>(null);
    const [home, setHome] = useState<string | null>(null);

    const refreshSession = useCallback(async () => {
        try {
            const session = await fetchSession();
            setUser(session.user);
            setHome(session.home);
            setStatus('authenticated');
        } catch (error) {
            setUser(null);
            setHome(null);
            setStatus('guest');

            if (!(error instanceof ApiError && error.status === 401)) {
                throw error;
            }
        }
    }, []);

    useEffect(() => {
        void refreshSession().catch(() => {
            setStatus('guest');
        });
    }, [refreshSession]);

    const login = useCallback(async (payload: LoginPayload) => {
        const result = await loginRequest(payload);

        if (!isTwoFactorResponse(result)) {
            setUser(result.user);
            setHome(result.home);
            setStatus('authenticated');
        }

        return result;
    }, []);

    const completeTwoFactor = useCallback(async (payload: TwoFactorChallengePayload) => {
        const result = await twoFactorChallengeRequest(payload);
        setUser(result.user);
        setHome(result.home);
        setStatus('authenticated');

        return result;
    }, []);

    const logout = useCallback(async () => {
        try {
            await logoutRequest();
        } finally {
            setUser(null);
            setHome(null);
            setStatus('guest');
        }
    }, []);

    const value = useMemo(
        () => ({ status, user, home, login, completeTwoFactor, logout, refreshSession }),
        [status, user, home, login, completeTwoFactor, logout, refreshSession],
    );

    return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthContextValue {
    const ctx = useContext(AuthContext);

    if (!ctx) {
        throw new Error('useAuth must be used within AuthProvider');
    }

    return ctx;
}
