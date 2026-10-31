import { useCallback, useState, type FormEvent } from 'react';
import { Navigate, useNavigate } from 'react-router-dom';
import { TurnstileField } from '../components/auth/TurnstileField';
import { Alert, Button, TextField } from '../components/ui';
import { ApiError } from '../lib/api/errors';
import { useAuth } from '../lib/auth/AuthContext';
import { isTwoFactorResponse } from '../lib/auth/types';
import { resolveHome } from '../lib/routing';

export function LoginPage() {
    const { status, login, user } = useAuth();
    const navigate = useNavigate();
    const [email, setEmail] = useState('');
    const [password, setPassword] = useState('');
    const [turnstileToken, setTurnstileToken] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | undefined>();
    const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});

    const onTurnstileToken = useCallback((token: string) => {
        setTurnstileToken(token);
    }, []);

    if (status === 'authenticated') {
        return <Navigate to={resolveHome(null, user)} replace />;
    }

    async function onSubmit(event: FormEvent) {
        event.preventDefault();
        setBusy(true);
        setError(undefined);
        setFieldErrors({});

        try {
            const result = await login({
                email,
                password,
                'cf-turnstile-response': turnstileToken,
            });

            if (isTwoFactorResponse(result)) {
                navigate('/two-factor', { replace: true });

                return;
            }

            navigate(resolveHome(result.home, result.user), { replace: true });
        } catch (err) {
            const apiError = err instanceof ApiError ? err : new ApiError('Login failed', 0);
            setError(apiError.message);
            setFieldErrors({
                email: apiError.firstError('email') ?? '',
                password: apiError.firstError('password') ?? '',
                turnstile: apiError.firstError('cf-turnstile-response') ?? '',
            });
        } finally {
            setBusy(false);
        }
    }

    return (
        <div className="mx-auto flex min-h-[70vh] max-w-md flex-col justify-center">
            <div className="mb-6 flex justify-center">
                <img
                    src="/Images/Logo-dashboards.webp"
                    alt="TheraLink"
                    className="h-10 w-auto"
                    decoding="async"
                />
            </div>
            <h1 className="text-2xl font-semibold tracking-tight text-tl-text">Sign in</h1>
            <p className="mt-1 text-sm text-tl-muted">Use your TheraLink email or patient phone.</p>

            <form className="mt-6 space-y-4" onSubmit={onSubmit}>
                {error ? <Alert tone="danger">{error}</Alert> : null}

                <TextField
                    label="Email or phone"
                    name="email"
                    autoComplete="username"
                    value={email}
                    onChange={(e) => setEmail(e.target.value)}
                    error={fieldErrors.email || undefined}
                    required
                />

                <TextField
                    label="Password"
                    name="password"
                    type="password"
                    autoComplete="current-password"
                    value={password}
                    onChange={(e) => setPassword(e.target.value)}
                    error={fieldErrors.password || undefined}
                    required
                />

                <TurnstileField onToken={onTurnstileToken} />
                {fieldErrors.turnstile ? <Alert tone="warning">{fieldErrors.turnstile}</Alert> : null}

                <Button
                    type="submit"
                    busy={busy}
                    busyLabel="Signing in…"
                    className="w-full"
                    disabled={!turnstileToken}
                >
                    Sign in
                </Button>
            </form>

            <p className="mt-4 text-sm text-tl-muted">
                <a href="/forgot-password" className="text-tl-accent hover:underline">
                    Forgot password?
                </a>
            </p>
        </div>
    );
}
