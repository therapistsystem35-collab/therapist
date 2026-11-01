import { useState } from 'react';
import { useMutation, useQuery } from '@tanstack/react-query';
import { PageFrame } from '../../components/ui/PageFrame';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { BusyButton } from '../../components/loading/BusyButton';
import { SectionOverlay } from '../../components/loading/SectionOverlay';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { adminBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { toast } from '../../lib/toast/toast';

type SeedItem = {
  key: string;
  label: string;
  description: string;
  confirm_title: string;
  confirm_body: string;
  button_label: string;
};

/**
 * Catalog seeds. Markup matches seeds.blade.php.
 */
export function SeedsPage() {
  const stylesReady = usePageStyles({
    page: ['css/filament/Admin/Pages/seeds.css'],
    bundles: adminBundleStyles('Seeds'),
  });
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

  const loading = !stylesReady || catalog.isPending;

  return (
    <PageFrame>
      <div className="seeds-page">
        <AdminPageHeader title="Seeds" subtitle="Run catalog seeders for staging and production. Each action is idempotent and requires confirmation." />
        {loading ? (
          <SectionOverlay show message="Loading seeds…" />
        ) : (
          <section className="seeds-page__list" aria-label="Catalog seeders">
            {(catalog.data ?? []).map((item) => (
              <article className="seeds-page__card" key={item.key}>
                <div className="seeds-page__card-copy">
                  <h2 className="seeds-page__card-title">{item.label}</h2>
                  <p className="seeds-page__card-desc">{item.description}</p>
                </div>
                <button type="button" className="pcd-btn pcd-btn--primary pcd-btn--section-edit" onClick={() => setPending(item)}>
                  <span className="pcd-btn__label">{item.button_label}</span>
                </button>
              </article>
            ))}
          </section>
        )}
        <ConfirmModal
          title="Run catalog seeder?"
          dialogId="admin-seeds-confirm"
          open={pending !== null}
          locked={run.isPending}
          onClose={() => { if (!run.isPending) setPending(null); }}
          footer={
            <>
              <button type="button" className="tm-btn tm-btn--cancel" disabled={run.isPending} onClick={() => setPending(null)}>Cancel</button>
              <button type="button" className="tm-btn tm-btn--primary" disabled={run.isPending || pending === null} onClick={() => pending && run.mutate(pending.key)}>
                <BusyButton busy={run.isPending} idleLabel="Run seeder" busyLabel="Seeding…" />
              </button>
            </>
          }
        >
          <p className="tm-confirm-text"><strong>{pending?.confirm_title}</strong></p>
          <p className="tm-confirm-hint">{pending?.confirm_body}</p>
        </ConfirmModal>
      </div>
    </PageFrame>
  );
}
