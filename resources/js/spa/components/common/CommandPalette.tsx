import { useMemo, useState } from 'react';
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/components/ui/command';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useT } from '@/lib/i18n/I18nProvider';

export interface CommandPaletteItem {
  key: string;
  label: string;
  group?: string | null;
}

/**
 * Search-and-jump dialog: shadcn's CommandDialog structure (cmdk in a Radix dialog), built here because
 * CommandDialog passes extra props to the Dialog, so `shouldFilter={false}` would not reach cmdk.
 * Items are grouped by `group`. The search is the app's own rule (label or group contains
 * the text), not cmdk's fuzzy ranking, so results keep their order.
 */
export function CommandPalette({
  open,
  onOpenChange,
  items,
  results,
  onQueryChange,
  onSelect,
  title,
  placeholder,
  emptyText,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  items: CommandPaletteItem[];
  /** Already filtered by the server, e.g. a phone match with only the name displayed. */
  results?: CommandPaletteItem[];
  onQueryChange?: (value: string) => void;
  onSelect: (item: CommandPaletteItem) => void;
  title: string;
  placeholder: string;
  emptyText?: string;
}) {
  const { t } = useT();
  emptyText ??= t('kit.no_results');
  const [query, setQuery] = useState('');
  const needle = query.trim().toLowerCase();

  const groups = useMemo(() => {
    const matches = needle === '' ? items : items.filter((item) => item.label.toLowerCase().includes(needle) || (item.group ?? '').toLowerCase().includes(needle));
    const byGroup = new Map<string, CommandPaletteItem[]>();
    for (const item of results ? [...matches, ...results] : matches) {
      const group = item.group ?? '';
      byGroup.set(group, [...(byGroup.get(group) ?? []), item]);
    }
    return [...byGroup.entries()];
  }, [items, needle, results]);

  const change = (next: boolean) => {
    if (!next) {
      setQuery('');
    }
    onOpenChange(next);
  };

  return (
    <Dialog open={open} onOpenChange={change}>
      <DialogContent className="overflow-hidden p-0" showCloseButton={false}>
        <DialogHeader className="sr-only">
          <DialogTitle>{title}</DialogTitle>
          <DialogDescription>{placeholder}</DialogDescription>
        </DialogHeader>
        <Command
          shouldFilter={false}
          className="**:data-[slot=command-input-wrapper]:h-12 [&_[cmdk-group-heading]]:px-2 [&_[cmdk-group-heading]]:font-medium [&_[cmdk-group-heading]]:text-muted-foreground [&_[cmdk-group]]:px-2 [&_[cmdk-item]]:px-2 [&_[cmdk-item]]:py-3"
        >
          <CommandInput value={query} onValueChange={(value) => { setQuery(value); onQueryChange?.(value); }} placeholder={placeholder} />
          <CommandList>
            <CommandEmpty>{emptyText}</CommandEmpty>
            {groups.map(([group, groupItems]) => (
              <CommandGroup key={group || 'pages'} heading={group || undefined}>
                {groupItems.map((item) => (
                  <CommandItem
                    key={item.key}
                    value={item.key}
                    onSelect={() => {
                      change(false);
                      onSelect(item);
                    }}
                  >
                    {item.label}
                  </CommandItem>
                ))}
              </CommandGroup>
            ))}
          </CommandList>
        </Command>
      </DialogContent>
    </Dialog>
  );
}
