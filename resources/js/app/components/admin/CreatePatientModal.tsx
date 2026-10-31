import { useState, type FormEvent } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Alert, FormModal, SelectField, TextField } from '../ui';
import { ApiError } from '../../lib/api/errors';
import {
    createAdminPatient,
    fetchAdminTherapistOptions,
} from '../../lib/admin/patientsApi';

type CreatePatientModalProps = {
    open: boolean;
    onClose: () => void;
};

const emptyForm = {
    first_name: '',
    last_name: '',
    middle_name: '',
    phone: '',
    email: '',
    date_of_birth: '',
    gender: 'male',
    therapist_id: '',
};

export function CreateAdminPatientModal({ open, onClose }: CreatePatientModalProps) {
    const queryClient = useQueryClient();
    const [form, setForm] = useState(emptyForm);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | undefined>();
    const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});

    const therapistsQuery = useQuery({
        queryKey: ['admin', 'therapist-options'],
        queryFn: fetchAdminTherapistOptions,
        enabled: open,
        staleTime: 60_000,
    });

    function close() {
        if (busy) {
            return;
        }

        setForm(emptyForm);
        setError(undefined);
        setFieldErrors({});
        onClose();
    }

    async function onSubmit(event: FormEvent) {
        event.preventDefault();
        setBusy(true);
        setError(undefined);
        setFieldErrors({});

        try {
            await createAdminPatient({
                first_name: form.first_name.trim(),
                last_name: form.last_name.trim(),
                middle_name: form.middle_name.trim() || undefined,
                phone: form.phone.trim(),
                email: form.email.trim() || undefined,
                date_of_birth: form.date_of_birth,
                gender: form.gender,
                therapist_id: form.therapist_id,
                is_clinic_patient: true,
            });
            await queryClient.invalidateQueries({ queryKey: ['admin', 'patients'] });
            setForm(emptyForm);
            setError(undefined);
            setFieldErrors({});
            onClose();
        } catch (err) {
            const apiError = err instanceof ApiError ? err : new ApiError('Create failed', 0);
            setError(apiError.message);
            setFieldErrors({
                first_name: apiError.firstError('first_name') ?? '',
                last_name: apiError.firstError('last_name') ?? '',
                phone: apiError.firstError('phone') ?? '',
                email: apiError.firstError('email') ?? '',
                date_of_birth: apiError.firstError('date_of_birth') ?? '',
                gender: apiError.firstError('gender') ?? '',
                therapist_id: apiError.firstError('therapist_id') ?? '',
            });
        } finally {
            setBusy(false);
        }
    }

    const therapistOptions = [
        { value: '', label: 'Select therapist' },
        ...(therapistsQuery.data ?? []).map((row) => ({
            value: row.id,
            label: row.name,
        })),
    ];

    return (
        <FormModal
            open={open}
            title="Add patient"
            description="Creates a patient and links them to a therapist."
            onClose={close}
            onSubmit={onSubmit}
            busy={busy}
            submitLabel="Create patient"
            busyLabel="Creating…"
        >
            {error ? <Alert tone="danger">{error}</Alert> : null}
            <SelectField
                label="Therapist"
                name="therapist_id"
                value={form.therapist_id}
                onChange={(e) => setForm((current) => ({ ...current, therapist_id: e.target.value }))}
                options={therapistOptions}
                error={fieldErrors.therapist_id || undefined}
                required
            />
            <TextField
                label="First name"
                name="first_name"
                value={form.first_name}
                onChange={(e) => setForm((current) => ({ ...current, first_name: e.target.value }))}
                error={fieldErrors.first_name || undefined}
                required
            />
            <TextField
                label="Last name"
                name="last_name"
                value={form.last_name}
                onChange={(e) => setForm((current) => ({ ...current, last_name: e.target.value }))}
                error={fieldErrors.last_name || undefined}
                required
            />
            <TextField
                label="Phone"
                name="phone"
                value={form.phone}
                onChange={(e) => setForm((current) => ({ ...current, phone: e.target.value }))}
                error={fieldErrors.phone || undefined}
                required
            />
            <TextField
                label="Date of birth"
                name="date_of_birth"
                type="date"
                value={form.date_of_birth}
                onChange={(e) =>
                    setForm((current) => ({ ...current, date_of_birth: e.target.value }))
                }
                error={fieldErrors.date_of_birth || undefined}
                required
            />
            <SelectField
                label="Gender"
                name="gender"
                value={form.gender}
                onChange={(e) => setForm((current) => ({ ...current, gender: e.target.value }))}
                options={[
                    { value: 'male', label: 'Male' },
                    { value: 'female', label: 'Female' },
                ]}
                error={fieldErrors.gender || undefined}
            />
            <TextField
                label="Email"
                name="email"
                type="email"
                value={form.email}
                onChange={(e) => setForm((current) => ({ ...current, email: e.target.value }))}
                error={fieldErrors.email || undefined}
            />
        </FormModal>
    );
}
