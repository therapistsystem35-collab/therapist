import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState, type FormEvent } from 'react';
import { Alert, Button, TextField } from '../ui';
import { apiDelete, apiGet, apiPost, apiPut } from '../../lib/api/client';
import { ApiError } from '../../lib/api/errors';
import { fetchDevices, revokeDevice } from '../../lib/physio/settingsApi';

type TwoFactorStatus = {
    enabled: boolean;
    confirmed: boolean;
};

async function fetchTwoFactorStatus(): Promise<TwoFactorStatus> {
    try {
        const qr = await apiGet<{ svg?: string }>('/user/two-factor-qr-code');
        return { enabled: true, confirmed: Boolean(qr.svg) };
    } catch (error) {
        if (error instanceof ApiError && (error.status === 404 || error.status === 409)) {
            return { enabled: false, confirmed: false };
        }
        // Fortify returns 404 when 2FA is not enabled; other errors bubble.
        if (error instanceof ApiError && error.status === 400) {
            return { enabled: false, confirmed: false };
        }
        throw error;
    }
}

export function SecuritySettingsSection() {
    const queryClient = useQueryClient();
    const [currentPassword, setCurrentPassword] = useState('');
    const [password, setPassword] = useState('');
    const [passwordConfirmation, setPasswordConfirmation] = useState('');
    const [confirmCode, setConfirmCode] = useState('');
    const [recoveryCodes, setRecoveryCodes] = useState<string[]>([]);
    const [passwordSaved, setPasswordSaved] = useState(false);

    const devicesQuery = useQuery({
        queryKey: ['me', 'devices'],
        queryFn: fetchDevices,
    });

    const twoFactorQuery = useQuery({
        queryKey: ['me', 'two-factor'],
        queryFn: fetchTwoFactorStatus,
        retry: false,
    });

    const passwordMutation = useMutation({
        mutationFn: () =>
            apiPut('/api/me/password', {
                current_password: currentPassword,
                password,
                password_confirmation: passwordConfirmation,
            }),
        onSuccess: () => {
            setCurrentPassword('');
            setPassword('');
            setPasswordConfirmation('');
            setPasswordSaved(true);
        },
    });

    const enableMutation = useMutation({
        mutationFn: async () => {
            await apiPost('/user/confirm-password', { password: currentPassword || password });
            await apiPost('/user/two-factor-authentication');
            const codes = await apiGet<{ recovery_codes?: string[] }>('/user/two-factor-recovery-codes');
            setRecoveryCodes(codes.recovery_codes ?? []);
        },
        onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['me', 'two-factor'] }),
    });

    const confirmMutation = useMutation({
        mutationFn: () => apiPost('/user/confirmed-two-factor-authentication', { code: confirmCode }),
        onSuccess: () => {
            setConfirmCode('');
            void queryClient.invalidateQueries({ queryKey: ['me', 'two-factor'] });
        },
    });

    const disableMutation = useMutation({
        mutationFn: () => apiDelete('/user/two-factor-authentication'),
        onSuccess: () => {
            setRecoveryCodes([]);
            void queryClient.invalidateQueries({ queryKey: ['me', 'two-factor'] });
        },
    });

    const revokeMutation = useMutation({
        mutationFn: (id: number) => revokeDevice(id),
        onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['me', 'devices'] }),
    });

    return (
        <div className="space-y-4">
            <section className="space-y-4 rounded-tl-lg border border-tl-border bg-tl-surface p-4">
                <h2 className="text-sm font-semibold text-tl-text">Change password</h2>
                <form
                    className="grid gap-3 sm:grid-cols-2"
                    onSubmit={(event: FormEvent) => {
                        event.preventDefault();
                        setPasswordSaved(false);
                        passwordMutation.mutate();
                    }}
                >
                    <TextField
                        label="Current password"
                        name="current_password"
                        type="password"
                        autoComplete="current-password"
                        value={currentPassword}
                        onChange={(e) => setCurrentPassword(e.target.value)}
                        required
                    />
                    <div className="hidden sm:block" />
                    <TextField
                        label="New password"
                        name="password"
                        type="password"
                        autoComplete="new-password"
                        value={password}
                        onChange={(e) => setPassword(e.target.value)}
                        required
                    />
                    <TextField
                        label="Confirm new password"
                        name="password_confirmation"
                        type="password"
                        autoComplete="new-password"
                        value={passwordConfirmation}
                        onChange={(e) => setPasswordConfirmation(e.target.value)}
                        required
                    />
                    {passwordSaved && !passwordMutation.isPending ? (
                        <div className="sm:col-span-2">
                            <Alert tone="success" title="Saved">
                                Password updated.
                            </Alert>
                        </div>
                    ) : null}
                    {passwordMutation.error instanceof ApiError ? (
                        <div className="sm:col-span-2">
                            <Alert tone="danger" title="Could not update password">
                                {passwordMutation.error.message}
                            </Alert>
                        </div>
                    ) : null}
                    <div className="sm:col-span-2">
                        <Button type="submit" busy={passwordMutation.isPending} busyLabel="Saving…">
                            Save password
                        </Button>
                    </div>
                </form>
            </section>

            <section className="space-y-4 rounded-tl-lg border border-tl-border bg-tl-surface p-4">
                <h2 className="text-sm font-semibold text-tl-text">Two-factor authentication</h2>
                {twoFactorQuery.data?.enabled ? (
                    <Alert tone="success" title="Enabled">
                        Two-factor authentication is active on this account.
                    </Alert>
                ) : (
                    <p className="text-sm text-tl-muted">
                        Add an authenticator app for sign-in. Confirm your password above first when enabling.
                    </p>
                )}
                <div className="flex flex-wrap gap-2">
                    {!twoFactorQuery.data?.enabled ? (
                        <Button
                            type="button"
                            busy={enableMutation.isPending}
                            busyLabel="Enabling…"
                            onClick={() => enableMutation.mutate()}
                        >
                            Enable 2FA
                        </Button>
                    ) : (
                        <Button
                            type="button"
                            variant="danger"
                            busy={disableMutation.isPending}
                            onClick={() => disableMutation.mutate()}
                        >
                            Disable 2FA
                        </Button>
                    )}
                </div>
                {twoFactorQuery.data?.enabled && !twoFactorQuery.data.confirmed ? (
                    <form
                        className="flex flex-wrap items-end gap-2"
                        onSubmit={(event: FormEvent) => {
                            event.preventDefault();
                            confirmMutation.mutate();
                        }}
                    >
                        <TextField
                            label="Authenticator code"
                            name="code"
                            value={confirmCode}
                            onChange={(e) => setConfirmCode(e.target.value)}
                            required
                        />
                        <Button type="submit" busy={confirmMutation.isPending}>
                            Confirm
                        </Button>
                    </form>
                ) : null}
                {recoveryCodes.length > 0 ? (
                    <Alert tone="info" title="Recovery codes">
                        <ul className="mt-2 list-disc pl-5 font-mono text-xs">
                            {recoveryCodes.map((code) => (
                                <li key={code}>{code}</li>
                            ))}
                        </ul>
                    </Alert>
                ) : null}
            </section>

            <section className="space-y-4 rounded-tl-lg border border-tl-border bg-tl-surface p-4">
                <h2 className="text-sm font-semibold text-tl-text">Signed-in devices</h2>
                {devicesQuery.isLoading ? <p className="text-sm text-tl-muted">Loading devices…</p> : null}
                <ul className="space-y-2">
                    {(devicesQuery.data ?? []).map((device) => (
                        <li
                            key={device.id}
                            className="flex items-center justify-between gap-2 rounded-tl-md border border-tl-border px-3 py-2"
                        >
                            <p className="text-sm text-tl-text">
                                {device.browser_name ?? 'Browser'} on {device.os_name ?? 'OS'}
                                {device.is_current ? (
                                    <span className="ml-2 text-xs text-tl-accent">This device</span>
                                ) : null}
                            </p>
                            {device.is_revocable ? (
                                <Button
                                    type="button"
                                    variant="danger"
                                    className="!px-2 !py-1 text-xs"
                                    busy={revokeMutation.isPending}
                                    onClick={() => revokeMutation.mutate(device.id)}
                                >
                                    Revoke
                                </Button>
                            ) : null}
                        </li>
                    ))}
                </ul>
            </section>
        </div>
    );
}
