import { useQuery } from '@tanstack/react-query';
import { useMemo, useState } from 'react';
import { useParams } from 'react-router-dom';
import { AppointmentBookingModal } from '../../components/physio/AppointmentBookingModal';
import { AppointmentDetailPanel } from '../../components/physio/AppointmentDetailPanel';
import { Alert, Badge, Button, EmptyState, Loading, PageHeader } from '../../components/ui';
import { ApiError } from '../../lib/api/errors';
import {
    fetchPatientAppointments,
    type AppointmentDetail,
} from '../../lib/physio/appointmentsApi';

export function PatientAppointmentsPage() {
    const { patientId = '' } = useParams();
    const [bookingOpen, setBookingOpen] = useState(false);
    const [editing, setEditing] = useState<AppointmentDetail | null>(null);
    const [detail, setDetail] = useState<AppointmentDetail | null>(null);

    const query = useQuery({
        queryKey: ['physio', 'appointments', 'patient', patientId],
        enabled: patientId !== '',
        queryFn: () => fetchPatientAppointments(patientId),
    });

    const rows = query.data ?? [];
    const patientName = rows[0]?.patient_name;

    const errorMessage = useMemo(() => {
        if (!query.error) {
            return undefined;
        }

        return query.error instanceof ApiError ? query.error.message : 'Failed to load appointments';
    }, [query.error]);

    return (
        <div className="space-y-4">
            <PageHeader
                title="Patient appointments"
                description={patientName ? `History for ${patientName}` : 'Appointment history for this patient.'}
                actions={
                    <Button
                        type="button"
                        onClick={() => {
                            setEditing(null);
                            setBookingOpen(true);
                        }}
                    >
                        Book appointment
                    </Button>
                }
            />

            {errorMessage ? (
                <Alert tone="danger" title="Could not load appointments">
                    {errorMessage}
                </Alert>
            ) : null}

            {query.isLoading ? <Loading label="Loading appointments…" /> : null}

            {!query.isLoading && rows.length === 0 ? (
                <EmptyState
                    title="No appointments yet"
                    description="Book the first appointment for this patient."
                    action={
                        <Button type="button" onClick={() => setBookingOpen(true)}>
                            Book appointment
                        </Button>
                    }
                />
            ) : null}

            {rows.length > 0 ? (
                <ul className="divide-y divide-zinc-200 overflow-hidden rounded-lg border border-zinc-200 bg-white">
                    {rows.map((row) => (
                        <li key={row.id}>
                            <button
                                type="button"
                                className="flex w-full flex-col gap-1 px-4 py-3 text-left hover:bg-zinc-50 sm:flex-row sm:items-center sm:justify-between"
                                onClick={() => setDetail(row)}
                            >
                                <div>
                                    <p className="text-sm font-medium text-zinc-900">
                                        {row.date_label} · {row.time_label}
                                    </p>
                                    <p className="text-xs text-zinc-500">
                                        {row.duration_minutes} min · {row.location_label}
                                        {row.injury_title ? ` · ${row.injury_title}` : ''}
                                    </p>
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    <Badge tone="info">{row.status_label}</Badge>
                                    <Badge tone="neutral">{row.type_label}</Badge>
                                </div>
                            </button>
                        </li>
                    ))}
                </ul>
            ) : null}

            <AppointmentBookingModal
                open={bookingOpen}
                onClose={() => {
                    setBookingOpen(false);
                    setEditing(null);
                }}
                editing={editing}
                lockedPatientId={patientId}
                lockedPatientName={patientName}
            />

            <AppointmentDetailPanel
                appointment={detail}
                onClose={() => setDetail(null)}
                onEdit={(row) => {
                    setDetail(null);
                    setEditing(row);
                    setBookingOpen(true);
                }}
            />
        </div>
    );
}
