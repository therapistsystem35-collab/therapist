import { type ComponentType, Suspense, useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { SearchIcon } from '@/components/common/icons';
import { Button } from '@/components/common/Button';
import { CommandPalette, type CommandPaletteItem } from '@/components/common/CommandPalette';
import { useRecentPatients } from '@/lib/api/physio/patients';
import { isMigrated } from '../../lib/shell/paths';
import type { ShellData } from '../../lib/shell/types';
import { t } from '@/lib/i18n/t';

/**
 * Jump to any page of the panel. The header button or Ctrl/Cmd+K (not while typing) opens the
 * kit CommandPalette; type to filter by page or section, arrows move, Enter opens. Hidden below 1024px.
 * On Physio, an empty query also lists recently opened patients (session-only).
 */
const MOBILE_QUERY = '(max-width: 1023px)';

/**
 * Production Physio bar: up to --shell-search-w, --shell-search-h tall, the full row at 1024-1280px where the bar wraps.
 * The kit Button takes no className, so its look is set from this wrapper.
 */
const PHYSIO_WRAP =
  'w-[min(var(--shell-search-w),100%)] lg:max-[1280px]:w-full [&>button]:h-(--shell-search-h) [&>button]:rounded-(--shell-search-radius) [&>button]:bg-background [&>button]:text-sm [&>button]:font-normal [&>button]:shadow-chevron [&>button_svg]:size-4';

function profileUrl(id: string): string {
  return `/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(id)}`;
}

export type SearchDialog = ComponentType<{
  items: CommandPaletteItem[];
  onClose: () => void;
  onSelect: (item: CommandPaletteItem) => void;
}>;

export function PanelPageSearch({ shell, physio = false, sidebar: SidebarSearch, collapsed = false }: {
  shell: ShellData;
  physio?: boolean;
  sidebar?: SearchDialog;
  collapsed?: boolean;
}) {
  const sidebar = !!SidebarSearch;
  const navigate = useNavigate();
  const [open, setOpen] = useState(false);
  const [mobileCollapsed, setMobileCollapsed] = useState(() => window.matchMedia(MOBILE_QUERY).matches);
  const recent = useRecentPatients(physio && open);

  useEffect(() => {
    const media = window.matchMedia(MOBILE_QUERY);
    const sync = () => {
      setMobileCollapsed(media.matches);
      if (media.matches) setOpen(false);
    };
    media.addEventListener('change', sync);
    return () => media.removeEventListener('change', sync);
  }, []);

  useEffect(() => {
    const onKeyDown = (event: KeyboardEvent) => {
      if (!(event.metaKey || event.ctrlKey) || event.key.toLowerCase() !== 'k' || mobileCollapsed) return;
      const target = event.target as HTMLElement | null;
      const tag = target?.tagName?.toLowerCase();
      if (sidebar && document.querySelector('[role="dialog"], [role="alertdialog"]')) return;
      if (tag === 'input' || tag === 'textarea' || target?.isContentEditable) return;
      event.preventDefault();
      setOpen(true);
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [mobileCollapsed, sidebar]);

  if (mobileCollapsed) {
    return null;
  }

  const pageItems: CommandPaletteItem[] = shell.search
    .filter((page) => page.url)
    .map((page) => ({ key: page.url, label: page.label ?? page.url, group: page.group }));

  const recentItems: CommandPaletteItem[] = physio
    ? (recent.data ?? []).map((patient) => ({
        key: profileUrl(patient.id),
        label: patient.file_no ? `${patient.name} · ${patient.file_no}` : patient.name,
        group: t('physio.dashboard_page.recent_patients'),
      }))
    : [];

  const items = [...recentItems, ...pageItems];

  const go = (item: CommandPaletteItem) => {
    if (isMigrated(item.key)) {
      navigate(item.key);
    } else {
      window.location.href = item.key;
    }
  };

  return (
    <div className={`min-w-0 [&>button]:w-full [&>button]:justify-start ${sidebar ? 'w-full px-2 pt-2 [&>button]:justify-center [&>button]:px-2 [&>button]:text-xs' : physio ? PHYSIO_WRAP : 'md:w-72 lg:w-80'}`}>
      <Button variant="secondary" iconOnly={collapsed} icon={<SearchIcon aria-hidden="true" />} aria-keyshortcuts="Control+K Meta+K" onClick={() => setOpen(true)}>{sidebar ? t('admin.ui.quick_search') : t('portal.shells_shared_panel_page_search.search_pages')}{sidebar && !collapsed ? <kbd aria-hidden="true" className="ms-auto shrink-0 rounded border border-border px-1 text-xs text-muted-foreground">{t('admin.ui.quick_search_shortcut')}</kbd> : null}</Button>
      {SidebarSearch ? (
        open && (
          <Suspense fallback={null}>
            <SidebarSearch items={pageItems} onClose={() => setOpen(false)} onSelect={go} />
          </Suspense>
        )
      ) : (
        <CommandPalette open={open} onOpenChange={setOpen} items={items} onSelect={go} title={t('portal.shells_shared_panel_page_search.search_pages_2')} placeholder={t('portal.shells_shared_panel_page_search.search_pages')} emptyText={t('portal.shared_panel_page_search.no_pages_match_try_a_different_search_term')} />
      )}
    </div>
  );
}
