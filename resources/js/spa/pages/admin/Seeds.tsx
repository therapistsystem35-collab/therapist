import { useState } from 'react';
import { Button } from '@/components/common/Button';
import { List, ListRow } from '@/components/common/List';
import { QueryBoundary } from '@/components/common/QueryBoundary';
import { Text } from '@/components/common/Text';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { useCatalogSeeders, useRunCatalogSeeder, type CatalogSeeder } from '../../lib/api/admin/system';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

/**
 * Catalog seeds. A row is the seeder's name and its run button; show the scope before opening the confirmation.
 */
export function SeedsPage() {
  usePageMeta({ title: t('admin.seeds.seeds'), breadcrumbs: [{ url: null, label: t('admin.seeds.seeds') }] });

  const catalog = useCatalogSeeders();
  const [pending, setPending] = useState<CatalogSeeder | null>(null);
  const run = useRunCatalogSeeder();

  return (
    <Page>
      <PageHeader layout="admin" title={t('admin.seeds.seeds')} subtitle={t('admin.seeds.run_catalog_seeders_for_staging_and_production_each')} />
      <QueryBoundary query={catalog} variant="list">
        {(seeders) => (
          <List label={t('admin.seeds.catalog_seeders')}>
            {seeders.map((item) => (
              <ListRow
                key={item.key}
                title={item.label}
                meta={item.description}
                actions={<Button size="sm" variant="secondary" onClick={() => setPending(item)}>{item.button_label}</Button>}
              />
            ))}
          </List>
        )}
      </QueryBoundary>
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
          <div className="flex flex-col gap-2">
            <p>
              <strong>{pending?.confirm_title}</strong>
            </p>
            <p>{pending?.confirm_body}</p>
            <Text tone="muted">{t('admin.seeds.what_it_creates', { description: pending?.description ?? '' })}</Text>
          </div>
        }
      />
    </Page>
  );
}
