import { useCompactAdmin } from '@/lib/kit/adminKit';
import { useState } from 'react';
import { Button } from '@/components/common/Button';
import { Drawer } from '@/components/common/Drawer';
import { FunnelIcon, Icon } from '@/components/common/icons';
import { Popover } from '@/components/common/Popover';
import { ToolbarIconButton } from '@/components/common/ToolbarIconButton';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { useIsMobile } from '@/lib/hooks/use-mobile';
import { useT } from '@/lib/i18n/I18nProvider';
import { FilterSearch } from './FilterSearch';
import type { FilterBarProps } from './filterBarTypes';

export type { FilterBarProps, FilterBarSearch } from './filterBarTypes';

/**
 * The row above a list: search, up to three filters, "More filters", Apply (apply mode only), one Clear, and the
 * list's own actions. Immediate mode (no `onApply`) is the default for new lists; apply mode exists so a page can
 * move over without changing its behaviour in the same step.
 */
export function FilterBar({ search, searchWide = false, stretch, filters, more, moreCount = 0, moreWidth = 'md', moreContentClassName, moreIconOnly = false, moreIcon = FunnelIcon, moreLook = 'default', collapseOnMobile = false, active = false, clearLabel, onClear, onApply, busy = false, actions, touch = false, appearance = 'default', activeCount }: FilterBarProps) {
  const admin = appearance === 'admin';
  const compact = useCompactAdmin();
  collapseOnMobile = collapseOnMobile || admin;
  touch = touch || admin;
  const count = activeCount ?? moreCount;
  const { t } = useT();
  const isMobile = useIsMobile();
  const [moreOpen, setMoreOpen] = useState(false);
  // Clear also drops text typed but not yet sent, so a pending debounce cannot bring the old search back.
  const [cleared, setCleared] = useState(0);
  const hasMore = more !== undefined && more !== null && more !== false;
  // On a phone with collapseOnMobile, the inline filters move into the drawer, ahead of `more`.
  const collapsed = collapseOnMobile && isMobile && filters !== undefined && filters !== null && filters !== false;
  const moreName = admin ? t('admin.ui.filters') : t('kit.filter_bar.more_filters');
  const moreLabel = count > 0 ? `${moreName} (${count})` : moreName;
  const moreButton = moreIconOnly ? (
    <ToolbarIconButton
      label={moreLabel}
      icon={moreIcon}
      look={moreLook}
      active={moreCount > 0}
      count={moreCount}
      aria-expanded={isMobile ? moreOpen : undefined}
      onClick={isMobile ? () => setMoreOpen(true) : undefined}
    />
  ) : (
    <Button variant="secondary" touch={touch} icon={<Icon icon={FunnelIcon} />} aria-expanded={isMobile ? moreOpen : undefined} onClick={isMobile ? () => setMoreOpen(true) : undefined}>
      {moreLabel}
    </Button>
  );

  const searchField = search ? <FilterSearch key={cleared} search={search} onSubmit={onApply} touch={touch} /> : undefined;

  return (
    <Toolbar
      align={moreLook === 'notif' ? 'center' : 'end'}
      search={search?.label ? (
        <div className="grid gap-1">
          <span className="text-label font-medium text-muted-foreground">{search.label}</span>
          {searchField}
        </div>
      ) : searchField}
      searchWide={searchWide || compact}
      stretch={stretch ?? (compact && !!filters)}
      compact={compact}
      filters={
        <>
          {collapsed ? null : filters}
          {hasMore || collapsed ? (
            isMobile ? (
              <>
                {moreButton}
                <Drawer open={moreOpen} side="bottom" title={t('kit.filter_bar.filters')} contentClassName={moreContentClassName} onClose={() => setMoreOpen(false)}>
                  {collapsed ? (
                    <div className="flex flex-col gap-3">
                      {filters}
                      {more}
                    </div>
                  ) : (
                    more
                  )}
                </Drawer>
              </>
            ) : (
              <>
                <Popover trigger={moreButton} width={moreWidth} contentClassName={moreContentClassName} label={t('kit.filter_bar.filters')}>
                  {more}
                </Popover>
              </>
            )
          ) : null}
          {onApply ? (
            <Button variant="secondary" touch={touch} disabled={busy} onClick={onApply}>
              {t('kit.filter_bar.apply')}
            </Button>
          ) : null}
          {active && onClear ? (
            <>
              {admin && count > 0 ? <span className="text-xs text-muted-foreground max-sm:hidden">{t('admin.ui.filters_active', { count })}</span> : null}
              <Button
                variant="ghost"
                touch={touch}
                disabled={busy}
                onClick={() => {
                  setCleared((times) => times + 1);
                  onClear();
                }}
              >
                {admin ? t('admin.ui.clear_all') : clearLabel ?? t('kit.filter_bar.clear')}
              </Button>
            </>
          ) : null}
        </>
      }
      actions={actions}
    />
  );
}
