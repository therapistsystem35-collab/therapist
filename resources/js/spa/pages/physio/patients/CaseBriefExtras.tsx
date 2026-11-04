import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { DescriptionList } from '@/components/common/DescriptionList';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Cluster, Stack } from '@/components/common/layout/layout';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { Text } from '@/components/common/Text';
import { t } from '@/lib/i18n/t';
import { api } from '../../../lib/api/client';
import { axiosMessage } from '../../../lib/api/errors';
import { queryKeys } from '../../../lib/api/queryKeys';
import { toast } from '../../../lib/toast/toast';

type Section = { heading?: string; body?: string; lines?: string[] };
export type BriefHistoryItem = { id: string; when: string; preview: string; canDelete: boolean };
type HistoryEntry = { id: string; when: string; can_delete: boolean; sections: Section[] };
type DiffRow = { path: string; kind: string; before: string | null; after: string | null };
type DiffPayload = { has_snapshot: boolean; groups: Record<string, DiffRow[]> };

function basePath(patientId: string, caseId: string): string {
  return `/physio/patients/${encodeURIComponent(patientId)}/cases/${encodeURIComponent(caseId)}/brief`;
}

function SectionCards({ sections }: { sections: Section[] }) {
  return (
    <Stack gap="3">
      {sections.map((section, index) => (
        <Card key={`${section.heading ?? 'section'}-${index}`} title={section.heading}>
          {section.body ? <Text preWrap>{section.body}</Text> : null}
          {section.lines?.map((line) => <Text key={line}>{line}</Text>)}
        </Card>
      ))}
    </Stack>
  );
}

/** "Diff" tab: what changed in the case since the current brief was drafted. */
export function BriefDiff({ patientId, caseId }: { patientId: string; caseId: string }) {
  const diff = useQuery({
    queryKey: queryKeys.physio.caseBriefDiff(patientId, caseId),
    queryFn: async () => (await api.get<{ data: DiffPayload }>(`${basePath(patientId, caseId)}/diff`)).data.data,
  });

  if (diff.isError && !diff.data) return <ErrorState size="compact" onRetry={() => void diff.refetch()} retrying={diff.isFetching} />;
  if (diff.isLoading || !diff.data) return <Text tone="muted">{t('physio.case_brief_history.comparing')}</Text>;
  if (!diff.data.has_snapshot) {
    return <EmptyState size="compact" title={t('physio.case_brief_history.no_snapshot')} description={t('physio.case_brief_history.no_snapshot_body')} />;
  }

  const groups = Object.entries(diff.data.groups);
  if (groups.length === 0) {
    return <EmptyState size="compact" title={t('physio.case_brief_history.no_changes')} description={t('physio.case_brief_history.no_changes_body')} />;
  }

  return (
    <Stack gap="3">
      {groups.map(([group, rows]) => (
        <Card key={group} title={group}>
          <Stack gap="3">
            {rows.map((row) => (
              <DescriptionList
                key={`${row.path}-${row.kind}`}
                columns={2}
                items={[
                  { label: `${row.path} · ${t('physio.case_brief_history.before')}`, value: row.before ?? '—' },
                  { label: t('physio.case_brief_history.after'), value: row.after ?? '—' },
                ]}
              />
            ))}
          </Stack>
        </Card>
      ))}
    </Stack>
  );
}

/** "History" tab: open an older brief, or remove an archived one. */
export function BriefHistory({ patientId, caseId, items }: { patientId: string; caseId: string; items: BriefHistoryItem[] }) {
  const client = useQueryClient();
  const [openId, setOpenId] = useState<string | null>(null);
  const [removing, setRemoving] = useState<string | null>(null);
  const base = basePath(patientId, caseId);
  const entry = useQuery({
    queryKey: queryKeys.physio.caseBriefEntry(patientId, caseId, openId ?? ''),
    enabled: openId !== null,
    queryFn: async () => (await api.get<{ data: HistoryEntry }>(`${base}/history/${encodeURIComponent(openId ?? '')}`)).data.data,
  });
  const remove = useMutation({
    mutationFn: async (id: string) => api.delete(`${base}/history/${encodeURIComponent(id)}`),
    onSuccess: async () => {
      setRemoving(null);
      setOpenId(null);
      toast({ title: t('physio.case_brief_history.removed'), status: 'success' });
      await client.invalidateQueries({ queryKey: queryKeys.physio.caseBrief(patientId, caseId) });
    },
    onError: (error) => toast({ title: axiosMessage(error), status: 'danger' }),
  });

  return (
    <Stack gap="3">
      {openId !== null ? (
        <>
          <Cluster>
            <Button variant="secondary" size="sm" type="button" onClick={() => setOpenId(null)}>{t('physio.case_brief_history.back')}</Button>
            {entry.data?.can_delete ? (
              <Button variant="danger" size="sm" type="button" onClick={() => setRemoving(openId)}>{t('physio.case_brief_history.remove')}</Button>
            ) : null}
          </Cluster>
          {entry.data ? (
            <>
              <Text tone="muted">{entry.data.when}</Text>
              <SectionCards sections={entry.data.sections} />
            </>
          ) : entry.isError ? (
            <ErrorState size="compact" onRetry={() => void entry.refetch()} retrying={entry.isFetching} />
          ) : null}
        </>
      ) : items.length === 0 ? (
        <EmptyState size="compact" title={t('physio.case_brief_history.no_history')} description={t('physio.case_brief_history.no_history_body')} />
      ) : (
        <>
          <Text tone="muted">{t('physio.case_brief_history.history_note')}</Text>
          {items.map((item) => (
            <Card
              key={item.id}
              title={item.when}
              subtitle={item.preview}
              actions={(
                <Cluster>
                  <Button variant="secondary" size="sm" type="button" onClick={() => setOpenId(item.id)}>{t('physio.case_brief_history.open')}</Button>
                  {item.canDelete ? (
                    <Button variant="secondary" size="sm" type="button" onClick={() => setRemoving(item.id)}>{t('physio.case_brief_history.remove')}</Button>
                  ) : null}
                </Cluster>
              )}
            />
          ))}
        </>
      )}
      <ConfirmModal
        title={t('physio.case_brief_history.remove_title')}
        dialogId="case-brief-history-remove"
        open={removing !== null}
        locked={remove.isPending}
        onClose={() => setRemoving(null)}
        onConfirm={() => { if (removing) remove.mutate(removing); }}
        confirmLabel={t('physio.case_brief_history.remove')}
        busy={remove.isPending}
        busyLabel={t('physio.case_brief_history.removing')}
        variant="danger"
      >
        <p>{t('physio.case_brief_history.remove_body')}</p>
      </ConfirmModal>
    </Stack>
  );
}
