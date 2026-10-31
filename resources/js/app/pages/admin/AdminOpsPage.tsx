import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useState, type FormEvent } from 'react';
import { useParams } from 'react-router-dom';
import { AdminOpsNav } from '../../components/admin/AdminOpsNav';
import { Alert, Button, Loading, PageHeader, TextField } from '../../components/ui';
import { ApiError } from '../../lib/api/errors';
import {
    broadcastOpsNotification,
    clearOpsErrors,
    createOpsAdmin,
    fetchOpsList,
    fetchOpsSettings,
    updateOpsSettings,
} from '../../lib/admin/opsApi';

const SECTIONS: Record<string, { title: string; description: string; listPath?: string }> = {
    settings: {
        title: 'Platform settings',
        description: 'Maintenance, purchase, waiting list, and activation limits.',
    },
    broadcast: {
        title: 'Broadcast notifications',
        description: 'Send a notification to an audience.',
    },
    admins: { title: 'Admins', description: 'Admin user directory.', listPath: 'admins' },
    plans: { title: 'Subscription plans', description: 'Plan catalog.', listPath: 'plans' },
    expenses: { title: 'Company expenses', description: 'Expense ledger.', listPath: 'expenses' },
    leads: { title: 'Therapist leads', description: 'Inbound leads.', listPath: 'leads' },
    contacts: { title: 'Contact submissions', description: 'Public contact form inbox.', listPath: 'contacts' },
    storage: { title: 'Storage usage', description: 'Therapist storage overview.', listPath: 'storage' },
    'ai-usage': { title: 'AI usage', description: 'Case brief usage summary.', listPath: 'ai-usage' },
    activity: { title: 'Activity log', description: 'Recent audit events.', listPath: 'activity' },
    errors: { title: 'System errors', description: 'Captured exceptions.', listPath: 'errors' },
    blog: { title: 'Blog', description: 'Blog posts.', listPath: 'blog' },
};

export function AdminOpsPage() {
    const { section = 'settings' } = useParams();
    const meta = SECTIONS[section] ?? SECTIONS.settings;

    return (
        <div className="space-y-4">
            <PageHeader title={meta.title} description={meta.description} />
            <AdminOpsNav />
            {section === 'settings' ? <SettingsPanel /> : null}
            {section === 'broadcast' ? <BroadcastPanel /> : null}
            {section === 'admins' ? <AdminsPanel /> : null}
            {meta.listPath && section !== 'admins' ? <ListPanel path={meta.listPath} /> : null}
            {section === 'errors' ? <ErrorsActions /> : null}
        </div>
    );
}

function SettingsPanel() {
    const queryClient = useQueryClient();
    const query = useQuery({ queryKey: ['admin', 'ops', 'settings'], queryFn: fetchOpsSettings });
    const [form, setForm] = useState({
        maintenance_mode: false,
        plans_purchase_enabled: true,
        waiting_list_enabled: true,
        whatsapp_reminders_enabled: true,
    });

    useEffect(() => {
        if (!query.data) {
            return;
        }
        setForm({
            maintenance_mode: Boolean(query.data.maintenance_mode),
            plans_purchase_enabled: Boolean(query.data.plans_purchase_enabled),
            waiting_list_enabled: Boolean(query.data.waiting_list_enabled),
            whatsapp_reminders_enabled: Boolean(query.data.whatsapp_reminders_enabled),
        });
    }, [query.data]);

    const mutation = useMutation({
        mutationFn: () => updateOpsSettings('general', form),
        onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['admin', 'ops', 'settings'] }),
    });

    if (query.isLoading) {
        return <Loading label="Loading settings…" />;
    }

    return (
        <form
            className="space-y-3 rounded-tl-lg border border-tl-border bg-tl-surface p-4"
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                mutation.mutate();
            }}
        >
            {(
                [
                    ['maintenance_mode', 'Maintenance mode'],
                    ['plans_purchase_enabled', 'Plans purchase enabled'],
                    ['waiting_list_enabled', 'Waiting list enabled'],
                    ['whatsapp_reminders_enabled', 'WhatsApp reminders enabled'],
                ] as const
            ).map(([key, label]) => (
                <label key={key} className="flex items-center gap-2 text-sm text-tl-text">
                    <input
                        type="checkbox"
                        checked={form[key]}
                        onChange={(e) => setForm((current) => ({ ...current, [key]: e.target.checked }))}
                    />
                    {label}
                </label>
            ))}
            <Button type="submit" busy={mutation.isPending}>
                Save settings
            </Button>
        </form>
    );
}

function BroadcastPanel() {
    const [title, setTitle] = useState('');
    const [body, setBody] = useState('');
    const [audience, setAudience] = useState('all_therapists');
    const mutation = useMutation({
        mutationFn: () => broadcastOpsNotification({ title, body, audience }),
        onSuccess: () => {
            setTitle('');
            setBody('');
        },
    });

    return (
        <form
            className="space-y-3 rounded-tl-lg border border-tl-border bg-tl-surface p-4"
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                mutation.mutate();
            }}
        >
            <TextField label="Title" name="title" value={title} onChange={(e) => setTitle(e.target.value)} required />
            <label className="block text-sm font-medium text-tl-text" htmlFor="broadcast_body">
                Body
            </label>
            <textarea
                id="broadcast_body"
                className="w-full rounded-tl-md border border-tl-border bg-tl-bg px-3 py-2 text-sm"
                rows={4}
                value={body}
                onChange={(e) => setBody(e.target.value)}
                required
            />
            <label className="block text-sm font-medium text-tl-text" htmlFor="audience">
                Audience
            </label>
            <select
                id="audience"
                className="rounded-tl-md border border-tl-border bg-tl-bg px-3 py-2 text-sm"
                value={audience}
                onChange={(e) => setAudience(e.target.value)}
            >
                <option value="all_users">All users</option>
                <option value="all_therapists">All therapists</option>
                <option value="all_patients">All patients</option>
            </select>
            {mutation.error instanceof ApiError ? (
                <Alert tone="danger" title="Broadcast failed">
                    {mutation.error.message}
                </Alert>
            ) : null}
            {mutation.isSuccess ? (
                <Alert tone="success" title="Queued">
                    Broadcast enqueued.
                </Alert>
            ) : null}
            <Button type="submit" busy={mutation.isPending}>
                Send broadcast
            </Button>
        </form>
    );
}

function AdminsPanel() {
    const queryClient = useQueryClient();
    const listQuery = useQuery({
        queryKey: ['admin', 'ops', 'admins'],
        queryFn: () => fetchOpsList('admins'),
    });
    const [form, setForm] = useState({
        first_name: '',
        last_name: '',
        email: '',
        phone: '',
        password: '',
    });
    const createMutation = useMutation({
        mutationFn: () => createOpsAdmin(form),
        onSuccess: () => {
            setForm({ first_name: '', last_name: '', email: '', phone: '', password: '' });
            void queryClient.invalidateQueries({ queryKey: ['admin', 'ops', 'admins'] });
        },
    });

    return (
        <div className="space-y-4">
            <ListPanel path="admins" />
            <form
                className="grid gap-3 rounded-tl-lg border border-tl-border bg-tl-surface p-4 sm:grid-cols-2"
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    createMutation.mutate();
                }}
            >
                <h2 className="sm:col-span-2 text-sm font-semibold text-tl-text">Add admin</h2>
                {(
                    [
                        ['first_name', 'First name'],
                        ['last_name', 'Last name'],
                        ['email', 'Email'],
                        ['phone', 'Phone'],
                        ['password', 'Password'],
                    ] as const
                ).map(([key, label]) => (
                    <TextField
                        key={key}
                        label={label}
                        name={key}
                        type={key === 'password' ? 'password' : 'text'}
                        value={form[key]}
                        onChange={(e) => setForm((current) => ({ ...current, [key]: e.target.value }))}
                        required
                    />
                ))}
                <div className="sm:col-span-2">
                    <Button type="submit" busy={createMutation.isPending}>
                        Create admin
                    </Button>
                </div>
                {listQuery.isError ? null : null}
            </form>
        </div>
    );
}

function ListPanel({ path }: { path: string }) {
    const query = useQuery({
        queryKey: ['admin', 'ops', path],
        queryFn: () => fetchOpsList(path),
    });

    if (query.isLoading) {
        return <Loading label="Loading…" />;
    }

    if (query.error instanceof ApiError) {
        return (
            <Alert tone="danger" title="Could not load">
                {query.error.message}
            </Alert>
        );
    }

    const rows = query.data ?? [];
    if (path === 'ai-usage' && !Array.isArray(rows)) {
        return (
            <pre className="overflow-auto rounded-tl-lg border border-tl-border bg-tl-surface p-4 text-xs">
                {JSON.stringify(query.data, null, 2)}
            </pre>
        );
    }

    // ai-usage returns an object, not an array — handle via typed fetch
    if (!Array.isArray(rows)) {
        return (
            <pre className="overflow-auto rounded-tl-lg border border-tl-border bg-tl-surface p-4 text-xs">
                {JSON.stringify(rows, null, 2)}
            </pre>
        );
    }

    return (
        <ul className="divide-y divide-tl-border rounded-tl-lg border border-tl-border bg-tl-surface text-sm">
            {rows.length === 0 ? (
                <li className="px-3 py-3 text-tl-muted">No rows.</li>
            ) : (
                rows.map((row, index) => {
                    const record = row as Record<string, unknown>;
                    const label = String(
                        record.name ??
                            record.title ??
                            record.payee ??
                            record.action ??
                            record.email ??
                            record.message ??
                            `Row ${index + 1}`,
                    );

                    return (
                        <li key={String(record.id ?? index)} className="px-3 py-2 text-tl-text">
                            {label}
                        </li>
                    );
                })
            )}
        </ul>
    );
}

function ErrorsActions() {
    const queryClient = useQueryClient();
    const mutation = useMutation({
        mutationFn: clearOpsErrors,
        onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['admin', 'ops', 'errors'] }),
    });

    return (
        <Button type="button" variant="danger" busy={mutation.isPending} onClick={() => mutation.mutate()}>
            Clear all errors
        </Button>
    );
}
