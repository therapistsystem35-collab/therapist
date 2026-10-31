import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useState, type FormEvent } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { Alert, Button, Loading, PageHeader, TextField } from '../../components/ui';
import { ApiError } from '../../lib/api/errors';
import {
    deleteAdminTherapist,
    fetchAdminTherapist,
    toggleAdminTherapistStatus,
    updateAdminTherapist,
} from '../../lib/admin/detailApi';

export function TherapistDetailPage() {
    const { therapistId = '' } = useParams();
    const navigate = useNavigate();
    const queryClient = useQueryClient();
    const query = useQuery({
        queryKey: ['admin', 'therapist', therapistId],
        queryFn: () => fetchAdminTherapist(therapistId),
        enabled: therapistId !== '',
    });

    const [form, setForm] = useState({
        first_name: '',
        last_name: '',
        email: '',
        phone: '',
        license_nb: '',
        clinic_address: '',
    });

    useEffect(() => {
        if (!query.data) {
            return;
        }
        const parts = query.data.name.split(' ');
        setForm({
            first_name: parts[0] ?? '',
            last_name: parts.slice(1).join(' '),
            email: query.data.email ?? '',
            phone: query.data.phone ?? '',
            license_nb: query.data.license_nb ?? '',
            clinic_address: query.data.clinic_address ?? '',
        });
    }, [query.data]);

    const saveMutation = useMutation({
        mutationFn: () => updateAdminTherapist(therapistId, form),
        onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['admin', 'therapist', therapistId] }),
    });

    const statusMutation = useMutation({
        mutationFn: () => toggleAdminTherapistStatus(therapistId, !(query.data?.is_active ?? true)),
        onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['admin', 'therapist', therapistId] }),
    });

    const deleteMutation = useMutation({
        mutationFn: () => deleteAdminTherapist(therapistId),
        onSuccess: () => navigate('/admin/therapists'),
    });

    if (query.isLoading) {
        return <Loading label="Loading therapist…" />;
    }

    if (query.error || !query.data) {
        return (
            <Alert tone="danger" title="Could not load therapist">
                {query.error instanceof ApiError ? query.error.message : 'Not found'}
            </Alert>
        );
    }

    return (
        <div className="space-y-6">
            <PageHeader
                title={query.data.name}
                description="Edit therapist account and run destructive actions."
                actions={
                    <Link to="/admin/therapists" className="text-sm text-tl-accent hover:underline">
                        Back to list
                    </Link>
                }
            />

            <form
                className="grid gap-3 rounded-tl-lg border border-tl-border bg-tl-surface p-4 sm:grid-cols-2"
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    saveMutation.mutate();
                }}
            >
                <TextField
                    label="First name"
                    name="first_name"
                    value={form.first_name}
                    onChange={(e) => setForm((current) => ({ ...current, first_name: e.target.value }))}
                    required
                />
                <TextField
                    label="Last name"
                    name="last_name"
                    value={form.last_name}
                    onChange={(e) => setForm((current) => ({ ...current, last_name: e.target.value }))}
                    required
                />
                <TextField
                    label="Email"
                    name="email"
                    value={form.email}
                    onChange={(e) => setForm((current) => ({ ...current, email: e.target.value }))}
                />
                <TextField
                    label="Phone"
                    name="phone"
                    value={form.phone}
                    onChange={(e) => setForm((current) => ({ ...current, phone: e.target.value }))}
                />
                <TextField
                    label="License"
                    name="license_nb"
                    value={form.license_nb}
                    onChange={(e) => setForm((current) => ({ ...current, license_nb: e.target.value }))}
                />
                <TextField
                    label="Clinic address"
                    name="clinic_address"
                    value={form.clinic_address}
                    onChange={(e) => setForm((current) => ({ ...current, clinic_address: e.target.value }))}
                />
                <div className="sm:col-span-2 flex flex-wrap gap-2">
                    <Button type="submit" busy={saveMutation.isPending} busyLabel="Saving…">
                        Save changes
                    </Button>
                    <Button
                        type="button"
                        variant="secondary"
                        busy={statusMutation.isPending}
                        onClick={() => statusMutation.mutate()}
                    >
                        {query.data.is_active ? 'Suspend' : 'Activate'}
                    </Button>
                    <Button
                        type="button"
                        variant="danger"
                        busy={deleteMutation.isPending}
                        onClick={() => {
                            if (window.confirm('Delete this therapist permanently?')) {
                                deleteMutation.mutate();
                            }
                        }}
                    >
                        Delete
                    </Button>
                </div>
                {saveMutation.error instanceof ApiError ? (
                    <div className="sm:col-span-2">
                        <Alert tone="danger" title="Save failed">
                            {saveMutation.error.message}
                        </Alert>
                    </div>
                ) : null}
            </form>
        </div>
    );
}
