import { useState } from 'react';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { ErrorState } from '@/components/common/ErrorState';
import { useMutation, useQuery } from '@tanstack/react-query';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { SectionOverlay } from '@/components/common/loading/SectionOverlay';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { t } from '@/lib/i18n/t';

type SeedItem = {
  key: string;
  label: string;
  description: string;
  confirm_title: string;
  confirm_body: string;
  button_label: string;
};

/**
 * Catalog seeds. Kit components own the look.
 */
export function SeedsPage() {
  usePageMeta({ title: 'Seeds', breadcrumbs: [{ url: null, label: 'Seeds' }] });

  const catalog = useQuery({
    queryKey: queryKeys.admin.seeds,
    queryFn: async () => (await api.get<{ data: SeedItem[] }>('/admin/seeds')).data.data,
  });
  const [pending, setPending] = useState<SeedItem | null>(null);

  const run = useMutation({
    mutationFn: async (key: string) => (await api.post<{ title: string }>('/admin/seeds', { key })).data,
    onSuccess: (payload) => {
      setPending(null);
      toast({ title: payload.title, status: 'success' });
    },
    onError: (error) => {
      setPending(null);
      const data = (error as { response?: { data?: { title?: string } } }).response?.data;
      toast({ title: data?.title || 'Could not run the seeder. Check logs and try again.', status: 'danger' });
    },
  });

  const loading = catalog.isPending;

  const header = <PageHeader title={t('admin.seeds.seeds')} subtitle="Run catalog seeders for staging and production. Each action is idempotent and requires confirmation." />;

  if (catalog.isError && catalog.data === undefined) {
    return (
      <Page>
        {header}
        <ErrorState onRetry={() => void catalog.refetch()} retrying={catalog.isFetching} />
      </Page>
    );
  }

  return (
    <Page>
      {header}
      {loading ? (
        <SectionOverlay show message="Loading seeds…" />
      ) : (
        <div className="flex flex-col gap-3" aria-label={t('admin.seeds.catalog_seeders')}>
          {(catalog.data ?? []).map((item) => (
            <Card
              key={item.key}
              title={item.label}
              subtitle={item.description}
              actions={
                <Button variant="primary" type="button" onClick={() => setPending(item)}>
                  {item.button_label}
                </Button>
              }
            />
          ))}
        </div>
      )}
      <ConfirmModal
        title={t('admin.seeds.run_catalog_seeder')}
        dialogId="seeds-confirm"
        open={pending !== null}
        locked={run.isPending}
        onClose={() => {
          if (!run.isPending) setPending(null);
        }}
        onConfirm={() => pending && run.mutate(pending.key)}
        confirmLabel="Run seeder"
        busy={run.isPending}
        busyLabel="Seeding…"
        confirmDisabled={run.isPending || pending === null}
        body={
          <>
            <p>
              <strong>{pending?.confirm_title}</strong>
            </p>
            <p>{pending?.confirm_body}</p>
          </>
        }
      />
    </Page>
  );
}
