import { useState } from 'react';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { ErrorState } from '@/components/common/ErrorState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { SectionOverlay } from '@/components/common/loading/SectionOverlay';
import { useCatalogSeeders, useRunCatalogSeeder, type CatalogSeeder } from '../../lib/api/admin/system';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

/**
 * Catalog seeds. Kit components own the look.
 */
export function SeedsPage() {
  usePageMeta({ title: t('admin.seeds.seeds'), breadcrumbs: [{ url: null, label: t('admin.seeds.seeds') }] });

  const catalog = useCatalogSeeders();
  const [pending, setPending] = useState<CatalogSeeder | null>(null);
  const run = useRunCatalogSeeder();

  const loading = catalog.isPending;

  const header = <PageHeader title={t('admin.seeds.seeds')} subtitle={t('admin.seeds.run_catalog_seeders_for_staging_and_production_each')} />;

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
        <SectionOverlay show message={t('admin.seeds.loading_seeds')} />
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
        onConfirm={() => pending && run.mutate(pending, { onSettled: () => setPending(null) })}
        confirmLabel={t('admin.seeds.run_seeder')}
        busy={run.isPending}
        busyLabel={t('admin.seeds.seeding')}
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
