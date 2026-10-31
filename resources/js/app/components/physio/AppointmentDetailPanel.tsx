import { useMutation, useQueryClient } from '@tanstack/react-query';
import { ApiError } from '../../lib/api/errors';
import {
    deleteAppointment,
    setAppointmentStatus,
    type AppointmentDetail,
} from '../../lib/physio/appointmentsApi';
import { Alert, Badge, Button } from '../ui';

type AppointmentDetailPanelProps = {
    appointment: AppointmentDetail | null;
    onClose: () => void;
    onEdit: (appointment: AppointmentDetail) => void;
};

export function AppointmentDetailPanel({
    appointment,
    onClose,
    onEdit,
}: AppointmentDetailPanelProps) {
    const queryClient = useQueryClient();

    const invalidate = () => {
        void queryClient.invalidateQueries({ queryKey: ['physio', 'appointments'] });
    };

    const statusMutation = useMutation({
        mutationFn: ({
            id,
            action,
        }: {
            id: string;
            action: 'complete' | 'cancel' | 'miss' | 'revert-scheduled';
        }) => setAppointmentStatus(id, action),
        onSuccess: () => {
            invalidate();
            onClose();
        },
    });

    const deleteMutation = useMutation({
        mutationFn: deleteAppointment,
        onSuccess: () => {
            invalidate();
            onClose();
        },
    });

    if (!appointment) {
        return null;
    }

    const busy = statusMutation.isPending || deleteMutation.isPending;
    const error =
        (statusMutation.error instanceof ApiError && statusMutation.error.message) ||
        (deleteMutation.error instanceof ApiError && deleteMutation.error.message) ||
        undefined;

    return (
        <div className="fixed inset-0 z-40" role="dialog" aria-modal="true">
            <button
                type="button"
                className="absolute inset-0 bg-zinc-900/40"
                aria-label="Close detail"
                onClick={() => {
                    if (!busy) {
                        onClose();
                    }
                }}
            />
            <div className="absolute inset-y-0 right-0 flex w-full max-w-md flex-col border-l border-zinc-200 bg-white shadow-xl">
                <div className="flex items-start justify-between gap-3 border-b border-zinc-200 px-4 py-3">
                    <div>
                        <h2 className="text-lg font-semibold text-zinc-900">
                            {appointment.patient_name}
                        </h2>
                        <p className="text-sm text-zinc-600">
                            {appointment.date_label} · {appointment.time_label}
                        </p>
                    </div>
                    <Button variant="ghost" className="!px-2 !py-1" onClick={onClose} disabled={busy}>
                        Close
                    </Button>
                </div>

                <div className="space-y-3 overflow-y-auto px-4 py-4 text-sm">
                    <div className="flex flex-wrap gap-2">
                        <Badge tone="info">{appointment.status_label}</Badge>
                        <Badge tone="neutral">{appointment.type_label}</Badge>
                        <Badge tone="neutral">{appointment.location_label}</Badge>
                    </div>
                    <p>
                        <span className="font-medium text-zinc-800">Duration:</span>{' '}
                        {appointment.duration_minutes} min
                    </p>
                    {appointment.phone_display ? (
                        <p>
                            <span className="font-medium text-zinc-800">Phone:</span>{' '}
                            {appointment.phone_display}
                        </p>
                    ) : null}
                    {appointment.timezone_mismatch_note ? (
                        <Alert tone="warning" title="Timezone">
                            {appointment.timezone_mismatch_note}
                        </Alert>
                    ) : null}
                    {appointment.notes ? (
                        <p>
                            <span className="font-medium text-zinc-800">Notes:</span> {appointment.notes}
                        </p>
                    ) : null}
                    {error ? (
                        <Alert tone="danger" title="Action failed">
                            {error}
                        </Alert>
                    ) : null}
                </div>

                <div className="mt-auto space-y-2 border-t border-zinc-200 px-4 py-3">
                    <Button
                        className="w-full"
                        onClick={() => onEdit(appointment)}
                        disabled={busy}
                    >
                        Edit
                    </Button>
                    <div className="grid grid-cols-2 gap-2">
                        <Button
                            variant="secondary"
                            busy={statusMutation.isPending}
                            onClick={() =>
                                statusMutation.mutate({ id: appointment.id, action: 'complete' })
                            }
                        >
                            Complete
                        </Button>
                        <Button
                            variant="secondary"
                            busy={statusMutation.isPending}
                            onClick={() =>
                                statusMutation.mutate({ id: appointment.id, action: 'miss' })
                            }
                        >
                            Missed
                        </Button>
                        <Button
                            variant="secondary"
                            busy={statusMutation.isPending}
                            onClick={() =>
                                statusMutation.mutate({ id: appointment.id, action: 'cancel' })
                            }
                        >
                            Cancel
                        </Button>
                        {appointment.can_revert_to_scheduled ? (
                            <Button
                                variant="secondary"
                                busy={statusMutation.isPending}
                                onClick={() =>
                                    statusMutation.mutate({
                                        id: appointment.id,
                                        action: 'revert-scheduled',
                                    })
                                }
                            >
                                Mark scheduled
                            </Button>
                        ) : null}
                    </div>
                    <Button
                        variant="danger"
                        className="w-full"
                        busy={deleteMutation.isPending}
                        busyLabel="Deleting…"
                        onClick={() => {
                            if (window.confirm('Delete this appointment?')) {
                                deleteMutation.mutate(appointment.id);
                            }
                        }}
                    >
                        Delete
                    </Button>
                </div>
            </div>
        </div>
    );
}
