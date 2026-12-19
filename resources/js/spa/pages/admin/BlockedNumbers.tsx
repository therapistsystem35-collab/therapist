import { useState } from 'react';
import { Button } from '@/components/common/Button';
import { EmptyState } from '@/components/common/EmptyState';
import { Field } from '@/components/common/Field';
import { BanIcon } from '@/components/common/icons';
import { Input } from '@/components/common/Input';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Ltr } from '@/components/common/Ltr';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Select } from '@/components/common/Select';
import { DataTable } from '@/components/common/DataTable';
import { FilterBar } from '@/components/common/FilterBar';
import { ListRow } from '@/components/common/List';
import { useListState } from '@/lib/admin/listState';
import { Text } from '@/components/common/Text';
import { Textarea } from '@/components/common/Textarea';
import { useBlockedNumbers, useBlockNumber, useUnblockNumber, type BlockedNumberRow } from '@/lib/api/admin/blockedNumbers';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { useT } from '@/lib/i18n/I18nProvider';
import { usePageMeta } from '@/lib/shell/pageMeta';
import { AdminWrapLines } from '@/components/common/admin/AdminLayout';

/**
 * Admin "Blocked numbers" (/admin-dashboard/blocked-numbers): the only place a number is blocked from online
 * booking, for one therapist or for all, with the reason, who and when.
 */
export function BlockedNumbersPage() {
  const { t } = useT();
  const title = t('admin.blocked_numbers.title');
  usePageMeta({ title, breadcrumbs: [{ url: null, label: title }] });

  const list = useBlockedNumbers();
  const block = useBlockNumber();
  const unblock = useUnblockNumber();
  const [removing, setRemoving] = useState<BlockedNumberRow | null>(null);
  const form = useFormModal(block, { empty: () => ({ phone: '', therapist_id: '', reason: '' }), variables: (fields) => fields });

  const [search, setSearch] = useListState('search', '');
  const needle = search.trim().toLowerCase();
  const numbers = list.data?.numbers ?? [];
  const rows = numbers.filter((row) => [row.number, row.therapist ?? t('admin.blocked_numbers.all_therapists'), row.reason, row.blocked_by]
    .some((value) => value?.toLowerCase().includes(needle)) ||
    (/\d/.test(needle) && /^[+\d ().-]+$/.test(needle) && row.number.replace(/\D/g, '').includes(needle.replace(/\D/g, ''))));
  const actions = (row: BlockedNumberRow) => (
    <Button variant="secondary" size="sm" type="button" onClick={() => setRemoving(row)}>
      {t('admin.blocked_numbers.unblock')}
    </Button>
  );

  return (
    <Page>
      <PageHeader
        title={title}
        subtitle={t('admin.blocked_numbers.subtitle')}
        actions={<Button variant="primary" type="button" onClick={() => form.openWith()}>{t('admin.blocked_numbers.block')}</Button>}
      />

      {numbers.length > 0 && (
        <FilterBar
          appearance="admin"
          search={{ value: search, onChange: setSearch, placeholder: t('admin.ui.search_blocked') }}
          active={needle !== ''}
          onClear={() => setSearch('')}
        />
      )}
      <DataTable
        appearance="admin"
        rows={rows}
        rowKey={(row) => row.id}
        loading={list.isPending}
        error={list.isError && list.data === undefined}
        onRetry={() => void list.refetch()}
        columns={[
          { key: 'number', header: t('admin.blocked_numbers.number'), primary: true, render: (row) => <Ltr>{row.number}</Ltr> },
          { key: 'therapist', header: t('admin.blocked_numbers.scope'), render: (row) => row.therapist ?? t('admin.blocked_numbers.all_therapists') },
          { key: 'reason', header: t('admin.blocked_numbers.reason'), wrap: true, render: (row) => <Text as="span" preWrap>{row.reason || '—'}</Text> },
          { key: 'by', header: t('admin.blocked_numbers.who'), render: (row) => row.blocked_by },
          { key: 'at', header: t('admin.blocked_numbers.when'), render: (row) => <Ltr>{row.blocked_at}</Ltr> },
          { key: 'actions', align: 'end', sticky: 'end', header: <span className="sr-only">{t('admin.blocked_numbers.actions')}</span>, render: actions },
        ]}
        mobile={(row) => (
          <ListRow title={<Ltr>{row.number}</Ltr>} actions={actions(row)} meta={
            <AdminWrapLines>
              <strong>{row.therapist ?? t('admin.blocked_numbers.all_therapists')}</strong>
              <span>{row.reason || '—'}</span>
              <span>{row.blocked_by} · <Ltr>{row.blocked_at}</Ltr></span>
            </AdminWrapLines>
          } />
        )}
        empty={needle ? <EmptyState icon={BanIcon} title={t('kit.no_results')} /> : <EmptyState title={t('admin.blocked_numbers.empty')} description={t('admin.blocked_numbers.empty_hint')} icon={BanIcon} />}
      />

      <FormModal
        title={t('admin.blocked_numbers.block')}
        dialogId="block-number"
        submitLabel={t('admin.blocked_numbers.block')}
        busyLabel={t('admin.blocked_numbers.blocking')}
        {...form.modal}
      >
        <Field id="block-phone" label={t('admin.blocked_numbers.number')} required error={form.errors.phone}>
          <Input id="block-phone" type="tel" dir="ltr" value={form.fields.phone} onChange={(event) => form.set({ phone: event.target.value })} />
        </Field>
        <Field id="block-scope" label={t('admin.blocked_numbers.scope')} error={form.errors.therapist_id}>
          <Select id="block-scope" value={form.fields.therapist_id} onChange={(event) => form.set({ therapist_id: event.target.value })}>
            <option value="">{t('admin.blocked_numbers.all_therapists')}</option>
            {(list.data?.therapists ?? []).map((therapist) => (
              <option key={therapist.id} value={therapist.id}>{therapist.name}</option>
            ))}
          </Select>
        </Field>
        <Field id="block-reason" label={t('admin.blocked_numbers.reason')} required error={form.errors.reason}>
          <Textarea id="block-reason" maxLength={500} value={form.fields.reason} onChange={(event) => form.set({ reason: event.target.value })} />
        </Field>
      </FormModal>

      <ConfirmModal
        title={t('admin.blocked_numbers.unblock_title')}
        subtitle={t('admin.blocked_numbers.unblock_hint')}
        dialogId="unblock-number"
        open={removing !== null}
        locked={unblock.isPending}
        onClose={() => setRemoving(null)}
        onConfirm={() => {
          if (removing !== null) unblock.mutate(removing.id, { onSuccess: () => setRemoving(null) });
        }}
        confirmLabel={t('admin.blocked_numbers.unblock')}
        cancelLabel={t('admin.blocked_numbers.keep')}
        busy={unblock.isPending}
        busyLabel={t('admin.blocked_numbers.unblocking')}
      >
        <Ltr>{removing?.number ?? ''}</Ltr>
      </ConfirmModal>
    </Page>
  );
}
