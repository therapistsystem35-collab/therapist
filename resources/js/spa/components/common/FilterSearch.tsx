import { useEffect, useEffectEvent, useState } from 'react';
import { SearchInput } from '@/components/common/SearchInput';
import type { FilterBarSearch } from './filterBarTypes';

/** The search box, with the typed text kept locally so a debounce never fights the keyboard. */
export function FilterSearch({ search, onSubmit, touch }: { search: FilterBarSearch; onSubmit?: () => void; touch: boolean }) {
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
      label={search.label}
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
