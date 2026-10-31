import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState, type FormEvent } from 'react';
import { Alert, Button, FormModal, TextField } from '../ui';
import { ApiError } from '../../lib/api/errors';
import { linkPhysioPatient, searchLinkPatients } from '../../lib/physio/patientsApi';

type Props = {
    open: boolean;
    onClose: () => void;
};

export function LinkExistingPatientModal({ open, onClose }: Props) {
    const queryClient = useQueryClient();
    const [phone, setPhone] = useState('');
    const [firstName, setFirstName] = useState('');
    const [lastName, setLastName] = useState('');
    const [results, setResults] = useState<Array<Record<string, unknown>>>([]);
    const [state, setState] = useState('');
    const [error, setError] = useState<string | null>(null);

    const searchMutation = useMutation({
        mutationFn: () =>
            searchLinkPatients({
                phone,
                first_name: firstName,
                last_name: lastName,
            }),
        onSuccess: (data) => {
            setState(data.state);
            setResults(data.results ?? []);
            setError(null);
        },
        onError: (err) => {
            setError(err instanceof ApiError ? err.message : 'Search failed');
        },
    });

    const linkMutation = useMutation({
        mutationFn: (row: Record<string, unknown>) =>
            linkPhysioPatient({
                existing_user_id: String(row.encrypted_user_id ?? row.user_id ?? row.id),
                first_name: String(row.first_name ?? firstName),
                last_name: String(row.last_name ?? lastName),
                phone: String(row.phone ?? phone),
                date_of_birth: String(row.date_of_birth ?? '1990-01-01'),
                gender: String(row.gender ?? 'male'),
                is_clinic_patient: true,
            }),
        onSuccess: async () => {
            await queryClient.invalidateQueries({ queryKey: ['physio', 'patients'] });
            onClose();
        },
        onError: (err) => {
            setError(err instanceof ApiError ? err.message : 'Link failed');
        },
    });

    return (
        <FormModal
            open={open}
            onClose={onClose}
            title="Link existing patient"
            description="Search the directory, then attach to your caseload."
            hideSubmit
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                searchMutation.mutate();
            }}
            busy={searchMutation.isPending}
            submitLabel="Search"
            busyLabel="Searching…"
        >
            <div className="space-y-3">
                <TextField label="Phone" name="phone" value={phone} onChange={(e) => setPhone(e.target.value)} />
                <TextField
                    label="First name"
                    name="first_name"
                    value={firstName}
                    onChange={(e) => setFirstName(e.target.value)}
                />
                <TextField
                    label="Last name"
                    name="last_name"
                    value={lastName}
                    onChange={(e) => setLastName(e.target.value)}
                />
                {error ? (
                    <Alert tone="danger" title="Error">
                        {error}
                    </Alert>
                ) : null}
                {state === 'toomany' ? (
                    <Alert tone="warning" title="Too many matches">
                        Narrow the search.
                    </Alert>
                ) : null}
                <Button
                    type="button"
                    busy={searchMutation.isPending}
                    busyLabel="Searching…"
                    onClick={() => searchMutation.mutate()}
                >
                    Search
                </Button>
                <ul className="mt-2 space-y-2">
                    {results.map((row, index) => (
                        <li
                            key={String(row.encrypted_user_id ?? row.id ?? index)}
                            className="flex items-center justify-between gap-2 rounded-tl-md border border-tl-border px-3 py-2"
                        >
                            <span className="text-sm text-tl-text">
                                {(() => {
                                    if (typeof row.name === 'string' && row.name.trim() !== '') {
                                        return row.name;
                                    }

                                    const composed =
                                        `${String(row.first_name ?? '')} ${String(row.last_name ?? '')}`.trim();

                                    return composed !== '' ? composed : 'Match';
                                })()}
                            </span>
                            <Button
                                type="button"
                                className="!px-2 !py-1 text-xs"
                                busy={linkMutation.isPending}
                                onClick={() => linkMutation.mutate(row)}
                            >
                                Link
                            </Button>
                        </li>
                    ))}
                </ul>
            </div>
        </FormModal>
    );
}
