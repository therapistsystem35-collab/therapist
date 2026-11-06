import { ErrorState } from '@/components/common/ErrorState';
import { Text } from '@/components/common/Text';
import { Textarea } from '@/components/common/Textarea';
import { Select } from '@/components/common/Select';
import { Input } from '@/components/common/Input';
import { Field } from '@/components/common/Field';
import { Button, ButtonLink } from '@/components/common/Button';
import { BoxList, BoxRow } from '@/components/common/BoxList';
import { RowButton } from '@/components/common/RowButton';
import { Subsection } from '@/components/common/Subsection';
import { useState } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Alert } from '@/components/common/Alert';
import { Badge } from '@/components/common/Badge';
import { Card } from '@/components/common/Card';
import { DescriptionList } from '@/components/common/DescriptionList';
import { DetailHeader } from '@/components/common/layout/DetailHeader';
import { EmptyState } from '@/components/common/EmptyState';
import { Cluster, Grid, Stack } from '@/components/common/layout/layout';
import { Page } from '@/components/common/layout/Page';
import { TabLinks, Tabs } from '@/components/common/Tabs';
import { PainMapImage } from '@/components/common/canvas/pain-map/PainMapImage';
import {
  useAddCaseSession,
  useAddSessionExercise,
  useAssignCaseTemplate,
  useCaseBrief,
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
  useSessionExerciseOptions,
  useStartCaseBrief,
  useUpdateCaseActivities,
  useUpdateCaseDischarge,
  useUpdateCaseInfo,
  useUpdateCaseNotes,
  useUpdateCaseReferral,
  type CaseActivitiesFields,
  type CaseInfoFields,
  type CaseReferralFields,
  type CaseSessionFields,
  type PainPoint,
} from '../../../lib/api/physio/cases';
import { queuePanelExport } from '../../../lib/api/queuePanelExport';
import { useFormModal, type FormModalState } from '../../../lib/hooks/useFormModal';
import { usePageMeta } from '../../../lib/shell/pageMeta';
import { Meter } from '@/components/common/Meter';
import { DatePicker } from '@/components/common/DatePicker';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { t, tChoice } from '@/lib/i18n/t';
import { BriefDiff, BriefHistory } from './CaseBriefExtras';

const today = () => new Date().toISOString().slice(0, 10);

const emptyInfo = (): CaseInfoFields => ({
  caseEdit_diagnose: '',
  caseEdit_injury_type: '',
  caseEdit_cause: '',
  caseEdit_status: 'active',
  caseEdit_severity: '',
  caseEdit_body_area: '',
  caseEdit_notes: null,
  caseEdit_discharge_summary: null,
});

const emptyReferral = (): CaseReferralFields => ({
  caseReferralEdit_reffered_by: '',
  caseReferralEdit_referred_date: '',
  caseReferralEdit_note: '',
  caseReferralEdit_pmh: '',
  caseReferralEdit_family_history: '',
  caseReferralEdit_general_health_status: '',
  caseReferralEdit_referral_medication: '',
  caseReferralEdit_diagnosis: '',
});

const emptyActivities = (): CaseActivitiesFields => ({
  caseActivitiesEdit_activities_personal: '',
  caseActivitiesEdit_activities_work: '',
  caseActivitiesEdit_activities_leisure: '',
  caseActivitiesEdit_activities_devices: '',
});

const emptySession = (): CaseSessionFields => ({
  sessionForm_date: today(),
  sessionForm_duration: '45',
  sessionForm_pain_before: '0',
  sessionForm_pain_after: '0',
  sessionForm_notes: '',
});

type TemplateTarget = 'case' | 'session';

export function CaseDetailPage() {
  const [params, setParams] = useSearchParams();
  const navigate = useNavigate();
  const patientId = params.get('patient_id') ?? '';
  const caseId = params.get('case_id') ?? '';
  const sessionId = params.get('session_id') ?? '';
  const [tab, setTab] = useState<'main' | 'sessions' | 'assessments'>('main');
  const [briefTab, setBriefTab] = useState<'brief' | 'diff' | 'history'>('brief');
  const [caseExporting, setCaseExporting] = useState(false);
  const [programExporting, setProgramExporting] = useState(false);
  const [confirm, setConfirm] = useState<'delete' | 'delete-session' | 'program-pdf' | null>(null);
  const [severity, setSeverity] = useState('mild');
  const [deleteText, setDeleteText] = useState('');
  const [briefOpen, setBriefOpen] = useState(false);

  const detail = useCaseDetail(patientId, caseId);
  const session = useCaseSession(patientId, caseId, sessionId);
  const brief = useCaseBrief(patientId, caseId, briefOpen);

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
  const startBrief = useStartCaseBrief(patientId, caseId);
  const exercises = useSessionExerciseOptions(exercise.open);
  const suggestions = useCaseSuggestions(info.open);

  const data = detail.data;
  usePageMeta({
    title: data?.title ?? t('physio.patients_case_detail_page.case'),
    breadcrumbs: [
      { url: '/physio-dashboard/patients', label: t('physio.patients_case_detail_page.patients') },
      { url: data?.links.profile ?? null, label: data?.patient_name || t('physio.patients_case_detail_page.patient') },
      { url: null, label: data?.title || t('physio.patients_case_detail_page.case') },
    ],
  });

  async function exportCase() {
    setCaseExporting(true);
    await queuePanelExport('/physio-dashboard/exports/case-report', { patient_id: patientId, case_id: caseId, sections: ['cases'] });
    setCaseExporting(false);
  }

  async function exportProgram() {
    setProgramExporting(true);
    await queuePanelExport('/physio-dashboard/exports/exercise-program', { patient_id: patientId, case_id: caseId, session_id: sessionId });
    setProgramExporting(false);
    setConfirm(null);
  }

  function selectSession(id: string) {
    selectSessionId(params.get('session_id') === id ? null : id);
    setTab('sessions');
  }

  function askDelete(which: 'delete' | 'delete-session') {
    setDeleteText('');
    setConfirm(which);
  }

  if (!data) {
    return (
      <Page>
        {detail.isError ? <ErrorState onRetry={() => void detail.refetch()} retrying={detail.isFetching} /> : <Text tone="muted">{t('physio.patients_case_detail_page.loading_case')}</Text>}
      </Page>
    );
  }

  const filledActivities = data.activities.filter((field) => field.value);
  const deleting = deleteCase.isPending || deleteSession.isPending;
  return (
    <Page>
      <Stack gap="6">

        <TabLinks
          label={t('physio.patients_case_detail_page.patient_record')}
          current="case"
          tabs={[
            { id: 'overview', label: t('physio.patients_case_detail_page.overview'), to: data.links.profile },
            { id: 'case', label: t('physio.patients_case_detail_page.case'), to: `/physio-dashboard/patients/case?patient_id=${encodeURIComponent(patientId)}&case_id=${encodeURIComponent(caseId)}` },
            { id: 'files', label: t('physio.patients_case_detail_page.files'), to: data.links.documents },
          ]}
        />

        <DetailHeader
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
              <Button variant="secondary" type="button" disabled={caseExporting} busy={caseExporting} busyLabel={t('physio.case_export.queuing')} onClick={() => void exportCase()}>{t('physio.case_export.export_case')}</Button>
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
          <div className="grid gap-4 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]">
            <Stack gap="4">
              <Card title={t('physio.patients_case_detail_page.case_info')}>
                <Stack gap="3">
                <DescriptionList
                  columns={2}
                  items={[
                    { label: t('physio.patients_case_detail_page.case_type'), value: data.injury_type || '—' },
                    { label: t('physio.patients_case_detail_page.cause'), value: data.cause || '—' },
                    {
                      label: t('physio.patients_case_detail_page.diagnosis'),
                      value: data.diagnose || 'No diagnosis yet',
                    },
                    { label: t('physio.patients_case_detail_page.status'), value: data.status_label },
                    { label: t('physio.patients_case_detail_page.severity'), value: data.severity_label || '—' },
                    { label: t('physio.patients_case_detail_page.body_area'), value: data.body_area || '—' },
                    {
                      label: t('physio.patients_case_detail_page.timeline'),
                      value: (
                        <span>
                          {data.injury_date_label ?? '—'}
                          {data.end_date_label ? <> → {data.end_date_label}</> : <>{t('physio.patients_case_detail_page.ongoing')}</>}
                        </span>
                      ),
                    },
                  ]}
                />
                {!data.assessment_completed && !data.diagnose ? (
                  <Alert tone="neutral">{t('physio.patients_case_detail_page.assign_and_fill_a_physical_examination')}</Alert>
                ) : null}
                </Stack>
              </Card>

              <Card title={t('physio.patients_case_detail_page.pain_map')}>
                <RowButton
                  leading={<PainMapImage variant="thumb" points={data.pain_points} alt={t('physio.patients_case_detail_page.pain_map_thumbnail')} />}
                  title={`${data.pain_points.length} point${data.pain_points.length === 1 ? '' : 's'}`}
                  onClick={() => painMap.openWith({ points: data.pain_points })}
                />
              </Card>

              <Cluster>
                {!data.closed ? (
                  <Button
                    variant="secondary"
                    type="button"
                    onClick={() => info.openWith({
                      caseEdit_diagnose: data.diagnose ?? '',
                      caseEdit_injury_type: data.injury_type ?? '',
                      caseEdit_cause: data.cause ?? '',
                      caseEdit_status: data.status === 'on_hold' ? 'on_hold' : 'active',
                      caseEdit_severity: data.severity ?? '',
                      caseEdit_body_area: data.body_area ?? '',
                      caseEdit_notes: data.notes,
                      caseEdit_discharge_summary: data.discharge_summary,
                    })}
                  >{t('physio.patients_case_detail_page.edit_case')}</Button>
                ) : null}
                {!data.closed ? (
                  <Button variant="secondary" type="button" onClick={() => closeCase.openWith()}>{t('physio.patients_case_detail_page.close_case')}</Button>
                ) : (
                  <Button variant="secondary" type="button" disabled={reopen.isPending} busy={reopen.isPending} onClick={() => reopen.mutate()}>{t('physio.patients_case_detail_page.reopen_case')}</Button>
                )}
                {!data.closed ? (
                  <Button variant="danger" type="button" onClick={() => askDelete('delete')}>{t('physio.patients_case_detail_page.delete_case')}</Button>
                ) : null}
              </Cluster>
            </Stack>

            <Stack gap="4">
              <BlockCard
                title={t('physio.patients_case_detail_page.notes')}
                text={data.notes}
                empty="No notes yet"
                onEdit={data.closed ? undefined : () => notes.openWith({ caseFieldEdit_notes: data.notes ?? '' })}
              />
              <BlockCard
                title={t('physio.patients_case_detail_page.referral')}
                text={data.referral.map((field) => `${field.label}: ${field.value}`).join('\n') || null}
                empty="No referral details"
                onEdit={data.closed ? undefined : () => referral.openWith({
                  caseReferralEdit_reffered_by: data.referral_form.reffered_by ?? '',
                  caseReferralEdit_referred_date: data.referral_form.referred_date ?? '',
                  caseReferralEdit_note: data.referral_form.note ?? '',
                  caseReferralEdit_pmh: data.referral_form.pmh ?? '',
                  caseReferralEdit_family_history: data.referral_form.family_history ?? '',
                  caseReferralEdit_general_health_status: data.referral_form.general_health_status ?? '',
                  caseReferralEdit_referral_medication: data.referral_form.referral_medication ?? '',
                  caseReferralEdit_diagnosis: data.referral_form.diagnosis ?? '',
                })}
              />
              <BlockCard
                title={t('physio.patients_case_detail_page.activities')}
                text={filledActivities.map((field) => `${field.label}:\n${field.value}`).join('\n\n') || null}
                empty="No activities recorded"
                onEdit={data.closed ? undefined : () => activities.openWith({
                  caseActivitiesEdit_activities_personal: data.activities_form.personal ?? '',
                  caseActivitiesEdit_activities_work: data.activities_form.work ?? '',
                  caseActivitiesEdit_activities_leisure: data.activities_form.leisure ?? '',
                  caseActivitiesEdit_activities_devices: data.activities_form.devices ?? '',
                })}
              />
              <BlockCard
                title={t('physio.patients_case_detail_page.discharge_summary')}
                text={data.discharge_summary}
                empty="No discharge summary"
                onEdit={data.closed ? undefined : () => discharge.openWith({ caseFieldEdit_discharge_summary: data.discharge_summary ?? '' })}
              />
            </Stack>
          </div>
        ) : null}

        {tab === 'sessions' ? (
          <div className="grid gap-4 lg:grid-cols-[16rem_minmax(0,1fr)]">
            <Card title={t('physio.patients_case_detail_page.sessions')}>
              {data.sessions.length === 0 ? (
                <EmptyState title={t('physio.patients_case_detail_page.no_sessions_yet')} description={t('physio.patients_case_detail_page.add_a_session_to_record_treatment_exercises')} size="compact" />
              ) : (
                <Stack gap="2">
                  {data.sessions.map((card) => {
                    const selected = sessionId === card.id;
                    return (
                      <RowButton
                        key={card.id}
                        selected={selected}
                        title={card.date_label}
                        meta={`${card.duration ? `${card.duration} min` : ''}${card.pain_before !== null || card.pain_after !== null
                          ? `${card.duration ? ' · ' : ''}Pain ${card.pain_before ?? '—'}→${card.pain_after ?? '—'}`
                          : ''}`}
                        onClick={() => selectSession(card.id)}
                      />
                    );
                  })}
                </Stack>
              )}
            </Card>

            {session.data ? (
              <Stack gap="4">
                <Card title={session.data.date_label}>
                  <Stack gap="4">
                    <Subsection
                      title={t('physio.patients_case_detail_page.treatment')}
                      actions={!data.closed ? (
                        <Button variant="secondary" size="sm" type="button" onClick={() => treatment.openWith({ sessionTreatmentDraft: session.data?.treatment ?? '' })}>{t('physio.patients_case_detail_page.edit')}</Button>
                      ) : undefined}
                    >
                      <Text preWrap>
                        {session.data.treatment || t('physio.patients_case_detail_page.no_treatment_notes')}
                      </Text>
                    </Subsection>

                    <Subsection
                      title={t('physio.patients_case_detail_page.exercises')}
                      actions={(
                        <Cluster>
                          {session.data.exercises.length > 0 ? (
                            <Button
                              variant="secondary"
                              size="sm"
                              type="button"
                              disabled={programExporting}
                              busy={programExporting}
                              busyLabel={t('physio.case_export.queuing')}
                              onClick={() => { if (session.data?.exercises_without_dose) setConfirm('program-pdf'); else void exportProgram(); }}
                            >{t('physio.case_export.download_pdf')}</Button>
                          ) : null}
                          {!data.closed ? (
                            <Button variant="secondary" size="sm" type="button" onClick={() => exercise.openWith()}>{t('physio.patients_case_detail_page.add')}</Button>
                          ) : null}
                        </Cluster>
                      )}
                    >
                      {session.data.exercises.length === 0 ? (
                        <EmptyState size="compact" title={t('physio.patients_case_detail_page.no_exercises_logged')} description={t('physio.patients_case_detail_page.add_an_exercise_to_this_session')} />
                      ) : (
                        <BoxList>
                          {session.data.exercises.map((row) => (
                            <BoxRow key={row.id}>
                              {row.name}
                              {row.sets ? t('physio.patients_case_detail_page.sets_sets', { sets: row.sets }) : ''}
                              {row.reps ? t('physio.patients_case_detail_page.reps_reps', { reps: row.reps }) : ''}
                            </BoxRow>
                          ))}
                        </BoxList>
                      )}
                    </Subsection>

                    <Subsection
                      title={t('physio.patients_case_detail_page.templates')}
                      actions={!data.closed ? (
                        <Button variant="secondary" size="sm" type="button" onClick={() => template.openWith(undefined, 'session')}>{t('physio.patients_case_detail_page.assign')}</Button>
                      ) : undefined}
                    >
                      {session.data.templates.length === 0 ? (
                        <Text tone="muted">{t('physio.patients_case_detail_page.no_templates_assigned')}</Text>
                      ) : (
                        <BoxList>
                          {session.data.templates.map((row) => (
                            <BoxRow key={row.id} trailing={<Badge tone={row.filled ? 'success' : 'neutral'}>{row.filled ? t('physio.patients_case_detail_page.filled') : t('physio.patients_case_detail_page.pending')}</Badge>}>
                              {row.name}
                            </BoxRow>
                          ))}
                        </BoxList>
                      )}
                    </Subsection>

                    <Subsection
                      title={t('physio.patients_case_detail_page.payment')}
                      actions={!data.closed ? (
                        <Button variant="secondary" size="sm" type="button" onClick={() => payment.openWith({ amount: '', transactionDate: session.data?.date ?? '' })}>{t('physio.patients_case_detail_page.record')}</Button>
                      ) : undefined}
                    >
                      <Text>
                        {session.data.payment.total} · {session.data.payment.count}{t('physio.patients_case_detail_page.payment_2')}{session.data.payment.count === 1 ? '' : 's'}
                      </Text>
                    </Subsection>

                    {!data.closed ? (
                      <Button variant="danger" type="button" onClick={() => askDelete('delete-session')}>{t('physio.patients_case_detail_page.delete_session')}</Button>
                    ) : null}
                  </Stack>
                </Card>
              </Stack>
            ) : data.sessions.length > 0 ? (
              <Card>
                <Text tone="muted">{t('physio.patients_case_detail_page.select_a_session_to_view_treatment_exercises')}</Text>
              </Card>
            ) : null}
          </div>
        ) : null}

        {tab === 'assessments' ? (
          <div>
            <Card
              title={t('physio.patients_case_detail_page.assessments')}
              actions={
                !data.closed ? (
                  <Button variant="secondary" type="button" onClick={() => template.openWith(undefined, 'case')}>{t('physio.patients_case_detail_page.assign_template')}</Button>
                ) : undefined
              }
            >
              {data.assessments.length === 0 ? (
                <EmptyState title={t('physio.patients_case_detail_page.no_assessments_yet')} description={t('physio.patients_case_detail_page.assign_a_case_template_to_start_an')} size="compact" />
              ) : (
                <BoxList>
                  {data.assessments.map((row) => (
                    <BoxRow key={row.id} trailing={<Badge tone={row.filled ? 'success' : 'neutral'}>{row.filled ? t('physio.patients_case_detail_page.done') : t('physio.patients_case_detail_page.pending')}</Badge>}>
                      {row.name}
                    </BoxRow>
                  ))}
                </BoxList>
              )}
            </Card>
          </div>
        ) : null}
        </Tabs>
      </Stack>

      <FormModal title={t('physio.patients_case_detail_page.add_session')} dialogId="add-session" submitLabel={t('physio.patients_case_detail_page.save_session')} busyLabel={t('physio.patients_case_detail_page.saving')} {...addSession.modal}>
        <Grid>
          <Field id="session-date" label={t('physio.patients_case_detail_page.date')} error={addSession.errors.sessionForm_date}>
            <DatePicker id="session-date" value={addSession.fields.sessionForm_date} onChange={(value) => addSession.set({ sessionForm_date: value })} />
          </Field>
          <Field id="session-duration" label={t('physio.patients_case_detail_page.duration_minutes')} error={addSession.errors.sessionForm_duration}>
            <Input id="session-duration" value={addSession.fields.sessionForm_duration} onChange={(event) => addSession.set({ sessionForm_duration: event.target.value })} />
          </Field>
        </Grid>
      </FormModal>

      <FormModal title={t('physio.patients_case_detail_page.case_info')} dialogId="edit-case" size="wide" submitLabel={t('physio.patients_case_detail_page.save_changes')} busyLabel={t('physio.patients_case_detail_page.saving')} {...info.modal}>
        <Grid>
          <Field id="case-diagnose" label={t('physio.patients_case_detail_page.diagnosis')} error={info.errors.caseEdit_diagnose} full>
            <Input id="case-diagnose" value={info.fields.caseEdit_diagnose} onChange={(event) => info.set({ caseEdit_diagnose: event.target.value })} />
          </Field>
          <Field id="case-type" label={t('physio.patients_case_detail_page.case_type')} error={info.errors.caseEdit_injury_type}>
            <Input id="case-type" value={info.fields.caseEdit_injury_type} suggestions={suggestions?.injury_types} onChange={(event) => info.set({ caseEdit_injury_type: event.target.value })} />
          </Field>
          <Field id="case-cause" label={t('physio.patients_case_detail_page.cause')} error={info.errors.caseEdit_cause}>
            <Input id="case-cause" value={info.fields.caseEdit_cause} suggestions={suggestions?.causes} onChange={(event) => info.set({ caseEdit_cause: event.target.value })} />
          </Field>
          <Field id="case-status" label={t('physio.patients_case_detail_page.status')} error={info.errors.caseEdit_status}>
            <Select id="case-status" value={info.fields.caseEdit_status} onChange={(event) => info.set({ caseEdit_status: event.target.value })}>
              <option value="active">{t('physio.patients_case_detail_page.active')}</option>
              <option value="on_hold">{t('physio.patients_case_detail_page.on_hold')}</option>
            </Select>
          </Field>
          <Field id="case-severity" label={t('physio.patients_case_detail_page.severity')} error={info.errors.caseEdit_severity}>
            <Select id="case-severity" value={info.fields.caseEdit_severity} onChange={(event) => info.set({ caseEdit_severity: event.target.value })}>
              <option value="">—</option>
              <option value="mild">{t('physio.patients_case_detail_page.mild')}</option>
              <option value="moderate">{t('physio.patients_case_detail_page.moderate')}</option>
              <option value="severe">{t('physio.patients_case_detail_page.severe')}</option>
            </Select>
          </Field>
          <Field id="case-body-area" label={t('physio.patients_case_detail_page.body_area')} error={info.errors.caseEdit_body_area} full>
            <Select id="case-body-area" value={info.fields.caseEdit_body_area} onChange={(event) => info.set({ caseEdit_body_area: event.target.value })}>
              {data.body_areas.map((area) => <option key={area} value={area}>{area}</option>)}
            </Select>
          </Field>
        </Grid>
      </FormModal>

      <TextModal title={t('physio.patients_case_detail_page.notes')} dialogId="case-notes" form={notes} field="caseFieldEdit_notes" />
      <FormModal title={t('physio.patients_case_detail_page.referral')} dialogId="referral" size="wide" submitLabel={t('physio.patients_case_detail_page.save_changes')} busyLabel={t('physio.patients_case_detail_page.saving')} {...referral.modal}>
        <Grid>
          <Field id="referral-by" label={t('physio.patients_case_detail_page.referred_by')} error={referral.errors.caseReferralEdit_reffered_by}>
            <Input id="referral-by" value={referral.fields.caseReferralEdit_reffered_by} onChange={(event) => referral.set({ caseReferralEdit_reffered_by: event.target.value })} />
          </Field>
          <Field id="referral-date" label={t('physio.patients_case_detail_page.date_of_referral')} error={referral.errors.caseReferralEdit_referred_date}>
            <DatePicker id="referral-date" value={referral.fields.caseReferralEdit_referred_date} onChange={(value) => referral.set({ caseReferralEdit_referred_date: value })} />
          </Field>
          <Field id="referral-note" label={t('physio.patients_case_detail_page.chief_complaint')} error={referral.errors.caseReferralEdit_note} full>
            <Textarea id="referral-note" value={referral.fields.caseReferralEdit_note} onChange={(event) => referral.set({ caseReferralEdit_note: event.target.value })} />
          </Field>
        </Grid>
      </FormModal>
      <FormModal title={t('physio.patients_case_detail_page.activities')} dialogId="activities" size="wide" submitLabel={t('physio.patients_case_detail_page.save_changes')} busyLabel={t('physio.patients_case_detail_page.saving')} {...activities.modal}>
        <Grid>
          <Field id="act-personal" label={t('physio.patients_case_detail_page.personal_activities')} error={activities.errors.caseActivitiesEdit_activities_personal} full>
            <Textarea id="act-personal" value={activities.fields.caseActivitiesEdit_activities_personal} onChange={(event) => activities.set({ caseActivitiesEdit_activities_personal: event.target.value })} />
          </Field>
          <Field id="act-work" label={t('physio.patients_case_detail_page.work_activities')} error={activities.errors.caseActivitiesEdit_activities_work} full>
            <Textarea id="act-work" value={activities.fields.caseActivitiesEdit_activities_work} onChange={(event) => activities.set({ caseActivitiesEdit_activities_work: event.target.value })} />
          </Field>
          <Field id="act-leisure" label={t('physio.patients_case_detail_page.leisure_activities')} error={activities.errors.caseActivitiesEdit_activities_leisure} full>
            <Textarea id="act-leisure" value={activities.fields.caseActivitiesEdit_activities_leisure} onChange={(event) => activities.set({ caseActivitiesEdit_activities_leisure: event.target.value })} />
          </Field>
          <Field id="act-devices" label={t('physio.patients_case_detail_page.devices')} error={activities.errors.caseActivitiesEdit_activities_devices} full>
            <Textarea id="act-devices" value={activities.fields.caseActivitiesEdit_activities_devices} onChange={(event) => activities.set({ caseActivitiesEdit_activities_devices: event.target.value })} />
          </Field>
        </Grid>
      </FormModal>
      <TextModal title={t('physio.patients_case_detail_page.discharge_summary')} dialogId="case-discharge" form={discharge} field="caseFieldEdit_discharge_summary" />

      <FormModal
        title={t('physio.patients_case_detail_page.pain_map_2')}
        subtitle={t('physio.patients_case_detail_page.case_info_2')}
        dialogId="pain-map"
        size="wide"
        dirty={!data.closed && JSON.stringify(painMap.fields.points) !== JSON.stringify(data.pain_points)}
        {...painMap.modal}
      >
        {data.closed ? <Text>{t('physio.patients_case_detail_page.this_case_is_closed_the_pain_map_is_read')}</Text> : (
          <SegmentedControl
            label={t('physio.patients_case_detail_page.severity')}
            value={severity}
            onChange={setSeverity}
            options={['mild', 'moderate', 'severe'].map((level) => ({ value: level, label: t(`physio.patients_case_detail_page.${level}`) }))}
          />
        )}
        <PainMapImage
          variant="full"
          points={painMap.fields.points}
          alt={t('physio.patients_case_detail_page.pain_map_body_chart')}
          onPlace={data.closed ? undefined : (x, y) => painMap.set({ points: [...painMap.fields.points, { x, y, severity }] })}
        />
        {painMap.errors.points ? <Text role="alert" tone="danger">{painMap.errors.points}</Text> : null}
        <Cluster>
          <Text tone="muted">{painMap.fields.points.length}{t('physio.patients_case_detail_page.points')}</Text>
          {!data.closed ? (
            <>
              <Button variant="secondary" type="button" onClick={() => painMap.set({ points: painMap.fields.points.slice(0, -1) })}>{t('physio.patients_case_detail_page.undo')}</Button>
              <Button variant="secondary" type="button" onClick={() => painMap.set({ points: [] })}>{t('physio.patients_case_detail_page.clear')}</Button>
              <Button variant="primary" type="button" disabled={painMap.pending} onClick={painMap.submit} busy={painMap.pending} busyLabel={t('physio.patients_case_detail_page.saving')}>{t('physio.patients_case_detail_page.save_pain_map')}</Button>
            </>
          ) : null}
        </Cluster>
      </FormModal>

      <FormModal title={t('physio.patients_case_detail_page.treatment')} dialogId="treatment" submitLabel={t('physio.patients_case_detail_page.save_treatment')} busyLabel={t('physio.patients_case_detail_page.saving')} {...treatment.modal}>
        <Field id="session-treatment" label={t('physio.patients_case_detail_page.treatment_notes')} error={treatment.errors.sessionTreatmentDraft}>
          <Textarea id="session-treatment" value={treatment.fields.sessionTreatmentDraft} onChange={(event) => treatment.set({ sessionTreatmentDraft: event.target.value })} />
        </Field>
      </FormModal>

      <FormModal title={t('physio.patients_case_detail_page.add_exercise')} dialogId="add-exercise" submitLabel={t('physio.patients_case_detail_page.add_exercise')} busyLabel={t('physio.patients_case_detail_page.adding')} {...exercise.modal}>
        {exercises.data?.length ? (
          <Field id="select-exercise" label={t('physio.patients_case_detail_page.exercise')} error={exercise.errors.exerciseForm_exercise_id}>
            <Select id="select-exercise" value={exercise.fields.exerciseForm_exercise_id} onChange={(event) => exercise.set({ exerciseForm_exercise_id: event.target.value })}>
              <option value="">{t('physio.patients_case_detail_page.select_an_exercise')}</option>
              {exercises.data.map((row) => <option key={row.id} value={row.id}>{row.name}</option>)}
            </Select>
          </Field>
        ) : <Text tone="muted">{t('physio.patients_case_detail_page.no_active_exercises')}</Text>}
      </FormModal>

      <FormModal title={t('physio.patients_case_detail_page.record_payment')} dialogId="session-payment" submitLabel={t('physio.patients_case_detail_page.record_payment')} busyLabel={t('physio.patients_case_detail_page.recording')} {...payment.modal}>
        <Grid>
          <Field id="payment-amount" label={t('physio.patients_case_detail_page.amount')} error={payment.errors['paymentForm.amount']}>
            <Input id="payment-amount" value={payment.fields.amount} onChange={(event) => payment.set({ amount: event.target.value })} />
          </Field>
          <Field id="payment-date" label={t('physio.patients_case_detail_page.payment_date')} error={payment.errors['paymentForm.transactionDate']}>
            <DatePicker id="payment-date" value={payment.fields.transactionDate} onChange={(value) => payment.set({ transactionDate: value })} />
          </Field>
        </Grid>
      </FormModal>

      <FormModal title={t('physio.patients_case_detail_page.assign_template')} dialogId="assign-template" submitLabel={t('physio.patients_case_detail_page.assign')} busyLabel={t('physio.patients_case_detail_page.assigning')} {...template.modal}>
        <Field id="select-template" label={t('physio.patients_case_detail_page.template')} error={template.errors.template_id}>
          <Select id="select-template" value={template.fields.template_id} onChange={(event) => template.set({ template_id: event.target.value })}>
            <option value="">{t('physio.patients_case_detail_page.select_a_template')}</option>
            {data.assignable_templates.map((row) => <option key={row.id} value={row.id}>{row.name}</option>)}
          </Select>
        </Field>
      </FormModal>

      <FormModal title={t('physio.patients_case_detail_page.close_case')} dialogId="close-case" submitLabel={t('physio.patients_case_detail_page.close_case')} busyLabel={t('physio.patients_case_detail_page.closing')} {...closeCase.modal}>
        <Field id="close-end-date" label={t('physio.patients_case_detail_page.end_date')} error={closeCase.errors.closeCaseForm_end_date}>
          <DatePicker id="close-end-date" value={closeCase.fields.closeCaseForm_end_date} onChange={(value) => closeCase.set({ closeCaseForm_end_date: value })} />
        </Field>
      </FormModal>

      <ConfirmModal
        title={t('physio.patients_case_detail_page.delete_case_2')}
        open={confirm === 'delete'}
        dialogId="delete-case"
        locked={deleting}
        onClose={() => setConfirm(null)}
        onConfirm={() => deleteCase.mutate(deleteText, { onSuccess: (result) => navigate(result.data.redirect) })}
        confirmDisabled={deleteText !== 'DELETE' || deleting}
        variant="danger"
      >
        <p>{t('physio.patients_case_detail_page.type_delete_to_remove_this_case')}</p>
        <Input aria-label={t('physio.patients_case_detail_page.type_delete')} value={deleteText} onChange={(event) => setDeleteText(event.target.value)} />
      </ConfirmModal>
      <ConfirmModal
        title={t('physio.patients_case_detail_page.delete_session_2')}
        open={confirm === 'delete-session'}
        dialogId="delete-session"
        locked={deleting}
        onClose={() => setConfirm(null)}
        onConfirm={() => deleteSession.mutate({ sessionId, confirm: deleteText }, {
          onSuccess: () => {
            setConfirm(null);
            selectSessionId(null);
          },
        })}
        confirmDisabled={deleteText !== 'DELETE' || deleting}
        variant="danger"
      >
        <p>{t('physio.patients_case_detail_page.type_delete_to_remove_this_session')}</p>
        <Input aria-label={t('physio.patients_case_detail_page.type_delete')} value={deleteText} onChange={(event) => setDeleteText(event.target.value)} />
      </ConfirmModal>

      <FormModal title={t('physio.patients_case_detail_page.case_brief')} subtitle={data.usage.enabled ? `${data.usage.used} of ${data.usage.limit}` : t('physio.patients_case_detail_page.not_enabled')} open={briefOpen} dialogId="case-brief" size="wide" locked={startBrief.isPending} onClose={() => setBriefOpen(false)}>
        <Meter value={data.usage.percent} label={t('physio.patients_case_detail_page.case_brief_usage')} valueText={`${data.usage.used} of ${data.usage.limit}`} />
        <Tabs
          label={t('physio.patients_case_detail_page.case_brief')}
          value={briefTab}
          onChange={(id) => setBriefTab(id as 'brief' | 'diff' | 'history')}
          tabs={[
            { id: 'brief', label: t('physio.case_brief_history.tab_brief') },
            { id: 'diff', label: t('physio.case_brief_history.tab_diff') },
            { id: 'history', label: t('physio.case_brief_history.tab_history'), hint: brief.data?.history.length ? String(brief.data.history.length) : undefined },
          ]}
        >
          {briefTab === 'brief' ? (
            <>
              {brief.data?.failed_message ? <p role="alert">{brief.data.failed_message}</p> : null}
              {(brief.data?.sections_en ?? []).map((section, index) => (
                <article key={`${section.heading ?? 'section'}-${index}`}>
                  {section.heading ? <h3>{section.heading}</h3> : null}
                  {section.body ? <p>{section.body}</p> : null}
                </article>
              ))}
              <Button variant="primary" type="button" disabled={startBrief.isPending || brief.data?.can_generate === false} onClick={() => startBrief.mutate()} busy={startBrief.isPending} busyLabel={brief.data?.generate_busy_label ?? t('physio.patients_case_detail_page.starting')}>{brief.data?.generate_label ?? t('physio.patients_case_detail_page.start')}</Button>
            </>
          ) : null}
          {briefTab === 'diff' ? <BriefDiff patientId={patientId} caseId={caseId} /> : null}
          {briefTab === 'history' ? <BriefHistory patientId={patientId} caseId={caseId} items={brief.data?.history ?? []} /> : null}
        </Tabs>
      </FormModal>

      <ConfirmModal
        title={t('physio.case_export.program_title')}
        dialogId="program-pdf-confirm"
        open={confirm === 'program-pdf'}
        locked={programExporting}
        onClose={() => setConfirm(null)}
        onConfirm={() => void exportProgram()}
        confirmLabel={t('physio.case_export.download')}
        busy={programExporting}
        busyLabel={t('physio.case_export.queuing')}
      >
        <p>{tChoice('physio.case_export.program_body', session.data?.exercises_without_dose ?? 0, { count: session.data?.exercises_without_dose ?? 0 })}</p>
      </ConfirmModal>

    </Page>
  );
}


function BlockCard({ title, text, empty, onEdit }: { title: string; text: string | null; empty: string; onEdit?: () => void }) {
  return (
    <Card
      title={title}
      actions={onEdit ? <Button variant="secondary" size="sm" type="button" onClick={onEdit}>{t('physio.patients_case_detail_page.edit')}</Button> : undefined}
    >
      {text ? <Text preWrap>{text}</Text> : <Text tone="muted">{empty}</Text>}
    </Card>
  );
}

/** One long text field of the case (notes, discharge summary) in its own modal. */
function TextModal<TField extends string>({
  title,
  dialogId,
  form,
  field,
}: {
  title: string;
  dialogId: string;
  form: FormModalState<Record<TField, string>, never>;
  field: TField;
}) {
  return (
    <FormModal title={title} dialogId={dialogId} submitLabel={t('physio.patients_case_detail_page.save_changes')} busyLabel={t('physio.patients_case_detail_page.saving')} {...form.modal}>
      <Textarea aria-label={title} value={form.fields[field]} onChange={(event) => form.set({ [field]: event.target.value } as Partial<Record<TField, string>>)} />
      {form.errors[field] ? <Text role="alert" tone="danger">{form.errors[field]}</Text> : null}
    </FormModal>
  );
}
