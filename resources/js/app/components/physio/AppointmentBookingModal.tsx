import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useState, type FormEvent } from 'react';
import { ApiError } from '../../lib/api/errors';
import {
    createAppointment,
    fetchTherapistLocations,
    updateAppointment,
    type AppointmentDetail,
    type AppointmentWritePayload,
} from '../../lib/physio/appointmentsApi';
import { fetchPhysioPatients } from '../../lib/physio/patientsApi';
import { FormFieldError, FormModal, SelectField, TextField } from '../ui';

type AppointmentBookingModalProps = {
    open: boolean;
    onClose: () => void;
    /** Prefill for create from calendar slot */
    initial?: { date: string; time: string } | null;
    /** Edit existing */
    editing?: AppointmentDetail | null;
    /** Lock patient (patient chain) */
    lockedPatientId?: string | null;
    lockedPatientName?: string | null;
};

type FormState = {
    date: string;
    time: string;
    duration: string;
    type: string;
    location_type: string;
    therapist_location_id: string;
    notes: string;
    patient_id: string;
    guest_patient_name: string;
    patient_mode: 'list' | 'guest';
};

const emptyForm = (): FormState => ({
    date: new Date().toISOString().slice(0, 10),
    time: '09:00',
    duration: '45',
    type: 'followup',
    location_type: 'clinic',
    therapist_location_id: '',
    notes: '',
    patient_id: '',
    guest_patient_name: '',
    patient_mode: 'list',
});

export function AppointmentBookingModal({
    open,
    onClose,
    initial = null,
    editing = null,
    lockedPatientId = null,
    lockedPatientName = null,
}: AppointmentBookingModalProps) {
    const queryClient = useQueryClient();
    const [form, setForm] = useState<FormState>(emptyForm);
    const isEdit = editing !== null;

    const locationsQuery = useQuery({
        queryKey: ['physio', 'appointments', 'locations'],
        queryFn: fetchTherapistLocations,
        enabled: open,
    });

    const patientsQuery = useQuery({
        queryKey: ['physio', 'patients', 'booking-options'],
        queryFn: () =>
            fetchPhysioPatients({
                search: '',
                case: 'all',
                account: 'all',
                practice: 'all',
                cursor: null,
            }),
        enabled: open && !lockedPatientId,
    });

    useEffect(() => {
        if (!open) {
            return;
        }

        if (editing) {
            setForm({
                date: editing.date,
                time: editing.time,
                duration: String(editing.duration_minutes),
                type: editing.type,
                location_type: editing.location_type,
                therapist_location_id: editing.therapist_location_id ?? '',
                notes: editing.notes,
                patient_id: editing.patient_id ?? '',
                guest_patient_name: editing.is_guest ? editing.patient_name : '',
                patient_mode: editing.is_guest ? 'guest' : 'list',
            });

            return;
        }

        const next = emptyForm();
        if (initial) {
            next.date = initial.date;
            next.time = initial.time;
        }
        if (lockedPatientId) {
            next.patient_id = lockedPatientId;
            next.patient_mode = 'list';
        }
        const defaultLoc = locationsQuery.data?.meta.default_location_id;
        if (defaultLoc) {
            next.therapist_location_id = defaultLoc;
        }
        setForm(next);
    }, [open, editing, initial, lockedPatientId, locationsQuery.data?.meta.default_location_id]);

    const mutation = useMutation({
        mutationFn: async (payload: AppointmentWritePayload) => {
            if (isEdit && editing) {
                return updateAppointment(editing.id, { ...payload, update_patient: !lockedPatientId });
            }

            return createAppointment(payload);
        },
        onSuccess: () => {
            void queryClient.invalidateQueries({ queryKey: ['physio', 'appointments'] });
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
        const payload: AppointmentWritePayload = {
            date: form.date,
            time: form.time,
            duration: Number(form.duration),
            type: form.type,
            location_type: form.location_type,
            therapist_location_id:
                form.location_type === 'clinic' ? form.therapist_location_id || null : null,
            notes: form.notes.trim() === '' ? null : form.notes.trim(),
            patient_id:
                form.patient_mode === 'list' || lockedPatientId
                    ? form.patient_id || lockedPatientId
                    : null,
            guest_patient_name:
                !lockedPatientId && form.patient_mode === 'guest'
                    ? form.guest_patient_name
                    : null,
        };
        mutation.mutate(payload);
    };

    const patientOptions = (patientsQuery.data?.data ?? []).map((row) => ({
        value: row.id,
        label: row.name,
    }));

    const locationOptions = (locationsQuery.data?.data ?? []).map((row) => ({
        value: row.id,
        label: row.name,
    }));

    return (
        <FormModal
            open={open}
            title={isEdit ? 'Edit appointment' : 'Book appointment'}
            description={
                lockedPatientName
                    ? `Booking for ${lockedPatientName}`
                    : 'Create or update a schedule slot.'
            }
            onClose={() => {
                if (!mutation.isPending) {
                    mutation.reset();
                    onClose();
                }
            }}
            onSubmit={onSubmit}
            busy={mutation.isPending}
            submitLabel={isEdit ? 'Save changes' : 'Book'}
            busyLabel={isEdit ? 'Saving…' : 'Booking…'}
        >
            <div className="grid gap-3 sm:grid-cols-2">
                <TextField
                    label="Date"
                    name="date"
                    type="date"
                    value={form.date}
                    onChange={(e) => setForm({ ...form, date: e.target.value })}
                    error={fieldError('date')}
                    required
                />
                <TextField
                    label="Time"
                    name="time"
                    type="time"
                    value={form.time}
                    onChange={(e) => setForm({ ...form, time: e.target.value })}
                    error={fieldError('time')}
                    required
                />
                <SelectField
                    label="Duration"
                    name="duration"
                    value={form.duration}
                    onChange={(e) => setForm({ ...form, duration: e.target.value })}
                    error={fieldError('duration')}
                    options={[
                        { value: '30', label: '30 min' },
                        { value: '45', label: '45 min' },
                        { value: '60', label: '60 min' },
                        { value: '90', label: '90 min' },
                    ]}
                />
                <SelectField
                    label="Type"
                    name="type"
                    value={form.type}
                    onChange={(e) => setForm({ ...form, type: e.target.value })}
                    error={fieldError('type')}
                    options={[
                        { value: 'initial', label: 'Initial' },
                        { value: 'followup', label: 'Follow-up' },
                        { value: 'reassessment', label: 'Re-assessment' },
                        { value: 'discharge', label: 'Discharge' },
                    ]}
                />
                <SelectField
                    label="Location type"
                    name="location_type"
                    value={form.location_type}
                    onChange={(e) => setForm({ ...form, location_type: e.target.value })}
                    error={fieldError('location_type')}
                    options={[
                        { value: 'clinic', label: 'Clinic' },
                        { value: 'private', label: 'Private' },
                    ]}
                />
                {form.location_type === 'clinic' ? (
                    <SelectField
                        label="Clinic location"
                        name="therapist_location_id"
                        value={form.therapist_location_id}
                        onChange={(e) => setForm({ ...form, therapist_location_id: e.target.value })}
                        error={fieldError('therapist_location_id')}
                        options={[
                            { value: '', label: 'Select location' },
                            ...locationOptions,
                        ]}
                    />
                ) : null}
            </div>

            {!lockedPatientId ? (
                <div className="space-y-3">
                    <SelectField
                        label="Patient source"
                        name="patient_mode"
                        value={form.patient_mode}
                        onChange={(e) =>
                            setForm({
                                ...form,
                                patient_mode: e.target.value as 'list' | 'guest',
                            })
                        }
                        options={[
                            { value: 'list', label: 'Existing patient' },
                            { value: 'guest', label: 'Walk-in name' },
                        ]}
                    />
                    {form.patient_mode === 'list' ? (
                        <SelectField
                            label="Patient"
                            name="patient_id"
                            value={form.patient_id}
                            onChange={(e) => setForm({ ...form, patient_id: e.target.value })}
                            error={fieldError('patient_id')}
                            options={[
                                { value: '', label: 'Select patient' },
                                ...patientOptions,
                            ]}
                        />
                    ) : (
                        <TextField
                            label="Walk-in name"
                            name="guest_patient_name"
                            value={form.guest_patient_name}
                            onChange={(e) => setForm({ ...form, guest_patient_name: e.target.value })}
                            error={fieldError('guest_patient_name') ?? fieldError('newPatient')}
                        />
                    )}
                </div>
            ) : null}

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
