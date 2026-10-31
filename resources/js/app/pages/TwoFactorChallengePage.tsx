import { useState, type FormEvent } from 'react';
import { Link, Navigate, useNavigate } from 'react-router-dom';
import { Alert, Button, TextField } from '../components/ui';
import { ApiError } from '../lib/api/errors';
import { useAuth } from '../lib/auth/AuthContext';
import { resolveHome } from '../lib/routing';

export function TwoFactorChallengePage() {
    const { status, completeTwoFactor } = useAuth();
    const navigate = useNavigate();
    const [mode, setMode] = useState<'code' | 'recovery'>('code');
    const [code, setCode] = useState('');
    const [recoveryCode, setRecoveryCode] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | undefined>();

    if (status === 'authenticated') {
        return <Navigate to="/" replace />;
    }

    async function onSubmit(event: FormEvent) {
        event.preventDefault();
        setBusy(true);
        setError(undefined);

        try {
            const result = await completeTwoFactor(
                mode === 'code' ? { code } : { recovery_code: recoveryCode },
            );
            navigate(resolveHome(result.home, result.user), { replace: true });
        } catch (err) {
            const apiError = err instanceof ApiError ? err : new ApiError('Verification failed', 0);
            setError(
                apiError.firstError('code') ??
                    apiError.firstError('recovery_code') ??
                    apiError.message,
            );
        } finally {
            setBusy(false);
        }
    }

    return (
        <div className="mx-auto flex min-h-[70vh] max-w-md flex-col justify-center">
            <h1 className="text-2xl font-semibold tracking-tight text-tl-text">
                {mode === 'code' ? 'Authentication code' : 'Recovery code'}
            </h1>
            <p className="mt-1 text-sm text-tl-muted">
                {mode === 'code'
                    ? 'Enter the code from your authenticator app.'
                    : 'Enter one of your emergency recovery codes.'}
            </p>

            <form className="mt-6 space-y-4" onSubmit={onSubmit}>
                {error ? <Alert tone="danger">{error}</Alert> : null}

                {mode === 'code' ? (
                    <TextField
                        label="Authentication code"
                        name="code"
                        inputMode="numeric"
                        autoComplete="one-time-code"
                        maxLength={6}
                        value={code}
                        onChange={(e) => setCode(e.target.value)}
                        required
                    />
                ) : (
                    <TextField
                        label="Recovery code"
                        name="recovery_code"
                        autoComplete="one-time-code"
                        value={recoveryCode}
                        onChange={(e) => setRecoveryCode(e.target.value)}
                        required
                    />
                )}

                <Button type="submit" busy={busy} busyLabel="Verifying…" className="w-full">
                    Continue
                </Button>
            </form>

            <div className="mt-4 flex flex-wrap items-center justify-between gap-2 text-sm">
                <button
                    type="button"
                    className="text-tl-accent hover:underline"
                    onClick={() => {
                        setMode((current) => (current === 'code' ? 'recovery' : 'code'));
                        setError(undefined);
                    }}
                >
                    {mode === 'code' ? 'Use a recovery code' : 'Use an authenticator code'}
                </button>
                <Link to="/login" className="text-tl-muted hover:underline">
                    Back to sign in
                </Link>
            </div>
        </div>
    );
}
