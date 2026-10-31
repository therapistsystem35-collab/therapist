import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useState, type FormEvent } from 'react';
import { Alert, Button, Loading, SelectField, TextField } from '../ui';
import { ApiError } from '../../lib/api/errors';
import {
    fetchMeProfile,
    updateMeProfile,
    type MeProfile,
    type UpdateMeProfilePayload,
} from '../../lib/me/profileApi';

type ProfileFormProps = {
    /** Admin only edits email/phone. */
    mode: 'admin' | 'identity';
};

type IdentityFormState = {
    first_name: string;
    middle_name: string;
    last_name: string;
    email: string;
    phone: string;
    gender: string;
};

type AdminFormState = {
    email: string;
    phone: string;
};

function identityFromProfile(profile: MeProfile): IdentityFormState {
    return {
        first_name: profile.first_name,
        middle_name: profile.middle_name ?? '',
        last_name: profile.last_name,
        email: profile.email,
        phone: profile.phone,
        gender: profile.gender ?? 'male',
    };
}

function adminFromProfile(profile: MeProfile): AdminFormState {
    return {
        email: profile.email,
        phone: profile.phone,
    };
}

export function ProfileForm({ mode }: ProfileFormProps) {
    const queryClient = useQueryClient();
    const query = useQuery({
        queryKey: ['me', 'profile'],
        queryFn: fetchMeProfile,
    });

    const [identity, setIdentity] = useState<IdentityFormState | null>(null);
    const [admin, setAdmin] = useState<AdminFormState | null>(null);
    const [saved, setSaved] = useState(false);

    useEffect(() => {
        if (!query.data) {
            return;
        }

        if (mode === 'admin') {
            setAdmin(adminFromProfile(query.data));
        } else {
            setIdentity(identityFromProfile(query.data));
        }
    }, [query.data, mode]);

    const mutation = useMutation({
        mutationFn: (payload: UpdateMeProfilePayload) => updateMeProfile(payload),
        onSuccess: (profile) => {
            void queryClient.setQueryData(['me', 'profile'], profile);
            setSaved(true);
            if (mode === 'admin') {
                setAdmin(adminFromProfile(profile));
            } else {
                setIdentity(identityFromProfile(profile));
            }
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
        setSaved(false);

        if (mode === 'admin' && admin) {
            mutation.mutate(admin);

            return;
        }

        if (identity) {
            mutation.mutate({
                ...identity,
                middle_name: identity.middle_name.trim() === '' ? null : identity.middle_name,
            });
        }
    };

    if (query.isLoading || (mode === 'admin' ? !admin : !identity)) {
        return <Loading label="Loading profile…" />;
    }

    if (query.error) {
        const message =
            query.error instanceof ApiError ? query.error.message : 'Failed to load profile';

        return (
            <Alert tone="danger" title="Could not load profile">
                {message}
            </Alert>
        );
    }

    return (
        <form onSubmit={onSubmit} className="space-y-4 rounded-lg border border-zinc-200 bg-white p-4">
            <h2 className="text-sm font-semibold text-zinc-900">Profile</h2>

            {mode === 'identity' && identity ? (
                <div className="grid gap-3 sm:grid-cols-2">
                    <TextField
                        label="First name"
                        name="first_name"
                        value={identity.first_name}
                        onChange={(e) => setIdentity({ ...identity, first_name: e.target.value })}
                        error={fieldError('first_name')}
                        required
                    />
                    <TextField
                        label="Middle name"
                        name="middle_name"
                        value={identity.middle_name}
                        onChange={(e) => setIdentity({ ...identity, middle_name: e.target.value })}
                        error={fieldError('middle_name')}
                    />
                    <TextField
                        label="Last name"
                        name="last_name"
                        value={identity.last_name}
                        onChange={(e) => setIdentity({ ...identity, last_name: e.target.value })}
                        error={fieldError('last_name')}
                        required
                    />
                    <SelectField
                        label="Gender"
                        name="gender"
                        value={identity.gender}
                        onChange={(e) => setIdentity({ ...identity, gender: e.target.value })}
                        error={fieldError('gender')}
                        options={[
                            { value: 'male', label: 'Male' },
                            { value: 'female', label: 'Female' },
                        ]}
                    />
                    <TextField
                        label="Email"
                        name="email"
                        type="email"
                        value={identity.email}
                        onChange={(e) => setIdentity({ ...identity, email: e.target.value })}
                        error={fieldError('email')}
                        required
                    />
                    <TextField
                        label="Phone"
                        name="phone"
                        value={identity.phone}
                        onChange={(e) => setIdentity({ ...identity, phone: e.target.value })}
                        error={fieldError('phone')}
                        required
                    />
                </div>
            ) : null}

            {mode === 'admin' && admin ? (
                <div className="grid gap-3 sm:grid-cols-2">
                    <TextField
                        label="Email"
                        name="email"
                        type="email"
                        value={admin.email}
                        onChange={(e) => setAdmin({ ...admin, email: e.target.value })}
                        error={fieldError('email')}
                        required
                    />
                    <TextField
                        label="Phone"
                        name="phone"
                        value={admin.phone}
                        onChange={(e) => setAdmin({ ...admin, phone: e.target.value })}
                        error={fieldError('phone')}
                        required
                    />
                </div>
            ) : null}

            {mutation.error instanceof ApiError && Object.keys(mutation.error.fieldErrors).length === 0 ? (
                <Alert tone="danger" title="Save failed">
                    {mutation.error.message}
                </Alert>
            ) : null}

            {saved && !mutation.isPending ? (
                <Alert tone="success" title="Saved">
                    Profile updated.
                </Alert>
            ) : null}

            <Button type="submit" busy={mutation.isPending} busyLabel="Saving…">
                Save changes
            </Button>
        </form>
    );
}
