import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useCallback, useMemo, useState } from 'react';
import { AppointmentBookingModal } from '../../components/physio/AppointmentBookingModal';
import { AppointmentDetailPanel } from '../../components/physio/AppointmentDetailPanel';
import { AppointmentsCalendar } from '../../components/physio/AppointmentsCalendar';
import { Alert, Button, PageHeader, SelectField } from '../../components/ui';
import { ApiError } from '../../lib/api/errors';
import { queuePhysioExport } from '../../lib/physio/analyticsApi';
import {
    fetchAppointment,
    fetchCalendarEvents,
    rescheduleAppointment,
    type AppointmentDetail,
} from '../../lib/physio/appointmentsApi';

export function AppointmentsPage() {
    const queryClient = useQueryClient();
    const [range, setRange] = useState<{ start: string; end: string } | null>(null);
    const [status, setStatus] = useState('all');
    const [location, setLocation] = useState('all');
    const [bookingOpen, setBookingOpen] = useState(false);
    const [bookingInitial, setBookingInitial] = useState<{ date: string; time: string } | null>(
        null,
    );
    const [editing, setEditing] = useState<AppointmentDetail | null>(null);
    const [detail, setDetail] = useState<AppointmentDetail | null>(null);
    const [exportMessage, setExportMessage] = useState<string | null>(null);

    const onRangeChange = useCallback((start: string, end: string) => {
        setRange({ start, end });
    }, []);

    const query = useQuery({
        queryKey: ['physio', 'appointments', 'calendar', range, status, location],
        enabled: range !== null,
        queryFn: () =>
            fetchCalendarEvents({
                start: range!.start,
                end: range!.end,
                status,
                location,
            }),
    });

    const moveMutation = useMutation({
        mutationFn: ({
            id,
            date,
            time,
            duration,
        }: {
            id: string;
            date: string;
            time: string;
            duration?: number;
        }) => rescheduleAppointment(id, { date, time, duration }),
        onSuccess: () => {
            void queryClient.invalidateQueries({ queryKey: ['physio', 'appointments'] });
        },
    });

    const exportMutation = useMutation({
        mutationFn: (type: 'appointments_day_pdf' | 'appointments_week_pdf' | 'appointments_month_pdf') => {
            const anchor = range?.start ? new Date(range.start) : new Date();
            const year = anchor.getUTCFullYear();
            const month = anchor.getUTCMonth() + 1;
            const day = anchor.getUTCDate();

            return queuePhysioExport(type, { year, month, day });
        },
        onSuccess: (result) => setExportMessage(`${result.title}. ${result.body}`),
        onError: (error) =>
            setExportMessage(error instanceof ApiError ? error.message : 'Export failed'),
    });

    const errorMessage = useMemo(() => {
        if (!query.error) {
            return undefined;
        }

        return query.error instanceof ApiError ? query.error.message : 'Failed to load calendar';
    }, [query.error]);

    return (
        <div className="space-y-4">
            <PageHeader
                title="Appointments"
                description="Calendar with booking, drag-reschedule, and status actions."
                actions={
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="secondary"
                            busy={exportMutation.isPending}
                            onClick={() => exportMutation.mutate('appointments_day_pdf')}
                        >
                            Day PDF
                        </Button>
                        <Button
                            type="button"
                            variant="secondary"
                            busy={exportMutation.isPending}
                            onClick={() => exportMutation.mutate('appointments_week_pdf')}
                        >
                            Week PDF
                        </Button>
                        <Button
                            type="button"
                            variant="secondary"
                            busy={exportMutation.isPending}
                            onClick={() => exportMutation.mutate('appointments_month_pdf')}
                        >
                            Month PDF
                        </Button>
                        <Button
                            type="button"
                            onClick={() => {
                                setEditing(null);
                                setBookingInitial(null);
                                setBookingOpen(true);
                            }}
                        >
                            Book appointment
                        </Button>
                    </div>
                }
            />

            {exportMessage ? <Alert tone="info" title="Export">{exportMessage}</Alert> : null}

            <div className="grid gap-3 sm:grid-cols-2">
                <SelectField
                    label="Status"
                    name="status"
                    value={status}
                    onChange={(e) => setStatus(e.target.value)}
                    options={[
                        { value: 'all', label: 'All statuses' },
                        { value: 'scheduled', label: 'Scheduled' },
                        { value: 'completed', label: 'Completed' },
                        { value: 'cancelled', label: 'Cancelled' },
                        { value: 'missed', label: 'Missed' },
                    ]}
                />
                <SelectField
                    label="Location"
                    name="location"
                    value={location}
                    onChange={(e) => setLocation(e.target.value)}
                    options={[
                        { value: 'all', label: 'All locations' },
                        { value: 'clinic', label: 'Clinic' },
                        { value: 'private', label: 'Private' },
                    ]}
                />
            </div>

            {errorMessage ? (
                <Alert tone="danger" title="Could not load appointments">
                    {errorMessage}
                </Alert>
            ) : null}

            {moveMutation.error instanceof ApiError ? (
                <Alert tone="danger" title="Could not reschedule">
                    {moveMutation.error.message}
                </Alert>
            ) : null}

            <AppointmentsCalendar
                events={query.data ?? []}
                loading={query.isFetching || moveMutation.isPending}
                onRangeChange={onRangeChange}
                onSelectSlot={(date, time) => {
                    setEditing(null);
                    setBookingInitial({ date, time });
                    setBookingOpen(true);
                }}
                onEventClick={(id) => {
                    void fetchAppointment(id)
                        .then((row) => setDetail(row))
                        .catch(() => undefined);
                }}
                onEventMove={async (id, date, time, duration) => {
                    await moveMutation.mutateAsync({ id, date, time, duration });
                }}
            />

            <AppointmentBookingModal
                open={bookingOpen}
                onClose={() => {
                    setBookingOpen(false);
                    setEditing(null);
                    setBookingInitial(null);
                }}
                initial={bookingInitial}
                editing={editing}
            />

            <AppointmentDetailPanel
                appointment={detail}
                onClose={() => setDetail(null)}
                onEdit={(row) => {
                    setDetail(null);
                    setEditing(row);
                    setBookingInitial(null);
                    setBookingOpen(true);
                }}
            />
        </div>
    );
}
