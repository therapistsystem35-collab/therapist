import { useEffect, useState } from 'react';
import { useBlocker, useNavigate, useSearchParams } from 'react-router-dom';
import { Breadcrumb } from '@/components/common/Breadcrumb';
import { Button } from '@/components/common/Button';
import { DropdownMenu, DropdownMenuItem, DropdownMenuLinkItem, DropdownMenuSeparator } from '@/components/common/DropdownMenu';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { SoftButton } from '@/components/common/SoftButton';
import { CaseAnchorNav, CaseClosedNotice, CaseHeader } from '@/components/common/casepage/CasePageParts';
import {
  ArchiveIcon,
  ArchiveRestoreIcon,
  DownloadIcon,
  FileTextIcon,
  FolderIcon,
  Icon,
  LayoutGridIcon,
  PencilIcon,
  PlusIcon,
  SettingsIcon,
  SparklesIcon,
  Trash2Icon,
  UploadIcon,
} from '@/components/common/icons';
import { Stack } from '@/components/common/layout/layout';
import { Page } from '@/components/common/layout/Page';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { Text } from '@/components/common/Text';
import { isNotFound } from '@/lib/api/errors';
import { PanelLink } from '@/lib/navigation/PanelLink';
import { CollapsibleCard } from '@/components/common/CollapsibleCard';
import {
  useAddCaseSession,
  useAssignCaseTemplate,
  useCaseDetail,
  useCaseSuggestions,
  useCloseCase,
  useDeleteCase,
  useReopenCase,
  useSaveCasePainMap,
  useUpdateCaseActivities,
  useUpdateCaseDischarge,
  useUpdateCaseInfo,
  useUpdateCaseNotes,
  useUpdateCaseReferral,
  type CaseAssessment,
  type PainPoint,
} from '../../../lib/api/physio/cases';
import { useSessionPanel } from '../../../lib/api/physio/caseSession';
import { useQueuePanelExport } from '../../../lib/api/queuePanelExport';
import { useFormModal } from '../../../lib/hooks/useFormModal';
import { usePageMeta } from '../../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';
import { CaseBriefModal } from './case/CaseBriefModal';
import { CaseConfirms } from './case/CaseConfirms';
import { CaseEditModals } from './case/CaseEditModals';
import { CaseInfoSection } from './case/CaseInfoSection';
import { CaseLayoutModal } from './case/CaseLayoutModal';
import { CaseReferralSection } from './case/CaseReferralSection';
import { CaseSessionsSection } from './case/CaseSessionsSection';
import { CaseTextPreviewModal } from './case/CaseTextPreviewModal';
import { AssignTemplateModal, RemoveTemplateModal, TemplateEntryModal, type TemplateTarget } from './case/CaseTemplateModals';
import { NewSessionModal } from './case/NewSessionModal';
import { PainMapModal } from './case/PainMapModal';
import { UploadDocModal } from './case/UploadDocModal';
import { CaseUnsavedProvider, useCaseGuard, useCaseHasUnsaved } from './case/caseUnsaved';
import { emptyActivities, emptyInfo, emptyReferral, emptySession, today } from './case/caseForms';
import { useCaseLayoutPrefs } from './case/caseLayoutPrefs';
import { CaseSessionPanel } from '@/pages/physio/patients/case/session/CaseSessionPanel';
import { PatientRecordNav } from './PatientRecordNav';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);
const PATIENTS_URL = '/physio-dashboard/patients';

export function CaseDetailPage() {
  return (
    <CaseUnsavedProvider>
      <CaseDetailContent />
    </CaseUnsavedProvider>
  );
}

function CaseDetailContent() {
  const [params, setParams] = useSearchParams();
  const navigate = useNavigate();
  const patientId = params.get('patient_id') ?? '';
  const caseId = params.get('case_id') ?? '';
  const sessionId = params.get('session_id') ?? '';
  // `?action=assign` and `?action=upload` are one-shot links (the patient pages and the dashboard): read once, then dropped from the URL.
  const [action] = useState(() => params.get('action'));
  const [actionDone, setActionDone] = useState(false);
  const caseExport = useQueuePanelExport('/physio-dashboard/exports/case-report');
  const [deleteOpen, setDeleteOpen] = useState(false);
  const [deleteText, setDeleteText] = useState('');
  const [briefOpen, setBriefOpen] = useState(false);
  const [uploadOpen, setUploadOpen] = useState(false);
  const [layoutOpen, setLayoutOpen] = useState(false);
  const [preview, setPreview] = useState<{ title: string; body: string } | null>(null);
  const [templateTarget, setTemplateTarget] = useState<TemplateTarget | null>(null);
  const [removeTarget, setRemoveTarget] = useState<CaseAssessment | null>(null);
  const [assignedOpen, setAssignedOpen] = useState(false);
  // Bumped to open the Referral & Assessment card on demand (Templates menu item, phone nav); the card remounts open.
  const [templatesNonce, setTemplatesNonce] = useState(0);
  const [layout, setLayout] = useCaseLayoutPrefs();

  const detail = useCaseDetail(patientId, caseId);
  // The URL carries the id as encrypted when an earlier response was drawn; each response encrypts differently, so the card is matched by the case ordinal the (shared-cache) session read returns.
  const openSession = useSessionPanel(patientId, caseId, sessionId);
  const data = detail.data;

  useEffect(() => {
    if (params.get('action') === null) {
      return;
    }
    setParams((current) => {
      const next = new URLSearchParams(current);
      next.delete('action');
      return next;
    }, { replace: true });
  }, [params, setParams]);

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
  const template = useFormModal(useAssignCaseTemplate(patientId, caseId), {
    empty: () => ({ template_id: '' }),
    variables: (fields) => fields,
    onSaved: () => setAssignedOpen(true),
  });
  const addSession = useFormModal(useAddCaseSession(patientId, caseId), {
    empty: emptySession,
    variables: (fields) => fields,
    onSaved: (created) => selectSessionId(created.data.id),
  });
  const reopen = useReopenCase(patientId, caseId);
  const deleteCase = useDeleteCase(patientId, caseId);
  const suggestions = useCaseSuggestions(info.open);

  // Leaving with unsaved edits in the session panel asks first (Filament's unsaved-changes store), as does closing the tab.
  const unsaved = useCaseHasUnsaved();
  const { guard, pending, confirm, cancel } = useCaseGuard(unsaved);
  // Only leaving the page counts: picking a session changes the query string, and has its own prompt.
  const blocker = useBlocker(({ currentLocation, nextLocation }) => unsaved && currentLocation.pathname !== nextLocation.pathname);
  useEffect(() => {
    if (!unsaved) return undefined;
    const onLeave = (event: BeforeUnloadEvent) => {
      event.preventDefault();
    };
    window.addEventListener('beforeunload', onLeave);
    return () => window.removeEventListener('beforeunload', onLeave);
  }, [unsaved]);

  usePageMeta({ title: data?.title ?? text('case'), header: 'panel' });

  useEffect(() => {
    if (templatesNonce === 0) return;
    document.getElementById('case-referral-assessment')?.scrollIntoView?.({ behavior: 'smooth', block: 'start' });
  }, [templatesNonce]);

  // The one-shot links open their modal once the case is loaded.
  useEffect(() => {
    if (actionDone || data === undefined || data.closed) return;
    if (action === 'upload') {
      setUploadOpen(true);
    } else if (action === 'assign') {
      template.openWith();
    } else {
      return;
    }
    setActionDone(true);
    // eslint-disable-next-line react-hooks/exhaustive-deps -- runs once, when the case first loads
  }, [data, action, actionDone]);

  const showTemplates = () => {
    setLayout({ showReferral: true });
    setTemplatesNonce((nonce) => nonce + 1);
  };

  if (patientId === '' || caseId === '') {
    return <Page><EmptyState title={text('case')} description={text('open_a_case_from_a_patient_profile')} icon={FolderIcon} /></Page>;
  }

  const trail = (
    <Breadcrumb
      appearance="page"
      truncate
      items={[
        { url: PATIENTS_URL, label: text('patients') },
        { url: data?.links.profile ?? null, label: data?.patient_name || text('patient') },
        { url: null, label: data?.title || text('case') },
      ]}
    />
  );

  if (!data) {
    return (
      <Page>
        <Stack gap="3">
          {trail}
          {detail.isPending ? (
            <PageSkeleton variant="detail" />
          ) : isNotFound(detail.error) ? (
            <EmptyState title={text('case_not_found')} description={text('case_not_found_hint')} icon={FolderIcon} />
          ) : (
            <ErrorState onRetry={() => void detail.refetch()} retrying={detail.isFetching} />
          )}
        </Stack>
      </Page>
    );
  }

  const closed = data.closed;
  const [closedBefore, closedAfter] = text('closed_notice', { action: '\u0000' }).split('\u0000');

  function openEdit() {
    info.openWith({
      caseEdit_diagnose: data?.diagnose ?? '',
      caseEdit_injury_type: data?.injury_type ?? '',
      caseEdit_cause: data?.cause ?? '',
      caseEdit_status: data?.status === 'on_hold' ? 'on_hold' : 'active',
      caseEdit_severity: data?.severity ?? '',
      caseEdit_body_area: data?.body_area ?? '',
      caseEdit_notes: data?.notes ?? '',
      caseEdit_discharge_summary: data?.discharge_summary ?? '',
    });
  }

  const gear = (
    <DropdownMenu
      align="end"
      appearance="physio"
      label={text('case_actions')}
      trigger={(
        <Button variant="outlined" size="record" iconOnly type="button" aria-label={text('case_actions')} icon={<Icon icon={SettingsIcon} />}>{text('case_actions')}</Button>
      )}
    >
      <DropdownMenuItem icon={<Icon icon={FileTextIcon} />} onSelect={showTemplates}>{text('templates')}</DropdownMenuItem>
      <DropdownMenuLinkItem>
        <PanelLink to={data.links.documents}><Icon icon={FolderIcon} />{text('documents')}</PanelLink>
      </DropdownMenuLinkItem>
      <DropdownMenuItem icon={<Icon icon={LayoutGridIcon} />} onSelect={() => setLayoutOpen(true)}>{text('page_layout')}</DropdownMenuItem>
      <DropdownMenuSeparator />
      {closed ? null : <DropdownMenuItem icon={<Icon icon={PencilIcon} />} onSelect={openEdit}>{text('edit_case')}</DropdownMenuItem>}
      <DropdownMenuItem
        icon={<Icon icon={DownloadIcon} />}
        disabled={caseExport.isPending}
        onSelect={() => caseExport.mutate({ patient_id: patientId, case_id: caseId, sections: ['cases'] })}
      >
        {caseExport.isPending ? t('physio.case_export.queuing') : t('physio.case_export.export_case')}
      </DropdownMenuItem>
      {closed ? (
        <DropdownMenuItem icon={<Icon icon={ArchiveRestoreIcon} />} disabled={reopen.isPending} onSelect={() => reopen.mutate()}>{text('reopen_case')}</DropdownMenuItem>
      ) : (
        <DropdownMenuItem icon={<Icon icon={ArchiveIcon} />} onSelect={() => closeCase.openWith()}>{text('close_case')}</DropdownMenuItem>
      )}
      {closed ? null : (
        <>
          <DropdownMenuSeparator />
          <DropdownMenuItem tone="danger" icon={<Icon icon={Trash2Icon} />} onSelect={() => { setDeleteText(''); setDeleteOpen(true); }}>{text('delete_case')}</DropdownMenuItem>
        </>
      )}
    </DropdownMenu>
  );

  return (
    <Page>
      <Stack gap="3">
        {trail}
        <PatientRecordNav
          patientId={patientId}
          current="case"
          profileUrl={data.links.profile}
          patientName={data.patient_name}
          compactOnly
        />
        {closed ? (
          <CaseClosedNotice>
            {closedBefore}
            <strong>{text('reopen_case')}</strong>
            {closedAfter ?? ''}
          </CaseClosedNotice>
        ) : null}

        <CaseHeader
          title={data.title || text('case')}
          actions={(
            <>
              {closed ? null : (
                <Button variant="primary" size="record" type="button" icon={<Icon icon={PlusIcon} />} onClick={() => addSession.openWith()}>{text('add_session')}</Button>
              )}
              {closed ? null : (
                <SoftButton tone="info" icon={<Icon icon={UploadIcon} />} onClick={() => setUploadOpen(true)}>{text('upload_doc')}</SoftButton>
              )}
              {data.brief_enabled ? (
                <SoftButton tone="info" icon={<Icon icon={SparklesIcon} />} onClick={() => setBriefOpen(true)}>{text('case_brief')}</SoftButton>
              ) : null}
              {gear}
            </>
          )}
        />

        <CaseAnchorNav
          label={text('case_sections')}
          items={[
            { id: 'overview', label: text('overview'), href: '#case-info-section' },
            { id: 'sessions', label: text('sessions'), href: '#patient-case-sessions' },
            { id: 'templates', label: text('templates'), onSelect: showTemplates },
            { id: 'files', label: text('files'), onSelect: () => navigate(data.links.documents) },
          ]}
        />

        <CaseInfoSection
          data={data}
          onEditNotes={() => notes.openWith({ caseFieldEdit_notes: data.notes ?? '' })}
          onEditDischarge={() => discharge.openWith({ caseFieldEdit_discharge_summary: data.discharge_summary ?? '' })}
          onPreview={(title, body) => setPreview({ title, body })}
          onPainMap={() => painMap.openWith({ points: data.pain_points })}
        />

        {layout.showReferral ? (
          <CaseReferralSection
            key={templatesNonce}
            data={data}
            forceOpen={templatesNonce > 0 || action === 'assign'}
            onEditReferral={() => referral.openWith({
              caseReferralEdit_reffered_by: data.referral_form.reffered_by ?? '',
              caseReferralEdit_referred_date: data.referral_form.referred_date ?? '',
              caseReferralEdit_note: data.referral_form.note ?? '',
              caseReferralEdit_pmh: data.referral_form.pmh ?? '',
              caseReferralEdit_family_history: data.referral_form.family_history ?? '',
              caseReferralEdit_general_health_status: data.referral_form.general_health_status ?? '',
              caseReferralEdit_referral_medication: data.referral_form.referral_medication ?? '',
              caseReferralEdit_diagnosis: data.referral_form.diagnosis ?? '',
            })}
            onEditActivities={() => activities.openWith({
              caseActivitiesEdit_activities_personal: data.activities_form.personal ?? '',
              caseActivitiesEdit_activities_work: data.activities_form.work ?? '',
              caseActivitiesEdit_activities_leisure: data.activities_form.leisure ?? '',
              caseActivitiesEdit_activities_devices: data.activities_form.devices ?? '',
            })}
            onPreview={(title, body) => setPreview({ title, body })}
            onAssign={() => template.openWith()}
            onFill={(entry) => setTemplateTarget({ entry, mode: 'fill' })}
            onView={(entry) => setTemplateTarget({ entry, mode: 'view' })}
            onDelete={setRemoveTarget}
          />
        ) : null}

        {closed && data.discharge_summary ? (
          <CollapsibleCard
            id="discharge-summary-card"
            title={text('discharge_summary')}
            subtitle={text('discharge_card_subtitle')}
            collapsedSubtitle={text('tap_to_expand')}
            defaultOpen
            persistKey="theralink.physio.caseDetail.dischargeOpen"
          >
            <Text preWrap>{data.discharge_summary}</Text>
          </CollapsibleCard>
        ) : null}

        <CaseSessionsSection
          data={data}
          selectedId={sessionId}
          selectedOrdinal={openSession.data?.case_ordinal ?? null}
          showPainProgression={layout.showPainProgression}
          onSelect={(id, active) => guard(() => selectSessionId(active ? null : id))}
          onNewSession={() => addSession.openWith()}
          panel={sessionId === '' ? null : (
            <CaseSessionPanel
              key={sessionId}
              patientId={patientId}
              caseId={caseId}
              sessionId={sessionId}
              caseClosed={closed}
              onChanged={() => void detail.refetch()}
              onDeleted={() => {
                selectSessionId(null);
                void detail.refetch();
              }}
            />
          )}
        />
      </Stack>

      <CaseEditModals data={data} forms={{ info, notes, referral, activities, discharge, closeCase }} suggestions={suggestions} />
      <NewSessionModal form={addSession} />
      <PainMapModal data={data} painMap={painMap} />
      <CaseTextPreviewModal preview={preview} onClose={() => setPreview(null)} />
      <CaseLayoutModal open={layoutOpen} onClose={() => setLayoutOpen(false)} layout={layout} onChange={setLayout} />
      <UploadDocModal patientId={patientId} caseId={caseId} open={uploadOpen} onClose={() => setUploadOpen(false)} documentsUrl={data.links.documents} />
      <AssignTemplateModal data={data} form={template} successOpen={assignedOpen} onSuccessClose={() => setAssignedOpen(false)} onViewTemplates={showTemplates} />
      <TemplateEntryModal patientId={patientId} caseId={caseId} target={templateTarget} onClose={() => setTemplateTarget(null)} />
      <RemoveTemplateModal patientId={patientId} caseId={caseId} entry={removeTarget} onClose={() => setRemoveTarget(null)} />

      <CaseConfirms
        open={deleteOpen}
        onClose={() => setDeleteOpen(false)}
        deleteText={deleteText}
        onDeleteText={setDeleteText}
        deleting={deleteCase.isPending}
        onDeleteCase={() => deleteCase.mutate(deleteText, { onSuccess: (result) => navigate(result.data.redirect) })}
      />

      <CaseBriefModal patientId={patientId} caseId={caseId} usage={data.usage} open={briefOpen} onClose={() => setBriefOpen(false)} />

      <ConfirmModal
        title={text('leave_title')}
        dialogId="case-discard"
        open={pending !== null || blocker.state === 'blocked'}
        onClose={() => {
          cancel();
          if (blocker.state === 'blocked') blocker.reset();
        }}
        onConfirm={() => {
          confirm();
          if (blocker.state === 'blocked') blocker.proceed();
        }}
        confirmLabel={t('kit.discard')}
        cancelLabel={t('kit.keep_editing')}
        variant="danger"
      >
        <Text>{text('leave_body')}</Text>
      </ConfirmModal>
    </Page>
  );
}
