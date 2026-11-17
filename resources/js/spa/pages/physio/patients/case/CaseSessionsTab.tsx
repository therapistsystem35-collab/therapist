import { Badge } from '@/components/common/Badge';
import { BoxList, BoxRow } from '@/components/common/BoxList';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { RowButton } from '@/components/common/RowButton';
import { Subsection } from '@/components/common/Subsection';
import { Text } from '@/components/common/Text';
import { Tooltip } from '@/components/common/Tooltip';
import { Cluster, Stack } from '@/components/common/layout/layout';
import type { CaseDetail, CaseSession } from '../../../../lib/api/physio/cases';
import { t } from '@/lib/i18n/t';
import { formatServerDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import type { CaseForms } from './caseForms';

export function CaseSessionsTab({ data, sessionId, session, sessionLoading, sessionFailed, onRetrySession, onSelect, forms, programExporting, onProgramPdf, onDeleteSession }: {
  data: CaseDetail;
  sessionId: string;
  session: CaseSession | undefined;
  /** A session is picked and its details are on their way. */
  sessionLoading: boolean;
  sessionFailed: boolean;
  onRetrySession: () => void;
  onSelect: (id: string) => void;
  forms: Pick<CaseForms, 'treatment' | 'exercise' | 'template' | 'payment'>;
  programExporting: boolean;
  onProgramPdf: () => void;
  onDeleteSession: () => void;
}) {
  const { treatment, exercise, template, payment } = forms;
  const { locale } = useLocale();

  return (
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
                  title={formatServerDay(card.date_label, locale, card.date)}
                  meta={[
                    card.duration ? t('physio.patients_case_detail_page.minutes_short', { count: card.duration }) : '',
                    card.pain_before !== null || card.pain_after !== null
                      ? t('physio.patients_case_detail_page.pain_change', { before: card.pain_before ?? '—', after: card.pain_after ?? '—' })
                      : '',
                  ].filter(Boolean).join(' · ')}
                  onClick={() => onSelect(card.id)}
                />
              );
            })}
          </Stack>
        )}
      </Card>

      {session ? (
        <Stack gap="4">
          <Card title={formatServerDay(session.date_label, locale, session.date)}>
            <Stack gap="4">
              <Subsection
                title={t('physio.patients_case_detail_page.treatment')}
                actions={!data.closed ? (
                  <Button variant="secondary" size="sm" type="button" onClick={() => treatment.openWith({ sessionTreatmentDraft: session.treatment ?? '' })}>{t('physio.patients_case_detail_page.edit')}</Button>
                ) : undefined}
              >
                <Text preWrap>
                  {session.treatment || t('physio.patients_case_detail_page.no_treatment_notes')}
                </Text>
              </Subsection>

              <Subsection
                title={t('physio.patients_case_detail_page.exercises')}
                actions={(
                  <Cluster>
                    {session.exercises.length > 0 ? (
                      <Button
                        variant="secondary"
                        size="sm"
                        type="button"
                        disabled={programExporting}
                        busy={programExporting}
                        busyLabel={t('physio.case_export.queuing')}
                        onClick={onProgramPdf}
                      >{t('physio.case_export.download_pdf')}</Button>
                    ) : null}
                    {!data.closed ? (
                      <Button variant="secondary" size="sm" type="button" onClick={() => exercise.openWith()}>{t('physio.patients_case_detail_page.add')}</Button>
                    ) : null}
                  </Cluster>
                )}
              >
                {session.exercises.length === 0 ? (
                  <EmptyState size="compact" title={t('physio.patients_case_detail_page.no_exercises_logged')} description={t('physio.patients_case_detail_page.add_an_exercise_to_this_session')} />
                ) : (
                  <BoxList>
                    {session.exercises.map((row) => {
                      const dose = [
                        row.sets ? t('physio.patients_case_detail_page.sets_sets', { sets: row.sets }) : '',
                        row.reps ? t('physio.patients_case_detail_page.reps_reps', { reps: row.reps }) : '',
                      ].join('').trim();
                      return (
                        <BoxRow
                          key={row.id}
                          trailing={dose !== '' ? <Text as="span" tone="muted">{dose}</Text> : undefined}
                        >
                          <Tooltip label={row.name}>
                            <Text as="span" truncate>{row.name}</Text>
                          </Tooltip>
                        </BoxRow>
                      );
                    })}
                  </BoxList>
                )}
              </Subsection>

              <Subsection
                title={t('physio.patients_case_detail_page.templates')}
                actions={!data.closed ? (
                  <Button variant="secondary" size="sm" type="button" onClick={() => template.openWith(undefined, 'session')}>{t('physio.patients_case_detail_page.assign')}</Button>
                ) : undefined}
              >
                {session.templates.length === 0 ? (
                  <Text tone="muted">{t('physio.patients_case_detail_page.no_templates_assigned')}</Text>
                ) : (
                  <BoxList>
                    {session.templates.map((row) => (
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
                  <Button variant="secondary" size="sm" type="button" onClick={() => payment.openWith({ amount: '', transactionDate: session.date ?? '' })}>{t('physio.patients_case_detail_page.record')}</Button>
                ) : undefined}
              >
                <Text>
                  {session.payment.total} · {session.payment.count === 1 ? t('physio.patients_case_detail_page.one_payment') : t('physio.patients_case_detail_page.many_payments', { count: session.payment.count })}
                </Text>
              </Subsection>

              {!data.closed ? (
                <Button variant="danger" type="button" onClick={onDeleteSession}>{t('physio.patients_case_detail_page.delete_session')}</Button>
              ) : null}
            </Stack>
          </Card>
        </Stack>
      ) : sessionFailed ? (
        <Card>
          <ErrorState size="compact" onRetry={onRetrySession} />
        </Card>
      ) : sessionLoading ? (
        <Card>
          <PageSkeleton variant="detail" />
        </Card>
      ) : data.sessions.length > 0 ? (
        <Card>
          <Text tone="muted">{t('physio.patients_case_detail_page.select_a_session_to_view_treatment_exercises')}</Text>
        </Card>
      ) : null}
    </div>
  );
}
