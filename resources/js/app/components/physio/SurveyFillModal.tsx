import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Alert, Button, FormModal, Loading } from '../ui';
import { ApiError } from '../../lib/api/errors';
import { fetchFormEntryFill, saveFormEntryAnswers } from '../../lib/physio/formEntryApi';
import { ensureSurveyJs, type SurveyModel } from '../../lib/survey/ensureSurveyJs';

type SurveyFillModalProps = {
    open: boolean;
    entryId: string | null;
    onClose: () => void;
    invalidateKeys?: unknown[][];
};

export function SurveyFillModal({
    open,
    entryId,
    onClose,
    invalidateKeys = [],
}: SurveyFillModalProps) {
    const queryClient = useQueryClient();
    const hostRef = useRef<HTMLDivElement | null>(null);
    const surveyRef = useRef<SurveyModel | null>(null);
    const [bootError, setBootError] = useState<string | undefined>();
    const [ready, setReady] = useState(false);

    const fillQuery = useQuery({
        queryKey: ['physio', 'form-entries', entryId],
        enabled: open && entryId !== null && entryId !== '',
        queryFn: () => fetchFormEntryFill(entryId as string),
    });

    const saveMutation = useMutation({
        mutationFn: async () => {
            if (!entryId || !surveyRef.current) {
                throw new Error('Survey is not ready');
            }

            return saveFormEntryAnswers(entryId, surveyRef.current.getAllValues());
        },
        onSuccess: async () => {
            await queryClient.invalidateQueries({ queryKey: ['physio', 'form-entries', entryId] });
            for (const key of invalidateKeys) {
                await queryClient.invalidateQueries({ queryKey: key });
            }
            onClose();
        },
    });

    useEffect(() => {
        let cancelled = false;

        async function mountSurvey(): Promise<void> {
            setBootError(undefined);
            setReady(false);
            surveyRef.current?.dispose?.();
            surveyRef.current = null;

            if (!open || !fillQuery.data || !hostRef.current) {
                return;
            }

            try {
                await ensureSurveyJs();
                if (cancelled || !window.Survey || !hostRef.current) {
                    return;
                }

                const survey = new window.Survey.Model(fillQuery.data.survey_schema);
                survey.data = fillQuery.data.survey_data ?? {};
                survey.showCompletedPage = false;
                survey.showNavigationButtons = false;
                survey.mode = fillQuery.data.readonly ? 'display' : 'edit';
                hostRef.current.innerHTML = '';
                survey.render(hostRef.current);
                surveyRef.current = survey;
                setReady(true);
            } catch (error) {
                setBootError(error instanceof Error ? error.message : 'Failed to load SurveyJS');
            }
        }

        void mountSurvey();

        return () => {
            cancelled = true;
            surveyRef.current?.dispose?.();
            surveyRef.current = null;
        };
    }, [open, fillQuery.data]);

    const errorMessage =
        bootError ??
        (fillQuery.error instanceof ApiError
            ? fillQuery.error.message
            : fillQuery.error
              ? 'Failed to load template'
              : undefined) ??
        (saveMutation.error instanceof ApiError
            ? saveMutation.error.message
            : saveMutation.error
              ? 'Failed to save answers'
              : undefined);

    const readonly = fillQuery.data?.readonly === true;

    return (
        <FormModal
            open={open}
            title={fillQuery.data?.name ?? 'Template'}
            description={
                readonly
                    ? 'Read-only view — case is closed.'
                    : (fillQuery.data?.status_label ?? 'Fill assigned template.')
            }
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
            submitLabel={readonly ? 'Close' : 'Save answers'}
            busyLabel="Saving…"
            size="xl"
            hideSubmit={readonly}
        >
            {errorMessage ? (
                <Alert tone="danger" title="Template fill">
                    {errorMessage}
                </Alert>
            ) : null}

            {fillQuery.isLoading || (open && !ready && !bootError) ? (
                <Loading label="Loading survey…" />
            ) : null}

            <div ref={hostRef} className="min-h-40 max-h-[60vh] overflow-auto" />

            {readonly ? (
                <div className="flex justify-end">
                    <Button type="button" variant="secondary" onClick={onClose}>
                        Close
                    </Button>
                </div>
            ) : null}
        </FormModal>
    );
}
