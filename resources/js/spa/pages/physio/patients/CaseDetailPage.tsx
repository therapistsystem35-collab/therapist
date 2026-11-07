import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { Button, ButtonLink } from '@/components/common/Button';
import { FolderIcon } from '@/components/common/icons';
import { useState } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { Badge } from '@/components/common/Badge';
import { EntityHeader } from '@/components/common/layout/EntityHeader';
import { Cluster, Stack } from '@/components/common/layout/layout';
import { Page } from '@/components/common/layout/Page';
import { Tabs } from '@/components/common/Tabs';
import { isNotFound } from '@/lib/api/errors';
import { PatientRecordNav } from './PatientRecordNav';
import {
  useAddCaseSession,
  useAddSessionExercise,
  useAssignCaseTemplate,
  useCaseDetail,
  useCaseSession,
  useCaseSuggestions,
  useCloseCase,
  useDeleteCase,
  useDeleteCaseSession,
  useRecordSessionPayment,
  useReopenCase,
  useSaveCasePainMap,
  useSaveSessionTreatment,
  useUpdateCaseActivities,
  useUpdateCaseDischarge,
  useUpdateCaseInfo,
  useUpdateCaseNotes,
  useUpdateCaseReferral,
  type PainPoint,
} from '../../../lib/api/physio/cases';
import { useQueuePanelExport } from '../../../lib/api/queuePanelExport';
import { useFormModal } from '../../../lib/hooks/useFormModal';
import { usePageMeta } from '../../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';
import { CaseAssessmentsTab } from './case/CaseAssessmentsTab';
import { CaseBriefModal } from './case/CaseBriefModal';
import { CaseConfirms, type CaseConfirm } from './case/CaseConfirms';
import { CaseEditModals } from './case/CaseEditModals';
import { CaseMainTab } from './case/CaseMainTab';
import { CaseSessionsTab } from './case/CaseSessionsTab';
import { PainMapModal } from './case/PainMapModal';
import { SessionModals } from './case/SessionModals';
import { emptyActivities, emptyInfo, emptyReferral, emptySession, today, type CaseForms, type TemplateTarget } from './case/caseForms';

export function CaseDetailPage() {
  const [params, setParams] = useSearchParams();
  const navigate = useNavigate();
  const patientId = params.get('patient_id') ?? '';
  const caseId = params.get('case_id') ?? '';
  const sessionId = params.get('session_id') ?? '';
  const [tab, setTab] = useState<'main' | 'sessions' | 'assessments'>(() => (params.get('session_id') ? 'sessions' : 'main'));
  const caseExport = useQueuePanelExport('/physio-dashboard/exports/case-report');
  const programExport = useQueuePanelExport('/physio-dashboard/exports/exercise-program');
  const caseExporting = caseExport.isPending;
  const programExporting = programExport.isPending;
  const [confirm, setConfirm] = useState<CaseConfirm>(null);
  const [deleteText, setDeleteText] = useState('');
  const [briefOpen, setBriefOpen] = useState(false);

  const detail = useCaseDetail(patientId, caseId);
  const session = useCaseSession(patientId, caseId, sessionId);

  const selectSessionId = (id: string | null) => setParams((current) => {
    const next = new URLSearchParams(current);
    if (id === null) next.delete('session_id');
    else next.set('session_id', id);
    return next;
  });

  const info = useFormModal(useUpdateCaseInfo(patientId, caseId), { empty: emptyInfo, variables: (fields) => fields });
  const notes = useFormModal(useUpdateCaseNotes(patientId, caseId), { empty: () => ({ caseFieldEdit_notes: '' }), variables: (fields) => fields });
  const referral = useFormModal(useUpdateCaseReferral(patientId, caseId), { empty: emptyReferral, variables: (fields) => fields });
  const activities = useFormModal(useUpdateCaseActivities(patientId, caseId), { empty: emptyActivities, variables: (fields) => fields });
  const discharge = useFormModal(useUpdateCaseDischarge(patientId, caseId), { empty: () => ({ caseFieldEdit_discharge_summary: '' }), variables: (fields) => fields });
  const closeCase = useFormModal(useCloseCase(patientId, caseId), { empty: () => ({ closeCaseForm_end_date: today() }), variables: (fields) => fields });
  const painMap = useFormModal(useSaveCasePainMap(patientId, caseId), { empty: () => ({ points: [] as PainPoint[] }), variables: (fields) => fields });
  const template = useFormModal<{ template_id: string }, { sessionId: string | null; template_id: string }, unknown, TemplateTarget>(useAssignCaseTemplate(patientId, caseId), {
    empty: () => ({ template_id: '' }),
    variables: (fields, target) => ({ sessionId: target === 'session' ? sessionId : null, ...fields }),
  });
  const addSession = useFormModal(useAddCaseSession(patientId, caseId), {
    empty: emptySession,
    variables: (fields) => fields,
    onSaved: (created) => {
      selectSessionId(created.data.id);
      setTab('sessions');
    },
  });
  const treatment = useFormModal(useSaveSessionTreatment(patientId, caseId), {
    empty: () => ({ sessionTreatmentDraft: '' }),
    variables: (fields) => ({ sessionId, ...fields }),
  });
  const exercise = useFormModal(useAddSessionExercise(patientId, caseId), {
    empty: () => ({ exerciseForm_exercise_id: '' }),
    variables: (fields) => ({ sessionId, ...fields }),
  });
  const payment = useFormModal(useRecordSessionPayment(patientId, caseId), {
    empty: () => ({ amount: '', transactionDate: '' }),
    variables: (fields) => ({ sessionId, ...fields }),
  });
  const reopen = useReopenCase(patientId, caseId);
  const deleteCase = useDeleteCase(patientId, caseId);
  const deleteSession = useDeleteCaseSession(patientId, caseId);
  const suggestions = useCaseSuggestions(info.open);
  const forms: CaseForms = { info, notes, referral, activities, discharge, closeCase, painMap, template, addSession, treatment, exercise, payment };

  const data = detail.data;
  usePageMeta({
    title: data?.title ?? t('physio.patients_case_detail_page.case'),
    breadcrumbs: [
      { url: '/physio-dashboard/patients', label: t('physio.patients_case_detail_page.patients') },
      { url: data?.links.profile ?? null, label: data?.patient_name || t('physio.patients_case_detail_page.patient') },
      { url: null, label: data?.title || t('physio.patients_case_detail_page.case') },
    ],
  });

  function exportCase() {
    caseExport.mutate({ patient_id: patientId, case_id: caseId, sections: ['cases'] });
  }

  function exportProgram() {
    programExport.mutate({ patient_id: patientId, case_id: caseId, session_id: sessionId }, { onSettled: () => setConfirm(null) });
  }

  function selectSession(id: string) {
    selectSessionId(params.get('session_id') === id ? null : id);
    setTab('sessions');
  }

  function askDelete(which: 'delete' | 'delete-session') {
    setDeleteText('');
    setConfirm(which);
  }

  if (patientId === '' || caseId === '') {
    return <Page><EmptyState title={t('physio.patients_case_detail_page.case')} description={t('physio.patients_case_detail_page.open_a_case_from_a_patient_profile')} icon={FolderIcon} /></Page>;
  }

  const ids = `patient_id=${encodeURIComponent(patientId)}&case_id=${encodeURIComponent(caseId)}`;
  const caseUrl = `/physio-dashboard/patients/case?${ids}`;

  if (!data) {
    return (
      <Page>
        <Stack gap="6">
          <PatientRecordNav patientId={patientId} current="case" caseUrl={caseUrl} documentsUrl={`/physio-dashboard/patients/case-documents?${ids}`} />
          {detail.isPending ? (
            <PageSkeleton variant="detail" />
          ) : isNotFound(detail.error) ? (
            <EmptyState title={t('physio.patients_case_detail_page.case_not_found')} description={t('physio.patients_case_detail_page.case_not_found_hint')} icon={FolderIcon} />
          ) : (
            <ErrorState onRetry={() => void detail.refetch()} retrying={detail.isFetching} />
          )}
        </Stack>
      </Page>
    );
  }

  const deleting = deleteCase.isPending || deleteSession.isPending;
  return (
    <Page>
      <Stack gap="6">
        <PatientRecordNav patientId={patientId} current="case" profileUrl={data.links.profile} caseUrl={caseUrl} documentsUrl={data.links.documents} />

        <EntityHeader
          title={data.title}
          meta={data.patient_name}
          badges={(
            <Cluster>
              <Badge tone={data.closed ? 'neutral' : data.status === 'on_hold' ? 'warning' : 'success'}>{data.status_label}</Badge>
              {data.severity_label ? <Badge>{data.severity_label}</Badge> : null}
              {data.body_area ? <Badge>{data.body_area}</Badge> : null}
            </Cluster>
          )}
          actions={(
            <Cluster>
              <Button variant="primary" type="button" disabled={data.closed} onClick={() => addSession.openWith()}>{t('physio.patients_case_detail_page.add_session')}</Button>
              <ButtonLink to={`${data.links.documents}${data.closed ? '' : '&action=upload'}`} variant="secondary">{t('physio.patients_case_detail_page.upload_doc')}</ButtonLink>
              <Button variant="secondary" type="button" disabled={caseExporting} busy={caseExporting} busyLabel={t('physio.case_export.queuing')} onClick={exportCase}>{t('physio.case_export.export_case')}</Button>
              {data.brief_enabled ? (
                <Button variant="secondary" type="button" onClick={() => setBriefOpen(true)}>{t('physio.patients_case_detail_page.case_brief')}</Button>
              ) : null}
            </Cluster>
          )}
        />

        <Tabs
          label={t('physio.patients_case_detail_page.case_detail_sections')}
          value={tab}
          onChange={(id) => setTab(id as 'main' | 'sessions' | 'assessments')}
          tabs={[
            { id: 'main', label: t('physio.patients_case_detail_page.main') },
            { id: 'sessions', label: t('physio.patients_case_detail_page.sessions'), hint: data.sessions.length ? String(data.sessions.length) : undefined },
            { id: 'assessments', label: t('physio.patients_case_detail_page.assessments'), hint: data.assessments.length ? String(data.assessments.length) : undefined },
          ]}
        >
        {tab === 'main' ? (
          <CaseMainTab data={data} forms={forms} onReopen={() => reopen.mutate()} reopening={reopen.isPending} onDelete={() => askDelete('delete')} />
        ) : null}

        {tab === 'sessions' ? (
          <CaseSessionsTab
            data={data}
            sessionId={sessionId}
            session={session.data}
            sessionLoading={sessionId !== '' && session.isPending}
            sessionFailed={session.isError && session.data === undefined}
            onRetrySession={() => void session.refetch()}
            onSelect={selectSession}
            forms={forms}
            programExporting={programExporting}
            onProgramPdf={() => { if (session.data?.exercises_without_dose) setConfirm('program-pdf'); else exportProgram(); }}
            onDeleteSession={() => askDelete('delete-session')}
          />
        ) : null}

        {tab === 'assessments' ? <CaseAssessmentsTab data={data} template={template} /> : null}
        </Tabs>
      </Stack>

      <CaseEditModals data={data} forms={forms} suggestions={suggestions} />
      <PainMapModal data={data} painMap={painMap} />
      <SessionModals data={data} forms={forms} />

      <CaseConfirms
        confirm={confirm}
        onClose={() => setConfirm(null)}
        deleteText={deleteText}
        onDeleteText={setDeleteText}
        deleting={deleting}
        onDeleteCase={() => deleteCase.mutate(deleteText, { onSuccess: (result) => navigate(result.data.redirect) })}
        onDeleteSession={() => deleteSession.mutate({ sessionId, confirm: deleteText }, {
          onSuccess: () => {
            setConfirm(null);
            selectSessionId(null);
          },
        })}
        programExporting={programExporting}
        onProgramPdf={exportProgram}
        exercisesWithoutDose={session.data?.exercises_without_dose ?? 0}
      />

      <CaseBriefModal patientId={patientId} caseId={caseId} usage={data.usage} open={briefOpen} onClose={() => setBriefOpen(false)} />
    </Page>
  );
}
