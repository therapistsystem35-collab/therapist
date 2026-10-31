import { useState, type FormEvent } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Alert, FormModal, TextField } from '../ui';
import { ApiError } from '../../lib/api/errors';
import { createPhysioPatient } from '../../lib/physio/patientsApi';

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
};

export function CreatePatientModal({ open, onClose }: CreatePatientModalProps) {
    const queryClient = useQueryClient();
    const [form, setForm] = useState(emptyForm);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | undefined>();
    const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});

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
            await createPhysioPatient({
                first_name: form.first_name.trim(),
                last_name: form.last_name.trim(),
                middle_name: form.middle_name.trim() || undefined,
                phone: form.phone.trim(),
                email: form.email.trim() || undefined,
                is_clinic_patient: true,
            });
            await queryClient.invalidateQueries({ queryKey: ['physio', 'patients'] });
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
            });
        } finally {
            setBusy(false);
        }
    }

    return (
        <FormModal
            open={open}
            title="Add patient"
            description="Creates a patient on your caseload."
            onClose={close}
            onSubmit={onSubmit}
            busy={busy}
            submitLabel="Create patient"
            busyLabel="Creating…"
        >
            {error ? <Alert tone="danger">{error}</Alert> : null}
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
                error={fieldErrors.phone || undefined}
                hint="Lebanese mobile"
                required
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
