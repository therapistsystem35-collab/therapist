import { lazy, useRef, Suspense, useState } from 'react';
import { t } from '@/lib/i18n/t';
import { ErrorState } from '@/components/common/ErrorState';
import { FormModal } from '@/components/common/modal/FormModal';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { SoftButton } from '@/components/common/SoftButton';
import { useFillSessionTemplate, useSessionTemplate } from '@/lib/api/physio/caseSession';
import { panelText } from './sessionFormat';

/** SurveyJS is large, so it loads in its own chunk when a template first opens. */
const SurveyForm = lazy(() => import('@/components/common/canvas/survey/SurveyForm').then((m) => ({ default: m.SurveyForm })));

export type TemplateTarget = { entryId: string; mode: 'fill' | 'view' };

const FORM_ID = 'session-fill-form';

/** Fill or view one assigned template (the Filament fill modal): the template's questions, saved all at once. */
export function TemplateFillModal({ patientId, caseId, sessionId, closed, target, visitLabel, onClose }: { patientId: string; caseId: string; sessionId: string; closed: boolean; target: TemplateTarget | null; visitLabel?: string; onClose: () => void }) {
  const entry = useSessionTemplate(patientId, caseId, sessionId, target?.entryId ?? null);
  const fill = useFillSessionTemplate(patientId, caseId, sessionId);
  const reader = useRef<() => Record<string, unknown>>(null);
  const [answers, setAnswers] = useState<Record<string, unknown> | null>(null);
  const [seen, setSeen] = useState<string | null>(null);
  const entryId = target?.entryId ?? null;
  if (entryId !== seen) {
    setSeen(entryId);
    setAnswers(null);
  }

  const data = entry.data;
  const readOnly = target?.mode === 'view' || closed || data?.read_only === true;
  const errors = Object.fromEntries(Object.entries(fill.fieldErrors).map(([key, message]) => [key.replace(/^answers\./, ''), message]));
  const editing = !readOnly && data?.filled;
  const subtitle = readOnly ? (closed ? panelText('view_subtitle_closed') : panelText('view_subtitle')) : editing ? undefined : panelText('fill_subtitle');
  const close = () => {
    fill.reset();
    onClose();
  };
  const save = () => {
    if (target !== null) {
      fill.mutate({ entryId: target.entryId, answers: reader.current?.() ?? answers ?? data?.answers ?? {} }, { onSuccess: onClose });
    }
  };

  const modalTitle = editing ? [panelText('edit'), data.name].join(' · ') : data?.name ?? panelText('template_details');

  return (
    <FormModal
      title={modalTitle}
      subtitle={visitLabel ? [visitLabel, subtitle].filter(Boolean).join(' · ') : subtitle}
      dialogId="fill-template"
      size="lg"
      frame="physio"
      mobileFullScreen
      open={target !== null}
      onClose={close}
      busy={fill.isPending}
      dirty={!readOnly && answers !== null}
      footer={readOnly ? (
        <SoftButton tone="neutral" size="modal" onClick={close}>{panelText('close')}</SoftButton>
      ) : (
        <SoftButton writes tone="primary" size="modal" type="submit" form={FORM_ID} busy={fill.isPending} busyLabel={panelText('saving')} disabled={data === undefined}>{panelText('save_answers')}</SoftButton>
      )}
      footerCancel={!readOnly}
    >
      {data ? (
        <form id={FORM_ID} noValidate onSubmit={(event) => { event.preventDefault(); save(); }}>
          <Suspense fallback={<PageSkeleton variant="form" />}>
            {fill.isError && <p role="alert" className="text-destructive">{Object.values(fill.fieldErrors)[0] ?? t('physio.patients_case_detail_page.save_error')}</p>}
            <SurveyForm readAnswers={reader} schema={data.schema} data={data.answers} errors={errors} readOnly={readOnly} onChange={setAnswers} />
          </Suspense>
        </form>
      ) : entry.isError ? (
        <ErrorState size="compact" onRetry={() => void entry.refetch()} retrying={entry.isFetching} />
      ) : (
        <PageSkeleton variant="form" />
      )}
    </FormModal>
  );
}
