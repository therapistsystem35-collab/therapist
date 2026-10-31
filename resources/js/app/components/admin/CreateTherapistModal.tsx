import { useState, type FormEvent } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Alert, FormModal, SelectField, TextField } from '../ui';
import { ApiError } from '../../lib/api/errors';
import {
    createAdminTherapist,
    fetchAdminPlanOptions,
} from '../../lib/admin/therapistsApi';

type CreateTherapistModalProps = {
    open: boolean;
    onClose: () => void;
};

const emptyForm = {
    first_name: '',
    last_name: '',
    middle_name: '',
    email: '',
    phone: '',
    plan_id: '',
    duration_months: '1',
};

export function CreateTherapistModal({ open, onClose }: CreateTherapistModalProps) {
    const queryClient = useQueryClient();
    const [form, setForm] = useState(emptyForm);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | undefined>();
    const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});

    const plansQuery = useQuery({
        queryKey: ['admin', 'plans'],
        queryFn: fetchAdminPlanOptions,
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
            await createAdminTherapist({
                first_name: form.first_name.trim(),
                last_name: form.last_name.trim(),
                middle_name: form.middle_name.trim() || undefined,
                email: form.email.trim() || undefined,
                phone: form.phone.trim(),
                plan_id: Number(form.plan_id),
                duration_months: Number(form.duration_months),
            });
            await queryClient.invalidateQueries({ queryKey: ['admin', 'therapists'] });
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
                plan_id: apiError.firstError('plan_id') ?? '',
                duration_months: apiError.firstError('duration_months') ?? '',
            });
        } finally {
            setBusy(false);
        }
    }

    const planOptions = [
        { value: '', label: 'Select plan' },
        ...(plansQuery.data ?? []).map((plan) => ({
            value: String(plan.id),
            label: plan.name,
        })),
    ];

    return (
        <FormModal
            open={open}
            title="Add therapist"
            description="Creates a therapist account with a subscription plan."
            onClose={close}
            onSubmit={onSubmit}
            busy={busy}
            submitLabel="Create therapist"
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
                label="Phone"
                name="phone"
                value={form.phone}
                onChange={(e) => setForm((current) => ({ ...current, phone: e.target.value }))}
                error={fieldErrors.phone || undefined}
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
            <SelectField
                label="Plan"
                name="plan_id"
                value={form.plan_id}
                onChange={(e) => setForm((current) => ({ ...current, plan_id: e.target.value }))}
                options={planOptions}
                error={fieldErrors.plan_id || undefined}
                required
            />
            <SelectField
                label="Duration"
                name="duration_months"
                value={form.duration_months}
                onChange={(e) =>
                    setForm((current) => ({ ...current, duration_months: e.target.value }))
                }
                options={[
                    { value: '1', label: '1 month' },
                    { value: '12', label: '12 months' },
                ]}
                error={fieldErrors.duration_months || undefined}
            />
        </FormModal>
    );
}
