import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useState, type FormEvent } from 'react';
import { ProfileForm } from '../../components/settings/ProfileForm';
import { SecuritySettingsSection } from '../../components/settings/SecuritySettingsSection';
import { Alert, Button, Loading, PageHeader, SelectField, TextField } from '../../components/ui';
import { ApiError } from '../../lib/api/errors';
import {
    createLocation,
    deleteLocation,
    fetchLocations,
    fetchPracticeSettings,
    setDefaultLocation,
    updateCurrency,
    updateReminders,
    updateTimezone,
} from '../../lib/physio/settingsApi';

export function PhysioSettingsPage() {
    return (
        <div className="space-y-6">
            <PageHeader
                title="Settings"
                description="Profile, practice preferences, locations, reminders, and security."
            />
            <ProfileForm mode="identity" />
            <PracticePrefsForm />
            <ReminderForm />
            <LocationsSection />
            <SecuritySettingsSection />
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
        onSuccess: () => {
            void queryClient.invalidateQueries({ queryKey: ['physio', 'settings', 'practice'] });
            setSaved('timezone');
        },
    });

    const currencyMutation = useMutation({
        mutationFn: () => updateCurrency(currency, Number(lbpRate)),
        onSuccess: () => {
            void queryClient.invalidateQueries({ queryKey: ['physio', 'settings', 'practice'] });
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

    return (
        <div className="space-y-4">
            <form
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    setSaved(null);
                    timezoneMutation.mutate();
                }}
                className="space-y-4 rounded-tl-lg border border-tl-border bg-tl-surface p-4"
            >
                <h2 className="text-sm font-semibold text-tl-text">Time zone</h2>
                <SelectField
                    label="Practice time zone"
                    name="timezone"
                    value={timezone}
                    onChange={(e) => setTimezone(e.target.value)}
                    options={query.data.meta.timezone_options}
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
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    setSaved(null);
                    currencyMutation.mutate();
                }}
                className="space-y-4 rounded-tl-lg border border-tl-border bg-tl-surface p-4"
            >
                <h2 className="text-sm font-semibold text-tl-text">Currency</h2>
                <SelectField
                    label="Currency"
                    name="currency"
                    value={currency}
                    onChange={(e) => setCurrency(e.target.value)}
                    options={query.data.meta.currency_options}
                />
                <TextField
                    label="LBP rate"
                    name="lbp_rate"
                    value={lbpRate}
                    onChange={(e) => setLbpRate(e.target.value)}
                />
                {saved === 'currency' && !currencyMutation.isPending ? (
                    <Alert tone="success" title="Saved">
                        Currency updated.
                    </Alert>
                ) : null}
                <Button type="submit" busy={currencyMutation.isPending} busyLabel="Saving…">
                    Save currency
                </Button>
            </form>
        </div>
    );
}

function ReminderForm() {
    const queryClient = useQueryClient();
    const query = useQuery({
        queryKey: ['physio', 'settings', 'practice'],
        queryFn: fetchPracticeSettings,
    });
    const [mode, setMode] = useState('relative');
    const [time, setTime] = useState('09:00');
    const [saved, setSaved] = useState(false);

    useEffect(() => {
        if (!query.data) {
            return;
        }
        setMode(query.data.data.reminder_mode ?? 'relative');
        setTime(query.data.data.reminder_time ?? '09:00');
    }, [query.data]);

    const mutation = useMutation({
        mutationFn: () => updateReminders(mode, mode === 'fixed_time' ? time : null),
        onSuccess: () => {
            void queryClient.invalidateQueries({ queryKey: ['physio', 'settings', 'practice'] });
            setSaved(true);
        },
    });

    if (!query.data) {
        return null;
    }

    return (
        <form
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                setSaved(false);
                mutation.mutate();
            }}
            className="space-y-4 rounded-tl-lg border border-tl-border bg-tl-surface p-4"
        >
            <h2 className="text-sm font-semibold text-tl-text">Appointment reminders</h2>
            <SelectField
                label="Reminder mode"
                name="reminder_mode"
                value={mode}
                onChange={(e) => setMode(e.target.value)}
                options={query.data.meta.reminder_mode_options ?? []}
            />
            {mode === 'fixed_time' ? (
                <TextField
                    label="Reminder time"
                    name="reminder_time"
                    type="time"
                    value={time}
                    onChange={(e) => setTime(e.target.value)}
                />
            ) : null}
            {saved && !mutation.isPending ? (
                <Alert tone="success" title="Saved">
                    Reminder settings updated.
                </Alert>
            ) : null}
            {mutation.error instanceof ApiError ? (
                <Alert tone="danger" title="Could not save">
                    {mutation.error.message}
                </Alert>
            ) : null}
            <Button type="submit" busy={mutation.isPending} busyLabel="Saving…">
                Save reminders
            </Button>
        </form>
    );
}

function LocationsSection() {
    const queryClient = useQueryClient();
    const query = useQuery({
        queryKey: ['physio', 'settings', 'locations'],
        queryFn: fetchLocations,
    });
    const [name, setName] = useState('');
    const [address, setAddress] = useState('');

    const createMutation = useMutation({
        mutationFn: () => createLocation({ name, address, is_default: query.data?.length === 0 }),
        onSuccess: () => {
            setName('');
            setAddress('');
            void queryClient.invalidateQueries({ queryKey: ['physio', 'settings', 'locations'] });
        },
    });

    const defaultMutation = useMutation({
        mutationFn: (id: string) => setDefaultLocation(id),
        onSuccess: () =>
            void queryClient.invalidateQueries({ queryKey: ['physio', 'settings', 'locations'] }),
    });

    const deleteMutation = useMutation({
        mutationFn: (id: string) => deleteLocation(id),
        onSuccess: () =>
            void queryClient.invalidateQueries({ queryKey: ['physio', 'settings', 'locations'] }),
    });

    return (
        <section className="space-y-4 rounded-tl-lg border border-tl-border bg-tl-surface p-4">
            <h2 className="text-sm font-semibold text-tl-text">Locations</h2>
            {query.isLoading ? <Loading label="Loading locations…" /> : null}
            <ul className="space-y-2">
                {(query.data ?? []).map((location) => (
                    <li
                        key={location.id}
                        className="flex flex-wrap items-center justify-between gap-2 rounded-tl-md border border-tl-border px-3 py-2"
                    >
                        <div>
                            <p className="font-medium text-tl-text">
                                {location.name}
                                {location.is_default ? (
                                    <span className="ml-2 text-xs text-tl-accent">Default</span>
                                ) : null}
                            </p>
                            {location.address ? (
                                <p className="text-xs text-tl-muted">{location.address}</p>
                            ) : null}
                        </div>
                        <div className="flex gap-2">
                            {!location.is_default ? (
                                <Button
                                    type="button"
                                    variant="secondary"
                                    className="!px-2 !py-1 text-xs"
                                    busy={defaultMutation.isPending}
                                    onClick={() => defaultMutation.mutate(location.id)}
                                >
                                    Set default
                                </Button>
                            ) : null}
                            <Button
                                type="button"
                                variant="danger"
                                className="!px-2 !py-1 text-xs"
                                busy={deleteMutation.isPending}
                                onClick={() => deleteMutation.mutate(location.id)}
                            >
                                Delete
                            </Button>
                        </div>
                    </li>
                ))}
            </ul>
            <form
                className="grid gap-3 sm:grid-cols-2"
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    createMutation.mutate();
                }}
            >
                <TextField
                    label="Name"
                    name="location_name"
                    value={name}
                    onChange={(e) => setName(e.target.value)}
                    required
                />
                <TextField
                    label="Address"
                    name="location_address"
                    value={address}
                    onChange={(e) => setAddress(e.target.value)}
                />
                <div className="sm:col-span-2">
                    <Button type="submit" busy={createMutation.isPending} busyLabel="Adding…">
                        Add location
                    </Button>
                </div>
            </form>
        </section>
    );
}

