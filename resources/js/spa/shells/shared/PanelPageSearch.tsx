import { useEffect, useMemo, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Icon, MagnifyingGlassIcon, XMarkIcon } from '@/components/common/icons';
import { Input } from '@/components/common/Input';
import { Button } from '@/components/common/Button';
import { EmptyState } from '@/components/common/EmptyState';
import { useClickOutside } from '../../lib/overlay';
import { isMigrated } from '../../lib/shell/paths';
import type { ShellData } from '../../lib/shell/types';
import { ShellLink } from './ShellLink';

/**
 * Index of the panel's pages. First 8 matches. Ctrl/Cmd+K opens it (not while typing, and not below 1024px).
 * Arrow keys move the highlight, Enter opens the page, Escape clears it.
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

  if (mobileCollapsed) {
    return null;
  }

  return (
    <div className="relative min-w-0 flex-1" ref={rootRef}>
      <label className="sr-only" htmlFor={id}>
        Search pages
      </label>
      <div className="flex items-center gap-2">
        <MagnifyingGlassIcon className="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
        <Input
          id={id}
          ref={inputRef}
          type="search"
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
          <Button
            variant="ghost"
            size="sm"
            iconOnly
            aria-label="Clear search"
            icon={<Icon icon={XMarkIcon} />}
            onClick={() => {
              setQuery('');
              setActiveIndex(0);
              setOpen(false);
              requestAnimationFrame(() => inputRef.current?.focus());
            }}
          >
            Clear search
          </Button>
        )}
        <kbd className="hidden shrink-0 text-label text-muted-foreground xl:inline" aria-hidden="true">
          ⌘K
        </kbd>
      </div>

      {open && (filteredPages.length > 0 || query.trim() !== '') && (
        <div className="absolute left-0 right-0 z-50 mt-2 max-h-80 overflow-auto rounded-card border border-border bg-surface p-1 shadow-overlay">
          {filteredPages.length === 0 && <EmptyState title="No pages match" description="Try a different search term." icon={MagnifyingGlassIcon} size="compact" />}
          <ul role="listbox">
            {filteredPages.map((page, index) => (
              <li role="presentation" key={page.url}>
                <ShellLink
                  href={page.url}
                  className={`flex items-center justify-between gap-3 rounded-control px-3 py-2 text-control ${index === activeIndex ? 'bg-[color-mix(in_srgb,var(--primary)_12%,var(--background))] text-primary' : 'text-foreground'}`}
                  role="option"
                  aria-selected={index === activeIndex}
                  onMouseEnter={() => setActiveIndex(index)}
                  onClick={close}
                >
                  <span className="truncate">{page.label}</span>
                  {page.group ? <span className="shrink-0 text-label text-muted-foreground">{page.group}</span> : null}
                </ShellLink>
              </li>
            ))}
          </ul>
        </div>
      )}
    </div>
  );
}
