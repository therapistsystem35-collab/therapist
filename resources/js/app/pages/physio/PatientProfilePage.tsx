import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useState, type FormEvent } from 'react';
import { Link, useParams } from 'react-router-dom';
import { Alert, Button, Loading, PageHeader, TextField } from '../../components/ui';
import { ApiError } from '../../lib/api/errors';
import { fetchPatientProfile, updatePatientProfile } from '../../lib/physio/libraryApi';

export function PatientProfilePage() {
    const { patientId = '' } = useParams();
    const queryClient = useQueryClient();
    const query = useQuery({
        queryKey: ['physio', 'patient-profile', patientId],
        queryFn: () => fetchPatientProfile(patientId),
        enabled: patientId !== '',
    });

    const [form, setForm] = useState({
        first_name: '',
        middle_name: '',
        last_name: '',
        phone: '',
        date_of_birth: '',
        gender: 'male',
        file_no: '',
        profession: '',
        note: '',
        mother_name: '',
        father_name: '',
        pmh: '',
        family_history: '',
        clinical_note: '',
    });

    useEffect(() => {
        if (!query.data) {
            return;
        }
        setForm({
            first_name: query.data.first_name,
            middle_name: query.data.middle_name ?? '',
            last_name: query.data.last_name,
            phone: query.data.phone,
            date_of_birth: query.data.date_of_birth ?? '',
            gender: query.data.gender || 'male',
            file_no: query.data.file_no,
            profession: query.data.profession ?? '',
            note: query.data.note ?? '',
            mother_name: query.data.mother_name ?? '',
            father_name: query.data.father_name ?? '',
            pmh: query.data.pmh ?? '',
            family_history: query.data.family_history ?? '',
            clinical_note: query.data.clinical_note ?? '',
        });
    }, [query.data]);

    const mutation = useMutation({
        mutationFn: () => updatePatientProfile(patientId, form),
        onSuccess: () =>
            void queryClient.invalidateQueries({ queryKey: ['physio', 'patient-profile', patientId] }),
    });

    if (query.isLoading) {
        return <Loading label="Loading profile…" />;
    }

    if (query.error || !query.data) {
        return (
            <Alert tone="danger" title="Could not load profile">
                {query.error instanceof ApiError ? query.error.message : 'Not found'}
            </Alert>
        );
    }

    return (
        <div className="space-y-6">
            <PageHeader
                title={`${query.data.first_name} ${query.data.last_name}`}
                description="Patient profile and subjective intake fields."
                actions={
                    <div className="flex flex-wrap gap-3 text-sm">
                        <Link to={`/physio/patients/${patientId}/cases`} className="text-tl-accent hover:underline">
                            Cases
                        </Link>
                        <Link
                            to={`/physio/patients/${patientId}/medical-history`}
                            className="text-tl-accent hover:underline"
                        >
                            Medical history
                        </Link>
                    </div>
                }
            />

            <form
                className="grid gap-3 rounded-tl-lg border border-tl-border bg-tl-surface p-4 sm:grid-cols-2"
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    mutation.mutate();
                }}
            >
                {(
                    [
                        ['first_name', 'First name'],
                        ['last_name', 'Last name'],
                        ['middle_name', 'Middle name'],
                        ['phone', 'Phone'],
                        ['date_of_birth', 'Date of birth'],
                        ['gender', 'Gender'],
                        ['file_no', 'File no'],
                        ['profession', 'Profession'],
                        ['mother_name', 'Mother name'],
                        ['father_name', 'Father name'],
                    ] as const
                ).map(([key, label]) => (
                    <TextField
                        key={key}
                        label={label}
                        name={key}
                        type={key === 'date_of_birth' ? 'date' : 'text'}
                        value={form[key]}
                        onChange={(e) => setForm((current) => ({ ...current, [key]: e.target.value }))}
                        required={key === 'first_name' || key === 'last_name' || key === 'phone' || key === 'date_of_birth' || key === 'gender'}
                    />
                ))}
                <div className="sm:col-span-2">
                    <TextField
                        label="Note"
                        name="note"
                        value={form.note}
                        onChange={(e) => setForm((current) => ({ ...current, note: e.target.value }))}
                    />
                </div>
                <div className="sm:col-span-2">
                    <label className="mb-1 block text-sm font-medium text-tl-text" htmlFor="pmh">
                        Past medical history (subjective)
                    </label>
                    <textarea
                        id="pmh"
                        className="w-full rounded-tl-md border border-tl-border bg-tl-bg px-3 py-2 text-sm"
                        rows={3}
                        value={form.pmh}
                        onChange={(e) => setForm((current) => ({ ...current, pmh: e.target.value }))}
                    />
                </div>
                <div className="sm:col-span-2">
                    <label className="mb-1 block text-sm font-medium text-tl-text" htmlFor="family_history">
                        Family history
                    </label>
                    <textarea
                        id="family_history"
                        className="w-full rounded-tl-md border border-tl-border bg-tl-bg px-3 py-2 text-sm"
                        rows={3}
                        value={form.family_history}
                        onChange={(e) =>
                            setForm((current) => ({ ...current, family_history: e.target.value }))
                        }
                    />
                </div>
                <div className="sm:col-span-2">
                    <label className="mb-1 block text-sm font-medium text-tl-text" htmlFor="clinical_note">
                        Clinical note
                    </label>
                    <textarea
                        id="clinical_note"
                        className="w-full rounded-tl-md border border-tl-border bg-tl-bg px-3 py-2 text-sm"
                        rows={3}
                        value={form.clinical_note}
                        onChange={(e) =>
                            setForm((current) => ({ ...current, clinical_note: e.target.value }))
                        }
                    />
                </div>
                {mutation.error instanceof ApiError ? (
                    <div className="sm:col-span-2">
                        <Alert tone="danger" title="Save failed">
                            {mutation.error.message}
                        </Alert>
                    </div>
                ) : null}
                <div className="sm:col-span-2">
                    <Button type="submit" busy={mutation.isPending} busyLabel="Saving…">
                        Save profile
                    </Button>
                </div>
            </form>
        </div>
    );
}
