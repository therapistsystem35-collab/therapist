import { useState } from 'react';
import { CommandPalette, type CommandPaletteItem } from '@/components/common/CommandPalette';
import { useAdminPatients } from '@/lib/api/admin/patients';
import { useTherapists } from '@/lib/api/admin/therapists';
import { useDebouncedValue } from '@/lib/hooks/useDebouncedValue';
import { t } from '@/lib/i18n/t';

interface SearchProps {
  items: CommandPaletteItem[];
  onClose: () => void;
  onSelect: (item: CommandPaletteItem) => void;
}

/** Search only directories offered by this admin's navigation. Never show the previous query's people. */
export default function AdminSearch({ items, onClose, onSelect }: SearchProps) {
  const [text, setText] = useState('');
  const [search] = useDebouncedValue(text.trim());
  const ready = text.trim().length >= 2 && search === text.trim();
  const patientsEnabled = ready && items.some((item) => item.key === '/admin-dashboard/patients');
  const therapistsEnabled = ready && items.some((item) => item.key === '/admin-dashboard/therapists');
  const patients = useAdminPatients({ search, therapist: '', caseStatus: 'all', accountStatus: 'all', page: 1 }, patientsEnabled);
  const therapists = useTherapists({ search, status: 'all', planId: '', ending: 'all', page: 1 }, therapistsEnabled);
  const results: CommandPaletteItem[] = [];
  if (therapistsEnabled && !therapists.isPlaceholderData) {
    for (const row of therapists.data?.data.slice(0, 5) ?? []) {
      results.push({ group: t('admin.therapists.therapists'), label: [row.name, row.email].filter(Boolean).join(' · '), key: `/admin-dashboard/therapist-details?therapist_id=${encodeURIComponent(row.id)}` });
    }
  }
  if (patientsEnabled && !patients.isPlaceholderData) {
    for (const row of patients.data?.data.slice(0, 5) ?? []) {
      if (row.id) results.push({ group: t('admin.patients.patients'), label: [row.name, row.file_no, row.therapist?.name].filter(Boolean).join(' · '), key: `/admin-dashboard/patient-detail?patient=${encodeURIComponent(row.id)}` });
    }
  }
  const loading = text.trim().length >= 2 && (!ready || (patientsEnabled && patients.isFetching) || (therapistsEnabled && therapists.isFetching));
  const failed = (patientsEnabled && patients.isError) || (therapistsEnabled && therapists.isError);
  const title = t('admin.ui.search_records');
  return (
    <CommandPalette
      open
      title={title}
      placeholder={title}
      items={items}
      results={results}
      onQueryChange={setText}
      onOpenChange={(open) => { if (!open) onClose(); }}
      onSelect={onSelect}
      emptyText={loading ? t('admin.patients.searching') : failed ? t('admin.ui.search_failed') : undefined}
    />
  );
}
