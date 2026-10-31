import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useState, type FormEvent } from 'react';
import { ProfileForm } from '../../components/settings/ProfileForm';
import { Alert, Button, Loading, PageHeader, SelectField, TextField } from '../../components/ui';
import { ApiError } from '../../lib/api/errors';
import {
    fetchPracticeSettings,
    updateCurrency,
    updateTimezone,
} from '../../lib/physio/settingsApi';

export function PhysioSettingsPage() {
    return (
        <div className="space-y-6">
            <PageHeader
                title="Settings"
                description="Profile and practice preferences. Security, reminders, and locations stay Filament for now."
            />
            <ProfileForm mode="identity" />
            <PracticePrefsForm />
        </div>
    );
}

function PracticePrefsForm() {
    const queryClient = useQueryClient();
    const query = useQuery({
        queryKey: ['physio', 'settings', 'practice'],
        queryFn: fetchPracticeSettings,
    });

    const [timezone, setTimezone] = useState('');
    const [currency, setCurrency] = useState('USD');
    const [lbpRate, setLbpRate] = useState('1');
    const [saved, setSaved] = useState<'timezone' | 'currency' | null>(null);

    useEffect(() => {
        if (!query.data) {
            return;
        }

        setTimezone(query.data.data.timezone);
        setCurrency(query.data.data.currency);
        setLbpRate(String(Math.round(query.data.data.lbp_rate)));
    }, [query.data]);

    const timezoneMutation = useMutation({
        mutationFn: () => updateTimezone(timezone),
        onSuccess: (data) => {
            void queryClient.setQueryData(['physio', 'settings', 'practice'], (current: typeof query.data) =>
                current ? { ...current, data } : current,
            );
            setSaved('timezone');
        },
    });

    const currencyMutation = useMutation({
        mutationFn: () => updateCurrency(currency, Number(lbpRate)),
        onSuccess: (data) => {
            void queryClient.setQueryData(['physio', 'settings', 'practice'], (current: typeof query.data) =>
                current ? { ...current, data } : current,
            );
            setSaved('currency');
        },
    });

    if (query.isLoading) {
        return <Loading label="Loading practice settings…" />;
    }

    if (query.error || !query.data) {
        const message =
            query.error instanceof ApiError ? query.error.message : 'Failed to load practice settings';

        return (
            <Alert tone="danger" title="Could not load practice settings">
                {message}
            </Alert>
        );
    }

    const onSaveTimezone = (event: FormEvent) => {
        event.preventDefault();
        setSaved(null);
        timezoneMutation.mutate();
    };

    const onSaveCurrency = (event: FormEvent) => {
        event.preventDefault();
        setSaved(null);
        currencyMutation.mutate();
    };

    return (
        <div className="space-y-4">
            <form
                onSubmit={onSaveTimezone}
                className="space-y-4 rounded-lg border border-zinc-200 bg-white p-4"
            >
                <h2 className="text-sm font-semibold text-zinc-900">Time zone</h2>
                <SelectField
                    label="Practice time zone"
                    name="timezone"
                    value={timezone}
                    onChange={(e) => setTimezone(e.target.value)}
                    options={query.data.meta.timezone_options}
                    error={
                        timezoneMutation.error instanceof ApiError
                            ? timezoneMutation.error.firstError('timezone')
                            : undefined
                    }
                />
                {saved === 'timezone' && !timezoneMutation.isPending ? (
                    <Alert tone="success" title="Saved">
                        Time zone updated.
                    </Alert>
                ) : null}
                <Button type="submit" busy={timezoneMutation.isPending} busyLabel="Saving…">
                    Save time zone
                </Button>
            </form>

            <form
                onSubmit={onSaveCurrency}
                className="space-y-4 rounded-lg border border-zinc-200 bg-white p-4"
            >
                <h2 className="text-sm font-semibold text-zinc-900">Currency</h2>
                <div className="grid gap-3 sm:grid-cols-2">
                    <SelectField
                        label="Currency"
                        name="currency"
                        value={currency}
                        onChange={(e) => setCurrency(e.target.value)}
                        options={query.data.meta.currency_options}
                        error={
                            currencyMutation.error instanceof ApiError
                                ? currencyMutation.error.firstError('currency')
                                : undefined
                        }
                    />
                    <TextField
                        label="LBP rate"
                        name="lbp_rate"
                        inputMode="numeric"
                        value={lbpRate}
                        onChange={(e) => setLbpRate(e.target.value)}
                        error={
                            currencyMutation.error instanceof ApiError
                                ? currencyMutation.error.firstError('lbp_rate')
                                : undefined
                        }
                        hint="Whole number ≥ 1"
                    />
                </div>
                {saved === 'currency' && !currencyMutation.isPending ? (
                    <Alert tone="success" title="Saved">
                        Currency settings updated.
                    </Alert>
                ) : null}
                <Button type="submit" busy={currencyMutation.isPending} busyLabel="Saving…">
                    Save currency
                </Button>
            </form>
        </div>
    );
}
