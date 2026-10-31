import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useState, type FormEvent } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { Alert, Button, Loading, PageHeader, TextField } from '../../components/ui';
import { ApiError } from '../../lib/api/errors';
import {
    deleteAdminPatient,
    fetchAdminPatient,
    unlinkAdminPatient,
    updateAdminPatient,
} from '../../lib/admin/detailApi';

export function PatientDetailPage() {
    const { patientId = '' } = useParams();
    const navigate = useNavigate();
    const queryClient = useQueryClient();
    const query = useQuery({
        queryKey: ['admin', 'patient', patientId],
        queryFn: () => fetchAdminPatient(patientId),
        enabled: patientId !== '',
    });

    const [form, setForm] = useState({
        first_name: '',
        last_name: '',
        middle_name: '',
        email: '',
        phone: '',
        date_of_birth: '',
        gender: '',
    });

    useEffect(() => {
        if (!query.data) {
            return;
        }
        setForm({
            first_name: query.data.first_name,
            last_name: query.data.last_name,
            middle_name: query.data.middle_name ?? '',
            email: query.data.email ?? '',
            phone: query.data.phone ?? '',
            date_of_birth: query.data.date_of_birth ?? '',
            gender: query.data.gender ?? '',
        });
    }, [query.data]);

    const saveMutation = useMutation({
        mutationFn: () => updateAdminPatient(patientId, form),
        onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['admin', 'patient', patientId] }),
    });

    const unlinkMutation = useMutation({
        mutationFn: () => unlinkAdminPatient(patientId),
        onSuccess: () => navigate('/admin/patients'),
    });

    const deleteMutation = useMutation({
        mutationFn: () => deleteAdminPatient(patientId),
        onSuccess: () => navigate('/admin/patients'),
    });

    if (query.isLoading) {
        return <Loading label="Loading patient…" />;
    }

    if (query.error || !query.data) {
        return (
            <Alert tone="danger" title="Could not load patient">
                {query.error instanceof ApiError ? query.error.message : 'Not found'}
            </Alert>
        );
    }

    return (
        <div className="space-y-6">
            <PageHeader
                title={`${query.data.first_name} ${query.data.last_name}`}
                description="Edit patient identity and run destructive actions."
                actions={
                    <Link to="/admin/patients" className="text-sm text-tl-accent hover:underline">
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
                    label="Middle name"
                    name="middle_name"
                    value={form.middle_name}
                    onChange={(e) => setForm((current) => ({ ...current, middle_name: e.target.value }))}
                />
                <TextField
                    label="Phone"
                    name="phone"
                    value={form.phone}
                    onChange={(e) => setForm((current) => ({ ...current, phone: e.target.value }))}
                />
                <TextField
                    label="Email"
                    name="email"
                    value={form.email}
                    onChange={(e) => setForm((current) => ({ ...current, email: e.target.value }))}
                />
                <TextField
                    label="Date of birth"
                    name="date_of_birth"
                    type="date"
                    value={form.date_of_birth}
                    onChange={(e) => setForm((current) => ({ ...current, date_of_birth: e.target.value }))}
                />
                <div className="sm:col-span-2 flex flex-wrap gap-2">
                    <Button type="submit" busy={saveMutation.isPending} busyLabel="Saving…">
                        Save changes
                    </Button>
                    <Button
                        type="button"
                        variant="secondary"
                        busy={unlinkMutation.isPending}
                        onClick={() => {
                            if (window.confirm('Unlink this patient from therapists?')) {
                                unlinkMutation.mutate();
                            }
                        }}
                    >
                        Unlink
                    </Button>
                    <Button
                        type="button"
                        variant="danger"
                        busy={deleteMutation.isPending}
                        onClick={() => {
                            if (window.confirm('Hard-delete this patient permanently?')) {
                                deleteMutation.mutate();
                            }
                        }}
                    >
                        Delete
                    </Button>
                </div>
            </form>
        </div>
    );
}
