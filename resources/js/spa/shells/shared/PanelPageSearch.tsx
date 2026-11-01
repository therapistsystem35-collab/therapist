import { useEffect, useMemo, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { MagnifyingGlassIcon, XMarkIcon } from '@heroicons/react/24/outline';
import { EmptyState } from '../../components/ui/EmptyState';
import { cn } from '../../lib/cn';
import { useClickOutside } from '../../lib/overlay';
import { isMigrated } from '../../lib/shell/paths';
import type { ShellData } from '../../lib/shell/types';
import { ShellLink } from './ShellLink';

/**
 * filament/shared/panel-page-search.blade.php + Alpine `panelPageSearch` (panel-page-search-scripts):
 * index of visible nav pages A→Z, first 8 results, Ctrl/⌘ + K (not while typing, not when collapsed on
 * < 1024px), ↑/↓, Enter, Esc, clear button. Hidden (collapsed) below 1024px.
 */
const MOBILE_QUERY = '(max-width: 1023px)';

export function PanelPageSearch({ shell }: { shell: ShellData }) {
  const navigate = useNavigate();
  const rootRef = useRef<HTMLDivElement>(null);
  const inputRef = useRef<HTMLInputElement>(null);
  const [query, setQuery] = useState('');
  const [open, setOpen] = useState(false);
  const [activeIndex, setActiveIndex] = useState(0);
  const [mobileCollapsed, setMobileCollapsed] = useState(() => window.matchMedia(MOBILE_QUERY).matches);

  const filteredPages = useMemo(() => {
    const needle = query.trim().toLowerCase();
    const pages =
      needle === ''
        ? shell.search
        : shell.search.filter((page) => (page.label ?? '').toLowerCase().includes(needle) || (page.group ?? '').toLowerCase().includes(needle));
    return pages.slice(0, 8);
  }, [query, shell.search]);

  const close = () => {
    setOpen(false);
    setQuery('');
    setActiveIndex(0);
  };

  const openDropdown = () => {
    if (mobileCollapsed) return;
    setOpen(true);
    setActiveIndex(0);
  };

  useClickOutside(rootRef, open, close);

  useEffect(() => {
    const media = window.matchMedia(MOBILE_QUERY);
    const sync = () => {
      setMobileCollapsed(media.matches);
      if (media.matches) close();
    };
    media.addEventListener('change', sync);
    return () => media.removeEventListener('change', sync);
  }, []);

  useEffect(() => {
    const onKeyDown = (event: KeyboardEvent) => {
      if (!(event.metaKey || event.ctrlKey) || event.key.toLowerCase() !== 'k' || mobileCollapsed) return;
      const target = event.target as HTMLElement | null;
      const tag = target?.tagName?.toLowerCase();
      if (tag === 'input' || tag === 'textarea' || target?.isContentEditable) return;
      event.preventDefault();
      setOpen(true);
      setActiveIndex(0);
      inputRef.current?.focus();
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [mobileCollapsed]);

  const moveActive = (step: number) => {
    if (mobileCollapsed) return;
    if (!open) openDropdown();
    const total = filteredPages.length;
    if (total === 0) return;
    setActiveIndex((index) => (index + step + total) % total);
  };

  const navigateActive = () => {
    if (mobileCollapsed) return;
    const page = filteredPages[activeIndex];
    if (!page?.url) return;
    close();
    if (isMigrated(page.url)) {
      navigate(page.url);
    } else {
      window.location.href = page.url;
    }
  };

  const id = `panel-page-search-input-${shell.panel}`;

  return (
    <div className="panel-page-search" ref={rootRef}>
      {!mobileCollapsed && (
        <div className="panel-page-search__field-wrap">
          <label className="sr-only" htmlFor={id}>
            Search pages
          </label>
          <div className="panel-page-search__field">
            <MagnifyingGlassIcon className="panel-page-search__icon" aria-hidden="true" />
            <input
              id={id}
              ref={inputRef}
              type="search"
              className="panel-page-search__input"
              placeholder="Search pages…"
              autoComplete="off"
              spellCheck={false}
              value={query}
              onChange={(event) => {
                setQuery(event.target.value);
                openDropdown();
              }}
              onFocus={openDropdown}
              onKeyDown={(event) => {
                if (event.key === 'Escape') {
                  event.preventDefault();
                  close();
                } else if (event.key === 'ArrowDown') {
                  event.preventDefault();
                  moveActive(1);
                } else if (event.key === 'ArrowUp') {
                  event.preventDefault();
                  moveActive(-1);
                } else if (event.key === 'Enter') {
                  event.preventDefault();
                  navigateActive();
                }
              }}
            />
            {query.trim() !== '' && (
              <button
                type="button"
                className="panel-page-search__clear"
                aria-label="Clear search"
                onClick={() => {
                  setQuery('');
                  setActiveIndex(0);
                  setOpen(false);
                  requestAnimationFrame(() => inputRef.current?.focus());
                }}
              >
                <XMarkIcon className="panel-page-search__clear-icon" aria-hidden="true" />
              </button>
            )}
            <kbd className="panel-page-search__shortcut" aria-hidden="true">
              ⌘K
            </kbd>
          </div>

          {open && (filteredPages.length > 0 || query.trim() !== '') && (
            <div className="panel-page-search__dropdown">
              {filteredPages.length === 0 && (
                <EmptyState title="No pages match" description="Try a different search term." icon={MagnifyingGlassIcon} size="compact" />
              )}
              <ul className="panel-page-search__results" role="listbox">
                {filteredPages.map((page, index) => (
                  <li role="presentation" key={page.url}>
                    <ShellLink
                      href={page.url}
                      className={cn('panel-page-search__result', index === activeIndex && 'is-active')}
                      role="option"
                      aria-selected={index === activeIndex}
                      onMouseEnter={() => setActiveIndex(index)}
                      onClick={close}
                    >
                      <span className="panel-page-search__result-label">{page.label}</span>
                      {page.group ? <span className="panel-page-search__result-group">{page.group}</span> : null}
                    </ShellLink>
                  </li>
                ))}
              </ul>
            </div>
          )}
        </div>
      )}
    </div>
  );
}
