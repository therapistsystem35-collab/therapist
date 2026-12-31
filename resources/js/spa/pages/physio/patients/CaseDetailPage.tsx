import { lazy, Suspense, useCallback, useEffect, useRef, useState, type ReactNode } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { Breadcrumb } from '@/components/common/Breadcrumb';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { Tabs, type TabItem } from '@/components/common/Tabs';
import { CaseClosedNotice, CaseStickyScope } from '@/components/common/casepage/CasePageParts';
import { scrollUnderCaseHeader } from '@/components/common/casepage/CaseSessionList';
import { FolderIcon } from '@/components/common/icons';
import { Stack } from '@/components/common/layout/layout';
import { Page } from '@/components/common/layout/Page';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { Text } from '@/components/common/Text';
import { isNotFound } from '@/lib/api/errors';
import { useCaseDetail, useCaseDocuments, useDeleteCase, useReopenCase, type CaseAssessment } from '../../../lib/api/physio/cases';
import { useCaseProgress } from '../../../lib/api/physio/caseProgress';
import { useCaseTabLayout } from '../../../lib/api/physio/caseTabs';
import { usePrefetchCaseSession, useSessionPanel } from '../../../lib/api/physio/caseSession';
import { useQueuePanelExport } from '../../../lib/api/queuePanelExport';
import { useMediaQuery } from '../../../lib/hooks/useMediaQuery';
import { usePageMeta } from '../../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';
import { formatNumber } from '@/lib/format';
import { CaseAssessmentsTab } from './case/CaseAssessmentsTab';
import { CaseBackgroundTab } from './case/CaseBackgroundTab';
import { CaseBriefModal } from './case/CaseBriefModal';
import { CaseConfirms } from './case/CaseConfirms';
import { CaseEditModals } from './case/CaseEditModals';
import { CaseFilesTab } from './case/CaseFilesTab';
import { CaseHeaderBar } from './case/CaseHeaderBar';
import { CaseOverviewTab } from './case/CaseOverviewTab';
import { CaseSessionsTab } from './case/CaseSessionsTab';
import { CustomizeLayoutModal } from './case/CustomizeLayoutModal';
import { AssignTemplateModal, RemoveTemplateModal } from './case/CaseTemplateModals';
import { NewSessionModal } from './case/NewSessionModal';
import { PainMapModal } from './case/PainMapModal';
import { UploadDocModal } from './case/UploadDocModal';
import { SessionCompareContext } from './case/session/SessionHeading';
import { CaseUnsavedProvider, useCaseHasUnsaved, useCaseLeaveGuard } from './case/caseUnsaved';
import { openSessionIndex, sessionsNewestFirst } from './case/caseFormat';
import { CASE_TABS, leavesCaseView, useCaseTab, visibleCaseTabs, type CaseTab } from './case/useCaseTab';
import { useCaseForms } from './case/useCaseForms';
import { CaseSessionPanel } from '@/pages/physio/patients/case/session/CaseSessionPanel';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.patients_case_detail_page.${key}`, replace);
const PATIENTS_URL = '/physio-dashboard/patients';
// Progress (and Chart.js with it) loads when its tab first opens.
const CaseProgressTab = lazy(() => import('./case/progress/CaseProgressTab'));
// ISNCSCI (the isncsci calculator and the body map with it) loads when its tab first opens.
const CaseIsncsciTab = lazy(() => import('./case/isncsci/CaseIsncsciTab').then((module) => ({ default: module.CaseIsncsciTab })));
// ICF (React Flow with it) loads when its tab first opens.
const CaseIcfTab = lazy(() => import('./case/icf/CaseIcfTab').then((module) => ({ default: module.CaseIcfTab })));
const noop = () => undefined;

export function CaseDetailPage() {
  return (
    <CaseUnsavedProvider>
      <CaseDetailContent />
    </CaseUnsavedProvider>
  );
}

/**
 * On a change of view (another tab; below 1280px also the Sessions list giving way to a session and back; not the
 * first render), when the page has scrolled past the top of the sticky header, scroll back so the new panel starts
 * right under it; a switch made at the top of the page leaves the breadcrumb in view. `skip`: the view places itself
 * (a row taking focus back as the list returns).
 */
function useScrollToTabTop(view: string, skip: boolean) {
  const sentinel = useRef<HTMLDivElement>(null);
  const first = useRef(true);

  useEffect(() => {
    if (first.current) {
      first.current = false;
      return;
    }
    if (skip) return;
    const marker = sentinel.current;
    const scroller = marker?.closest<HTMLElement>('[data-shell-body]');
    if (!marker || !scroller) return;
    const top = marker.getBoundingClientRect().top - scroller.getBoundingClientRect().top + scroller.scrollTop;
    if (scroller.scrollTop > top) scroller.scrollTop = top;
    // eslint-disable-next-line react-hooks/exhaustive-deps -- runs on a view switch only; `skip` is read at that moment
  }, [view]);

  return sentinel;
}

function CaseDetailContent() {
  const [params] = useSearchParams();
  const navigate = useNavigate();
  const patientId = params.get('patient_id') ?? '';
  const caseId = params.get('case_id') ?? '';
  const { tab, sessionId, compare, setTab, openSession, openCompare } = useCaseTab();
  // `?action=assign` and `?action=upload` are one-shot links (the patient pages and the dashboard): read once here; useCaseTab drops them from the URL.
  const [action] = useState(() => params.get('action'));
  const [actionDone, setActionDone] = useState(false);
  const caseExport = useQueuePanelExport('/physio-dashboard/exports/case-report');
  const [deleteOpen, setDeleteOpen] = useState(false);
  const [deleteText, setDeleteText] = useState('');
  const [briefOpen, setBriefOpen] = useState(false);
  const [uploadOpen, setUploadOpen] = useState(false);
  const [layoutOpen, setLayoutOpen] = useState(false);
  // The tabs this therapist switched off (Customize layout); until read, every tab shows.
  const tabLayout = useCaseTabLayout(patientId !== '' && caseId !== '');
  const hiddenTabs = tabLayout.data?.hidden ?? [];
  // The assessment open on the Assessments tab; null opens the default one (CaseAssessmentsTab's defaultAssessment).
  const [assessmentId, setAssessmentId] = useState<string | null>(null);
  const [removeTarget, setRemoveTarget] = useState<CaseAssessment | null>(null);

  const wide = useMediaQuery('(min-width: 1024px)');
  // From 1280px the Sessions tab is list and session side by side; below, one of them at a time.
  const split = useMediaQuery('(min-width: 1280px)');
  // The session row to give focus back to as the one-pane list returns (Back to sessions).
  const [returnId, setReturnId] = useState<string | null>(null);
  const comparisonOrigin = useRef<string | null>(null);
  const view = compare !== null ? 'compare' : tab === 'sessions' && !split ? `sessions:${sessionId === '' ? 'list' : 'session'}` : tab;
  const sentinel = useScrollToTabTop(view, returnId !== null);

  const listPosition = useRef<{ body: number; list: number } | null>(null);
  const restoringList = useRef(false);
  const rememberList = () => {
    const body = sentinel.current?.closest<HTMLElement>('[data-shell-body]');
    if (body) listPosition.current = {
      body: body.scrollTop,
      list: body.querySelector('[data-case-list-pane] ul')?.scrollTop ?? 0,
    };
  };
  useEffect(() => {
    if (view === 'compare' || !restoringList.current) return;
    const frame = requestAnimationFrame(() => {
      restoringList.current = false;
      const body = sentinel.current?.closest<HTMLElement>('[data-shell-body]');
      const position = listPosition.current;
      if (!body || !position) return;
      body.scrollTop = position.body;
      const list = body.querySelector('[data-case-list-pane] ul');
      if (list) list.scrollTop = position.list;
    });
    return () => cancelAnimationFrame(frame);
  }, [view, sentinel]);

  const detail = useCaseDetail(patientId, caseId);
  // Fetched with the case, for the Files tab's count; upload and delete replace it in the cache.
  const documents = useCaseDocuments(patientId, caseId);
  // The URL carries the id as encrypted when an earlier response was drawn; each response encrypts differently, so the row is matched by the case ordinal the (shared-cache) session read returns.
  const openSessionQuery = useSessionPanel(patientId, caseId, sessionId);
  const prefetchSession = usePrefetchCaseSession(patientId, caseId);
  // Progress is read once its tab (or Assessments, for the previous form's values) has been opened, then kept; Overview
  // only reads what is already cached.
  const readsProgress = tab === 'progress' || tab === 'assessments';
  const [progressSeen, setProgressSeen] = useState(readsProgress);
  if (readsProgress && !progressSeen) setProgressSeen(true);
  const progress = useCaseProgress(patientId, caseId, progressSeen);
  const data = detail.data;

  // Set when the user opens a session (and for a deep link): once its heading is drawn, the page brings it up under the
  // sticky header and focuses it. The latest session picked from 1280px is not a user's open: no scroll, no focus.
  const reveal = useRef(sessionId !== '');
  const sessionHeading = useRef<HTMLElement | null>(null);
  const showHeading = useCallback((heading: HTMLElement) => {
    // Split view already keeps list + panel in place — scrolling/focusing would jump the breadcrumb and sidebar.
    if (split) {
      return;
    }
    scrollUnderCaseHeader(heading);
    heading.focus({ preventScroll: true });
  }, [split]);
  const onHeadingReady = useCallback(
    (heading: HTMLElement) => {
      sessionHeading.current = heading;
      if (!reveal.current) return;
      reveal.current = false;
      showHeading(heading);
    },
    [showHeading],
  );

  const forms = useCaseForms(patientId, caseId, {
    onSessionAdded: (id) => {
      reveal.current = true;
      openSession(id);
    },
  });
  const { info, notes, referral, activities, discharge, closeCase, painMap, template, addSession, suggestions } = forms;
  const reopen = useReopenCase(patientId, caseId);
  const deleteCase = useDeleteCase(patientId, caseId);

  // Leaving with unsaved edits in the session panel asks first (Filament's unsaved-changes store), as does closing the
  // tab. The page's own switches go through `guard`; Back, Forward and links that change the page, the tab or the
  // session are caught by the blocker, once (a switch already confirmed is not asked again).
  const unsaved = useCaseHasUnsaved();
  const { guard, pass, asking, confirm, cancel } = useCaseLeaveGuard(unsaved, leavesCaseView);
  useEffect(() => {
    if (!unsaved) return undefined;
    const onLeave = (event: BeforeUnloadEvent) => {
      event.preventDefault();
    };
    window.addEventListener('beforeunload', onLeave);
    return () => window.removeEventListener('beforeunload', onLeave);
  }, [unsaved]);

  usePageMeta({ title: data?.title ?? text('case'), header: 'panel' });

  // From 1280px a Sessions tab with no session in the URL opens the latest one, replacing the URL entry (Back skips it).
  // Not while the case reloads (after a delete the list may still hold the deleted session).
  const latestId = data === undefined ? undefined : sessionsNewestFirst(data.sessions)[0]?.id;
  useEffect(() => {
    if (!split || tab !== 'sessions' || sessionId !== '' || compare !== null || latestId === undefined || detail.isFetching) return;
    reveal.current = false;
    pass(() => openSession(latestId, { replace: true }));
  }, [split, tab, sessionId, compare, latestId, detail.isFetching, pass, openSession]);

  // Once the list is back, its row has had its focus; later renders of the list leave focus alone.
  useEffect(() => {
    if (returnId !== null && sessionId === '') setReturnId(null);
  }, [returnId, sessionId]);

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
  const open = forms.openers(data);
  const goTab = (id: CaseTab) => guard(() => setTab(id));
  /** Opens one assessment on the Assessments tab (a pending one opens ready to fill). */
  const openAssessment = (entry: CaseAssessment) =>
    guard(() => {
      setAssessmentId(entry.id);
      setTab('assessments');
    });
  const digits = (value: number): string => formatNumber(value);
  // A tab's count is hidden at zero.
  const count = (value: number): string | undefined => (value > 0 ? digits(value) : undefined);

  const pendingCount = data.assessments.filter((item) => !item.filled).length;

  const sessions = sessionsNewestFirst(data.sessions);
  // Ignore a previous session's ordinal while the panel is still showing keepPreviousData.
  const openOrdinal = openSessionQuery.isPlaceholderData ? null : (openSessionQuery.data?.case_ordinal ?? null);
  const openIndex = openSessionIndex(sessions, sessionId, openOrdinal);
  // Newest first: the previous (older) session is the next row down. "Compare with previous" pairs the open session with it.
  const current = sessions[openIndex];
  const previous = openIndex >= 0 ? sessions[openIndex + 1] : undefined;
  /** Opens a session the user picked; with `replace` (previous / next) Back still returns to the list. */
  const showSession = (id: string, options?: { replace?: boolean }) =>
    guard(() => {
      // Only the one-pane Sessions view needs to scroll/focus the new heading; sidebar picks stay put.
      reveal.current = !split;
      openSession(id, options);
    });

  const compareSessions = (ids: [string, string]) => guard(() => {
    if (compare === null) {
      comparisonOrigin.current = current?.id ?? ids[0];
      if (tab !== 'sessions') listPosition.current = null;
      else if (split || !sessionId) rememberList();
    }
    openCompare(ids, { replace: compare !== null });
  });

  const tabs: TabItem[] = [
    { id: 'overview', label: text('overview') },
    { id: 'sessions', label: text('sessions'), hint: count(data.sessions.length) },
    { id: 'progress', label: text('progress') },
    { id: 'assessments', label: text('assessments'), hintTone: 'danger', hint: pendingCount > 0 ? text('pending_short', { count: pendingCount }) : undefined },
    { id: 'background', label: text('background') },
    { id: 'isncsci', label: t('physio.case_isncsci.tab') },
    { id: 'icf', label: t('physio.case_icf.tab') },
    { id: 'files', label: text('files'), hint: count(documents.data?.documents.length ?? 0) },
  ];
  const shownTabs = visibleCaseTabs(tabs, hiddenTabs, tab);

  const panels: Record<CaseTab, () => ReactNode> = {
    overview: () => (
      <CaseOverviewTab
        data={data}
        wide={wide}
        onEditSummary={open.editSummary}
        onEditNotes={open.editNotes}
        onEditDischarge={open.editDischarge}
        onPainMap={open.painMap}
        onAddSession={() => addSession.openWith()}
        onOpenSession={(id) => showSession(id)}
        onGoAssessments={() => {
          // The to-do opens the newest form still to fill.
          const pending = data.assessments.find((item) => !item.filled);
          if (pending) openAssessment(pending);
          else goTab('assessments');
        }}
        progress={progress.data}
        onGoProgress={() => goTab('progress')}
      />
    ),
    sessions: () => (
      <CaseSessionsTab
        patientId={patientId}
        caseId={caseId}
        data={data}
        wide={wide}
        split={split}
        selectedId={sessionId}
        selectedOrdinal={openOrdinal}
        returnId={returnId}
        onSelect={(id) => {
          // The open row again: bring its heading back into view.
          if (sessions[openIndex]?.id === id && sessionHeading.current?.isConnected) {
            showHeading(sessionHeading.current);
            return;
          }
          if (!split) rememberList();
          showSession(id);
        }}
        onBack={() =>
          guard(() => {
            setReturnId(sessions[openIndex]?.id ?? null);
            openSession(null);
          })
        }
        onStep={(id) => showSession(id, { replace: true })}
        onAddSession={() => addSession.openWith()}
        onPrefetch={prefetchSession}
        compare={compare}
        onCompare={compareSessions}
        onCloseCompare={() => guard(() => {
          restoringList.current = true;
          const origin = sessions.find((row) => row.id === comparisonOrigin.current);
          if (!split) setReturnId(origin?.id ?? null);
          openSession(split ? origin?.id ?? null : null);
        })}
        panel={sessionId === '' ? null : (
          <SessionCompareContext.Provider value={previous === undefined || current === undefined ? null : () => compareSessions([previous.id, current.id])}>
            <CaseSessionPanel
              patientId={patientId}
              caseId={caseId}
              sessionId={sessionId}
              caseClosed={closed}
              onHeadingReady={onHeadingReady}
              onChanged={noop}
              onDeleted={() => pass(() => openSession(null))}
            />
          </SessionCompareContext.Provider>
        )}
      />
    ),
    progress: () => (
      <Suspense fallback={<PageSkeleton variant="detail" />}>
        <CaseProgressTab onFill={openAssessment} onCompare={compareSessions} data={data} progress={progress} onAssign={(id) => template.openWith({ template_id: id })} onOpenAssessments={() => goTab('assessments')} />
      </Suspense>
    ),
    assessments: () => (
      <CaseAssessmentsTab
        patientId={patientId}
        caseId={caseId}
        data={data}
        progress={progress.data}
        selectedId={assessmentId}
        onDefault={setAssessmentId}
        onSelect={(entry) => {
          if (entry.id !== assessmentId) guard(() => setAssessmentId(entry.id));
        }}
        onAssign={() => template.openWith()}
        onDelete={setRemoveTarget}
        guard={guard}
      />
    ),
    background: () => <CaseBackgroundTab data={data} onEditReferral={open.editReferral} onEditActivities={open.editActivities} />,
    files: () => <CaseFilesTab patientId={patientId} caseId={caseId} closed={closed} documents={documents} onUpload={() => setUploadOpen(true)} />,
    isncsci: () => (
      <Suspense fallback={<PageSkeleton variant="detail" />}>
        <CaseIsncsciTab patientId={patientId} caseId={caseId} caseTitle={data.title} guard={guard} />
      </Suspense>
    ),
    icf: () => (
      <Suspense fallback={<PageSkeleton variant="detail" />}>
        <CaseIcfTab patientId={patientId} caseId={caseId} guard={guard} />
      </Suspense>
    ),
  };

  return (
    <Page>
      <Stack gap="3">
        {trail}
        {closed ? (
          <CaseClosedNotice>
            {closedBefore}
            <strong>{text('reopen_case')}</strong>
            {closedAfter ?? ''}
          </CaseClosedNotice>
        ) : null}

        <CaseStickyScope>
          <div ref={sentinel} aria-hidden="true" />
          <CaseHeaderBar
            data={data}
            wide={wide}
            exporting={caseExport.isPending}
            reopening={reopen.isPending}
            onAddSession={() => addSession.openWith()}
            onUpload={() => setUploadOpen(true)}
            onBrief={() => setBriefOpen(true)}
            onExport={() => caseExport.mutate({ patient_id: patientId, case_id: caseId, sections: ['cases'] })}
            onDischarge={open.editDischarge}
            onEdit={open.editCase}
            onCustomize={() => setLayoutOpen(true)}
            onClose={() => closeCase.openWith()}
            onReopen={() => reopen.mutate()}
            onDelete={() => {
              setDeleteText('');
              setDeleteOpen(true);
            }}
          />
          <Tabs
            appearance="underline"
            sticky
            tabs={shownTabs}
            value={tab}
            onChange={(id) => {
              if (id !== tab && (CASE_TABS as readonly string[]).includes(id)) goTab(id as CaseTab);
            }}
            label={text('case_sections')}
          >
            {panels[tab]()}
          </Tabs>
        </CaseStickyScope>
      </Stack>

      <CaseEditModals
        data={data}
        forms={{ info, notes, referral, activities, discharge, closeCase }}
        suggestions={suggestions}
        onWriteDischarge={() => {
          closeCase.close();
          open.editDischarge();
        }}
      />
      <NewSessionModal form={addSession} />
      <PainMapModal data={data} painMap={painMap} />
      <UploadDocModal patientId={patientId} caseId={caseId} open={uploadOpen} onClose={() => setUploadOpen(false)} />
      <AssignTemplateModal data={data} form={template} onAssigned={async (name) => {
        const updated = await detail.refetch();
        const entry = updated.data?.assessments.find((item) => item.name === name && !item.filled);
        if (!updated.isError && entry) openAssessment(entry);
        else goTab('assessments');
      }} />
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
      <CustomizeLayoutModal
        open={layoutOpen}
        onClose={() => setLayoutOpen(false)}
        tabs={tabs}
        hidden={hiddenTabs}
      />

      <ConfirmModal
        title={text('leave_title')}
        dialogId="case-discard"
        open={asking}
        onClose={() => {
          // A session opened by a navigation the user now keeps from happening (Add session's) is not revealed later.
          reveal.current = false;
          cancel();
        }}
        onConfirm={confirm}
        confirmLabel={t('kit.discard')}
        cancelLabel={t('kit.keep_editing')}
        variant="danger"
      >
        <Text>{text('leave_body')}</Text>
      </ConfirmModal>
    </Page>
  );
}
