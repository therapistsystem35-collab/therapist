import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useEffect, useState, type FormEvent } from 'react';
import { ApiError } from '../../lib/api/errors';
import {
    CASE_BODY_AREAS,
    createPatientCase,
    type CreateCasePayload,
} from '../../lib/physio/casesApi';
import { FormFieldError, FormModal, SelectField, TextField } from '../ui';

type CreateCaseModalProps = {
    open: boolean;
    patientId: string;
    onClose: () => void;
};

type FormState = {
    title: string;
    body_area: string;
    injury_date: string;
    injury_type: string;
    severity: string;
    cause: string;
    diagnose: string;
    notes: string;
};

const emptyForm = (): FormState => ({
    title: '',
    body_area: 'Knee',
    injury_date: new Date().toISOString().slice(0, 10),
    injury_type: '',
    severity: '',
    cause: '',
    diagnose: '',
    notes: '',
});

export function CreateCaseModal({ open, patientId, onClose }: CreateCaseModalProps) {
    const queryClient = useQueryClient();
    const [form, setForm] = useState<FormState>(emptyForm);

    useEffect(() => {
        if (open) {
            setForm(emptyForm());
        }
    }, [open]);

    const mutation = useMutation({
        mutationFn: (payload: CreateCasePayload) => createPatientCase(patientId, payload),
        onSuccess: () => {
            void queryClient.invalidateQueries({ queryKey: ['physio', 'cases', patientId] });
            onClose();
        },
    });

    const fieldError = (field: string): string | undefined => {
        if (!(mutation.error instanceof ApiError)) {
            return undefined;
        }

        return mutation.error.firstError(field);
    };

    const onSubmit = (event: FormEvent) => {
        event.preventDefault();
        mutation.mutate({
            title: form.title,
            body_area: form.body_area,
            injury_date: form.injury_date,
            injury_type: form.injury_type.trim() || null,
            severity: form.severity || null,
            cause: form.cause.trim() || null,
            diagnose: form.diagnose.trim() || null,
            notes: form.notes.trim() || null,
        });
    };

    return (
        <FormModal
            open={open}
            title="Open case"
            description="Create a new injury case for this patient."
            onClose={() => {
                if (!mutation.isPending) {
                    mutation.reset();
                    onClose();
                }
            }}
            onSubmit={onSubmit}
            busy={mutation.isPending}
            submitLabel="Open case"
            busyLabel="Saving…"
        >
            <TextField
                label="Title"
                name="title"
                value={form.title}
                onChange={(e) => setForm({ ...form, title: e.target.value })}
                error={fieldError('title')}
                required
            />
            <div className="grid gap-3 sm:grid-cols-2">
                <SelectField
                    label="Body area"
                    name="body_area"
                    value={form.body_area}
                    onChange={(e) => setForm({ ...form, body_area: e.target.value })}
                    error={fieldError('body_area')}
                    options={CASE_BODY_AREAS.map((area) => ({ value: area, label: area }))}
                />
                <TextField
                    label="Injury date"
                    name="injury_date"
                    type="date"
                    value={form.injury_date}
                    onChange={(e) => setForm({ ...form, injury_date: e.target.value })}
                    error={fieldError('injury_date')}
                    required
                />
                <SelectField
                    label="Severity"
                    name="severity"
                    value={form.severity}
                    onChange={(e) => setForm({ ...form, severity: e.target.value })}
                    error={fieldError('severity')}
                    options={[
                        { value: '', label: 'Not set' },
                        { value: 'mild', label: 'Mild' },
                        { value: 'moderate', label: 'Moderate' },
                        { value: 'severe', label: 'Severe' },
                    ]}
                />
                <TextField
                    label="Injury type"
                    name="injury_type"
                    value={form.injury_type}
                    onChange={(e) => setForm({ ...form, injury_type: e.target.value })}
                    error={fieldError('injury_type')}
                />
            </div>
            <TextField
                label="Cause"
                name="cause"
                value={form.cause}
                onChange={(e) => setForm({ ...form, cause: e.target.value })}
                error={fieldError('cause')}
            />
            <TextField
                label="Diagnosis"
                name="diagnose"
                value={form.diagnose}
                onChange={(e) => setForm({ ...form, diagnose: e.target.value })}
                error={fieldError('diagnose')}
            />
            <TextField
                label="Notes"
                name="notes"
                value={form.notes}
                onChange={(e) => setForm({ ...form, notes: e.target.value })}
                error={fieldError('notes')}
            />
            {mutation.error instanceof ApiError &&
            Object.keys(mutation.error.fieldErrors).length === 0 ? (
                <FormFieldError message={mutation.error.message} />
            ) : null}
        </FormModal>
    );
}
