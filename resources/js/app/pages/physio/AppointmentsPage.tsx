import { useQuery } from '@tanstack/react-query';
import { useCallback, useMemo, useState } from 'react';
import { AppointmentsCalendar } from '../../components/physio/AppointmentsCalendar';
import { Alert, PageHeader, SelectField } from '../../components/ui';
import { ApiError } from '../../lib/api/errors';
import { fetchCalendarEvents } from '../../lib/physio/appointmentsApi';

export function AppointmentsPage() {
    const [range, setRange] = useState<{ start: string; end: string } | null>(null);
    const [status, setStatus] = useState('all');
    const [location, setLocation] = useState('all');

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
                description="Read-only calendar feed. Booking, drag-reschedule, and status actions stay in Filament for now."
            />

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

            <AppointmentsCalendar
                events={query.data ?? []}
                loading={query.isFetching}
                onRangeChange={onRangeChange}
            />
        </div>
    );
}
