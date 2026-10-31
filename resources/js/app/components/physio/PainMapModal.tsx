import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useMemo, useState, type FormEvent, type MouseEvent } from 'react';
import { Alert, Button, FormModal, Loading } from '../ui';
import { ApiError } from '../../lib/api/errors';
import {
    fetchPainMap,
    savePainMap,
    type PainPoint,
    type PainSeverity,
} from '../../lib/physio/painMapApi';

type PainMapModalProps = {
    open: boolean;
    patientId: string;
    caseId: string;
    onClose: () => void;
};

const SEVERITIES: { value: PainSeverity; label: string; className: string }[] = [
    { value: 'mild', label: 'Mild', className: 'bg-[#639922]' },
    { value: 'moderate', label: 'Moderate', className: 'bg-[#ef9f27]' },
    { value: 'severe', label: 'Severe', className: 'bg-[#dc2626]' },
];

export function PainMapModal({ open, patientId, caseId, onClose }: PainMapModalProps) {
    const queryClient = useQueryClient();
    const [severity, setSeverity] = useState<PainSeverity>('mild');
    const [draft, setDraft] = useState<PainPoint[]>([]);

    const mapQuery = useQuery({
        queryKey: ['physio', 'cases', patientId, caseId, 'pain-map'],
        enabled: open && patientId !== '' && caseId !== '',
        queryFn: () => fetchPainMap(patientId, caseId),
    });

    useEffect(() => {
        if (mapQuery.data) {
            setDraft(mapQuery.data.points);
        }
    }, [mapQuery.data]);

    const saveMutation = useMutation({
        mutationFn: () => savePainMap(patientId, caseId, draft),
        onSuccess: async (payload) => {
            setDraft(payload.points);
            await queryClient.invalidateQueries({
                queryKey: ['physio', 'cases', patientId, caseId, 'pain-map'],
            });
            onClose();
        },
    });

    const readonly = mapQuery.data?.readonly === true;

    const errorMessage = useMemo(() => {
        const err = mapQuery.error ?? saveMutation.error;
        if (!err) {
            return undefined;
        }

        return err instanceof ApiError ? err.message : 'Pain map failed';
    }, [mapQuery.error, saveMutation.error]);

    function handleCanvasClick(event: MouseEvent<HTMLDivElement>): void {
        if (readonly) {
            return;
        }

        const rect = event.currentTarget.getBoundingClientRect();
        if (rect.width <= 0 || rect.height <= 0) {
            return;
        }

        const x = Math.min(1, Math.max(0, (event.clientX - rect.left) / rect.width));
        const y = Math.min(1, Math.max(0, (event.clientY - rect.top) / rect.height));
        setDraft((current) => [...current, { x, y, severity }]);
    }

    return (
        <FormModal
            open={open}
            title="Pain map"
            description="Mark pain locations on the body chart."
            onClose={() => {
                if (!saveMutation.isPending) {
                    onClose();
                }
            }}
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                if (!readonly) {
                    saveMutation.mutate();
                }
            }}
            busy={saveMutation.isPending}
            submitLabel="Save pain map"
            busyLabel="Saving…"
            size="xl"
            hideSubmit={readonly}
        >
            {errorMessage ? (
                <Alert tone="danger" title="Pain map">
                    {errorMessage}
                </Alert>
            ) : null}

            {mapQuery.isLoading ? <Loading label="Loading pain map…" /> : null}

            {readonly ? (
                <p className="text-sm text-zinc-600">This case is closed — the pain map is read-only.</p>
            ) : (
                <div className="flex flex-wrap gap-2">
                    {SEVERITIES.map((option) => (
                        <button
                            key={option.value}
                            type="button"
                            className={`inline-flex items-center gap-2 rounded-md px-3 py-1.5 text-sm ring-1 ring-zinc-300 ${
                                severity === option.value ? 'bg-zinc-100 font-semibold' : 'bg-white'
                            }`}
                            onClick={() => setSeverity(option.value)}
                        >
                            <span className={`h-2.5 w-2.5 rounded-full ${option.className}`} />
                            {option.label}
                        </button>
                    ))}
                </div>
            )}

            <div
                className={`relative mx-auto w-full max-w-md select-none ${readonly ? '' : 'cursor-crosshair'}`}
                onClick={handleCanvasClick}
                role="presentation"
            >
                <picture>
                    <source srcSet="/Images/pain_image.avif" type="image/avif" />
                    <source srcSet="/Images/pain_image.webp" type="image/webp" />
                    <img
                        src="/Images/pain_image.png"
                        alt="Pain map body chart"
                        className="block w-full pointer-events-none"
                        width={1103}
                        height={976}
                    />
                </picture>
                <div className="absolute inset-0" aria-hidden="true">
                    {draft.map((point, index) => (
                        <span
                            key={`${point.x}-${point.y}-${index}`}
                            className={`absolute h-2.5 w-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full ${
                                SEVERITIES.find((item) => item.value === point.severity)?.className ??
                                'bg-zinc-500'
                            }`}
                            style={{ left: `${point.x * 100}%`, top: `${point.y * 100}%` }}
                        />
                    ))}
                </div>
            </div>

            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="text-sm text-zinc-600">
                    {draft.length} point{draft.length === 1 ? '' : 's'} marked
                </p>
                {!readonly ? (
                    <div className="flex gap-2">
                        <Button
                            type="button"
                            variant="secondary"
                            disabled={draft.length === 0 || saveMutation.isPending}
                            onClick={() => setDraft((current) => current.slice(0, -1))}
                        >
                            Undo
                        </Button>
                        <Button
                            type="button"
                            variant="secondary"
                            disabled={draft.length === 0 || saveMutation.isPending}
                            onClick={() => setDraft([])}
                        >
                            Clear
                        </Button>
                    </div>
                ) : (
                    <Button type="button" variant="secondary" onClick={onClose}>
                        Close
                    </Button>
                )}
            </div>
        </FormModal>
    );
}
