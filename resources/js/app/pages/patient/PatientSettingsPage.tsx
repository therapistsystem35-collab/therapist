import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState, type FormEvent } from 'react';
import { ProfileForm } from '../../components/settings/ProfileForm';
import { SecuritySettingsSection } from '../../components/settings/SecuritySettingsSection';
import { Alert, Button, Loading, PageHeader, TextField } from '../../components/ui';
import { ApiError } from '../../lib/api/errors';
import {
    fetchPatientPortalSettings,
    transferGuardian,
    updatePatientReminders,
} from '../../lib/patient/settingsApi';

export function PatientSettingsPage() {
    return (
        <div className="space-y-6">
            <PageHeader
                title="Settings"
                description="Profile, guardian transfer, appointment reminders, and security."
            />
            <ProfileForm mode="identity" />
            <PortalSettingsSection />
            <SecuritySettingsSection />
        </div>
    );
}

function PortalSettingsSection() {
    const queryClient = useQueryClient();
    const query = useQuery({
        queryKey: ['patient', 'settings', 'portal'],
        queryFn: fetchPatientPortalSettings,
    });
    const [phones, setPhones] = useState<Record<string, string>>({});

    const transferMutation = useMutation({
        mutationFn: (payload: { guardian_patient_id: string; patient_phone: string }) =>
            transferGuardian(payload),
        onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['patient', 'settings', 'portal'] }),
    });

    const reminderMutation = useMutation({
        mutationFn: (payload: { patient_id: string; enabled: boolean }) => updatePatientReminders(payload),
        onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['patient', 'settings', 'portal'] }),
    });

    if (query.isLoading) {
        return <Loading label="Loading portal settings…" />;
    }

    if (query.error || !query.data) {
        const message =
            query.error instanceof ApiError ? query.error.message : 'Failed to load portal settings';

        return (
            <Alert tone="danger" title="Could not load portal settings">
                {message}
            </Alert>
        );
    }

    return (
        <div className="space-y-4">
            <section className="space-y-3 rounded-tl-lg border border-tl-border bg-tl-surface p-4">
                <h2 className="text-sm font-semibold text-tl-text">Guardian transfer</h2>
                {query.data.guardian_links.length === 0 ? (
                    <p className="text-sm text-tl-muted">You are not acting as a guardian for any patient.</p>
                ) : (
                    <ul className="space-y-3">
                        {query.data.guardian_links.map((link) => (
                            <li key={link.guardian_patient_id} className="rounded-tl-md border border-tl-border p-3">
                                <p className="font-medium text-tl-text">{link.patient_name}</p>
                                <form
                                    className="mt-2 flex flex-wrap items-end gap-2"
                                    onSubmit={(event: FormEvent) => {
                                        event.preventDefault();
                                        transferMutation.mutate({
                                            guardian_patient_id: link.guardian_patient_id,
                                            patient_phone: phones[link.guardian_patient_id] ?? '',
                                        });
                                    }}
                                >
                                    <TextField
                                        label="Patient phone"
                                        name={`phone_${link.guardian_patient_id}`}
                                        value={phones[link.guardian_patient_id] ?? ''}
                                        onChange={(e) =>
                                            setPhones((current) => ({
                                                ...current,
                                                [link.guardian_patient_id]: e.target.value,
                                            }))
                                        }
                                        required
                                    />
                                    <Button type="submit" busy={transferMutation.isPending}>
                                        Transfer access
                                    </Button>
                                </form>
                            </li>
                        ))}
                    </ul>
                )}
                {transferMutation.error instanceof ApiError ? (
                    <Alert tone="danger" title="Transfer failed">
                        {transferMutation.error.message}
                    </Alert>
                ) : null}
            </section>

            <section className="space-y-3 rounded-tl-lg border border-tl-border bg-tl-surface p-4">
                <h2 className="text-sm font-semibold text-tl-text">Appointment reminders</h2>
                <ul className="space-y-2">
                    {query.data.reminder_targets.map((target) => (
                        <li
                            key={target.patient_id}
                            className="flex items-center justify-between gap-2 rounded-tl-md border border-tl-border px-3 py-2"
                        >
                            <div>
                                <p className="text-sm font-medium text-tl-text">
                                    {target.relationship === 'guardian' ? 'Ward' : 'You'}
                                </p>
                                <p className="text-xs text-tl-muted">
                                    Reminders {target.appointment_reminders_enabled ? 'on' : 'off'}
                                </p>
                            </div>
                            <Button
                                type="button"
                                variant="secondary"
                                busy={reminderMutation.isPending}
                                onClick={() =>
                                    reminderMutation.mutate({
                                        patient_id: target.patient_id,
                                        enabled: !target.appointment_reminders_enabled,
                                    })
                                }
                            >
                                {target.appointment_reminders_enabled ? 'Disable' : 'Enable'}
                            </Button>
                        </li>
                    ))}
                </ul>
            </section>
        </div>
    );
}
