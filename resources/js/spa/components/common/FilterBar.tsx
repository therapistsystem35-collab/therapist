import { useEffect, useEffectEvent, useState, type ReactNode } from 'react';
import { Button } from '@/components/common/Button';
import { Drawer } from '@/components/common/Drawer';
import { FunnelIcon, Icon } from '@/components/common/icons';
import { Popover } from '@/components/common/Popover';
import { SearchInput } from '@/components/common/SearchInput';
import { ToolbarIconButton, type ToolbarIconLook } from '@/components/common/ToolbarIconButton';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { useIsMobile } from '@/lib/hooks/use-mobile';
import { useT } from '@/lib/i18n/I18nProvider';

export interface FilterBarSearch {
  value: string;
  onChange: (value: string) => void;
  placeholder: string;
  /**
   * Wait this long after the last keystroke before calling `onChange` (immediate mode). Enter sends it at once.
   * Leave it 0 in apply mode: `onChange` then just updates the draft and `onApply` sends it.
   */
  debounceMs?: number;
}

export interface FilterBarProps {
  search?: FilterBarSearch;
  /** Up to three filters shown inline. The rest go in `more`. */
  filters?: ReactNode;
  /** The remaining filters: a popover on desktop, a bottom drawer on phones. */
  more?: ReactNode;
  /** How many filters inside `more` (and, with `collapseOnMobile`, inside `filters`) are set; shown on the button. */
  moreCount?: number;
  /**
   * On phones, move `filters` into the "More filters" drawer (before `more`), and show the button even without
   * `more`. Desktop is unchanged. Default false: filters stay inline everywhere.
   */
  collapseOnMobile?: boolean;
  /** Desktop popover width for `more` (default `md`). */
  moreWidth?: 'auto' | 'sm' | 'md' | 'lg';
  /**
   * Funnel glyph only, as a square toolbar icon button with a count badge (dense toolbars). Default keeps the labelled
   * "More filters" button so list pages stay the same.
   */
  moreIconOnly?: boolean;
  /** The glyph on the `moreIconOnly` button (default: the funnel). */
  moreIcon?: typeof FunnelIcon;
  /** How the `moreIconOnly` button looks (see ToolbarIconButton); only the Appointments toolbar changes it. */
  moreLook?: ToolbarIconLook;
  /** Anything is filtered. Shows the one Clear button. */
  active?: boolean;
  onClear?: () => void;
  /**
   * Apply mode: shows an Apply button, and Enter in the search box applies. Leave it out for immediate mode,
   * where the page reacts to every change.
   */
  onApply?: () => void;
  /** The list is fetching: Apply and Clear wait. */
  busy?: boolean;
  /** Buttons that belong to the list (export, view switch), pushed to the end of the row. */
  actions?: ReactNode;
  /** Touch targets: the search box, "More filters", Apply and Clear are 44px tall below lg (the default is unchanged). */
  touch?: boolean;
  /**
   * `admin`: filters collapse behind one "Filters (n)" button on phones, the count of set filters (`activeCount`, else
   * `moreCount`) shows beside one "Clear all", and the buttons are 44px below lg. Default `default` (unchanged).
   */
  appearance?: 'default' | 'admin';
  /** `appearance="admin"` only: how many filters are set (search included). */
  activeCount?: number;
}

/** The search box, with the typed text kept locally so a debounce never fights the keyboard. */
function FilterSearch({ search, onSubmit, touch }: { search: FilterBarSearch; onSubmit?: () => void; touch: boolean }) {
  const { value, onChange, placeholder, debounceMs = 0 } = search;
  const [text, setText] = useState(value);
  const [seen, setSeen] = useState(value);
  const [emitted, setEmitted] = useState(value);

  // The page changed the value (Clear, Back, a link). Take it, unless it is only the echo of what we just sent.
  if (value !== seen) {
    setSeen(value);
    if (value !== emitted) {
      setText(value);
    }
  }

  const send = (next: string) => {
    if (next !== value) {
      setEmitted(next);
      onChange(next);
    }
  };
  // The timer must call the latest `send` without restarting on every render.
  const sendLater = useEffectEvent((next: string) => send(next));

  useEffect(() => {
    if (debounceMs <= 0) {
      return undefined;
    }
    const timer = window.setTimeout(() => sendLater(text), debounceMs);
    return () => window.clearTimeout(timer);
  }, [text, debounceMs]);

  return (
    <SearchInput
      touch={touch}
      value={text}
      placeholder={placeholder}
      onChange={(next) => {
        setText(next);
        if (debounceMs <= 0) {
          onChange(next);
        }
      }}
      onSubmit={() => {
        send(text);
        onSubmit?.();
      }}
    />
  );
}

/**
 * The row above a list: search, up to three filters, "More filters", Apply (apply mode only), one Clear, and the
 * list's own actions. Immediate mode (no `onApply`) is the default for new lists; apply mode exists so a page can
 * move over without changing its behaviour in the same step.
 */
export function FilterBar({ search, filters, more, moreCount = 0, moreWidth = 'md', moreIconOnly = false, moreIcon = FunnelIcon, moreLook = 'default', collapseOnMobile = false, active = false, onClear, onApply, busy = false, actions, touch = false, appearance = 'default', activeCount }: FilterBarProps) {
  const admin = appearance === 'admin';
  collapseOnMobile = collapseOnMobile || admin;
  touch = touch || admin;
  const count = admin ? (activeCount ?? moreCount) : moreCount;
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

  return (
    <Toolbar
      align={moreLook === 'notif' ? 'center' : 'end'}
      search={search ? <FilterSearch key={cleared} search={search} onSubmit={onApply} touch={touch} /> : undefined}
      filters={
        <>
          {collapsed ? null : filters}
          {hasMore || collapsed ? (
            isMobile ? (
              <>
                {moreButton}
                <Drawer open={moreOpen} side="bottom" title={t('kit.filter_bar.filters')} onClose={() => setMoreOpen(false)}>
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
                <Popover trigger={moreButton} width={moreWidth} label={t('kit.filter_bar.filters')}>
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
                {admin ? t('admin.ui.clear_all') : t('kit.filter_bar.clear')}
              </Button>
            </>
          ) : null}
        </>
      }
      actions={actions}
    />
  );
}
