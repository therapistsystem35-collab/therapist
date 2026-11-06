import { ErrorState } from '@/components/common/ErrorState';
import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { DescriptionList } from '@/components/common/DescriptionList';
import { EmptyState } from '@/components/common/EmptyState';
import { ChevronLeftIcon, ChevronRightIcon } from '@/components/common/icons';
import { Cluster, Stack } from '@/components/common/layout/layout';
import { Meter } from '@/components/common/Meter';
import { Text } from '@/components/common/Text';
import { t, tChoice } from '@/lib/i18n/t';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';

type Question = {
  number: number;
  label: string;
  type_label: string;
  response_count: number;
  deactivated: boolean;
  kind: string;
  buckets: { label: string; count: number; percent: number }[];
  average: string | null;
  minimum: string | null;
  maximum: string | null;
  samples: { patient: string; value: string }[];
  sample_total: number;
};
type Overview = { collecting: boolean; total: number; filled: number; first_entry_id: string | null; questions: Question[] };
type Line = { kind: string; label: string; value: string; deactivated: boolean };
type Submission = {
  id: string;
  patient: string;
  context: string;
  filled_at: string | null;
  index: number | null;
  total: number | null;
  previous_id: string | null;
  next_id: string | null;
  lines: Line[];
};

function QuestionCard({ question }: { question: Question }) {
  return (
    <Card
      title={question.label}
      subtitle={`${t('physio.template_responses.question', { number: question.number, type: question.type_label })} · ${tChoice('physio.template_responses.responses', question.response_count, { count: question.response_count })}`}
    >
      <Stack gap="3">
        {question.deactivated ? <Cluster><Badge tone="warning">{t('physio.template_responses.deactivated')}</Badge></Cluster> : null}
        {question.response_count === 0 ? <Text tone="muted">{t('physio.template_responses.no_answers_card')}</Text> : null}
        {question.average !== null ? <Text>{t('physio.template_responses.average', { value: question.average })}</Text> : null}
        {question.minimum !== null && question.maximum !== null ? (
          <Text tone="muted">{t('physio.template_responses.range', { min: question.minimum, max: question.maximum })}</Text>
        ) : null}
        {question.kind === 'text' ? question.samples.map((sample, index) => (
          <DescriptionList key={`${sample.patient}-${index}`} items={[{ label: sample.patient, value: sample.value }]} />
        )) : question.buckets.map((bucket) => (
          <Stack key={bucket.label} gap="2">
            <Text>{bucket.label} · {bucket.count} · {bucket.percent}%</Text>
            <Meter value={bucket.percent} label={bucket.label} valueText={`${bucket.count}, ${bucket.percent}%`} />
          </Stack>
        ))}
        {question.kind === 'text' && question.sample_total > question.samples.length ? (
          <Text tone="muted">{t('physio.template_responses.more_answers', { shown: question.samples.length, total: question.sample_total })}</Text>
        ) : null}
      </Stack>
    </Card>
  );
}

/** Responses tab of the template editor: Overview first, then one submission at a time with the arrows. */
export function TemplateResponsesPanel({ templateId }: { templateId: string }) {
  const [entryId, setEntryId] = useState<string | null>(null);
  const base = `/physio/templates/${encodeURIComponent(templateId)}/responses`;
  const overview = useQuery({
    queryKey: queryKeys.physio.templateResponses(templateId),
    queryFn: async () => (await api.get<{ data: Overview }>(base)).data.data,
  });
  const submission = useQuery({
    queryKey: queryKeys.physio.templateResponse(templateId, entryId ?? ''),
    enabled: entryId !== null,
    retry: false,
    queryFn: async () => (await api.get<{ data: Submission }>(`${base}/${encodeURIComponent(entryId ?? '')}`)).data.data,
  });

  if (overview.isError && overview.data === undefined) return <ErrorState size="compact" onRetry={() => void overview.refetch()} retrying={overview.isFetching} />;
  if (overview.isLoading || !overview.data) return <Text tone="muted">{t('physio.template_responses.loading')}</Text>;
  const data = overview.data;
  if (!data.collecting) {
    return <EmptyState title={t('physio.template_responses.not_collecting')} description={t('physio.template_responses.not_collecting_body')} />;
  }
  if (data.total === 0) {
    return <EmptyState title={t('physio.template_responses.no_submissions')} description={t('physio.template_responses.no_submissions_body')} />;
  }

  const current = entryId !== null ? submission.data : undefined;
  const missing = entryId !== null && isAxiosError(submission.error) && submission.error.response?.status === 404;

  return (
    <Stack gap="4">
      <Cluster>
        <Button
          variant="secondary"
          size="sm"
          iconOnly
          type="button"
          aria-label={t('physio.template_responses.previous')}
          icon={<ChevronLeftIcon aria-hidden="true" />}
          disabled={entryId === null}
          onClick={() => setEntryId(current?.previous_id ?? null)}
        >{t('physio.template_responses.previous')}</Button>
        <Text>
          {current && current.index !== null && current.total !== null
            ? `${t('physio.template_responses.position', { index: current.index, total: current.total })} · ${current.patient}`
            : t('physio.template_responses.overview')}
        </Text>
        <Button
          variant="secondary"
          size="sm"
          iconOnly
          type="button"
          aria-label={t('physio.template_responses.next')}
          icon={<ChevronRightIcon aria-hidden="true" />}
          disabled={entryId === null ? data.first_entry_id === null : !current?.next_id}
          onClick={() => setEntryId(entryId === null ? data.first_entry_id : current?.next_id ?? null)}
        >{t('physio.template_responses.next')}</Button>
      </Cluster>

      {submission.isError && !missing ? <ErrorState size="compact" onRetry={() => void submission.refetch()} retrying={submission.isFetching} /> : null}

      {entryId === null ? (
        <>
          <Text tone="muted">{t('physio.template_responses.filled_count', { filled: data.filled, total: data.total })}</Text>
          {data.questions.length === 0 ? (
            <EmptyState title={t('physio.template_responses.no_questions')} description={t('physio.template_responses.no_questions_body')} />
          ) : (
            <div className="grid gap-4 md:grid-cols-2">
              {data.questions.map((question) => <QuestionCard key={question.number} question={question} />)}
            </div>
          )}
        </>
      ) : null}

      {missing ? <EmptyState title={t('physio.template_responses.missing')} description={t('physio.template_responses.missing_body')} /> : null}
      {entryId !== null && !missing && !current ? <Text tone="muted">{t('physio.template_responses.loading')}</Text> : null}
      {current ? (
        <Card
          title={current.patient}
          subtitle={`${current.context} · ${current.filled_at ? t('physio.template_responses.filled_on', { date: current.filled_at }) : t('physio.template_responses.not_filled')}`}
        >
          <Stack gap="3">
            {current.lines.length === 0 ? <Text tone="muted">{t('physio.template_responses.no_lines')}</Text> : null}
            {current.lines.map((line, index) => (line.kind === 'section'
              ? <Text key={`${line.label}-${index}`} weight="medium">{line.label}</Text>
              : (
                <DescriptionList
                  key={`${line.label}-${index}`}
                  items={[{ label: line.deactivated ? `${line.label} · ${t('physio.template_responses.deactivated')}` : line.label, value: line.value }]}
                />
              )))}
          </Stack>
        </Card>
      ) : null}
    </Stack>
  );
}
