import { useEffect, useRef, useState, type MouseEvent } from 'react';

/**
 * Open state of a help bubble that also opens on click or tap (Radix only opens on hover and keyboard focus, and
 * closes on click). Esc closes through Radix; a pointer press outside the trigger closes here.
 */
export function useTipState<T extends HTMLElement>() {
  const [open, setOpen] = useState(false);
  const trigger = useRef<T>(null);

  useEffect(() => {
    if (!open) {
      return;
    }
    const close = (event: PointerEvent) => {
      if (!trigger.current?.contains(event.target as Node)) {
        setOpen(false);
      }
    };
    document.addEventListener('pointerdown', close);
    return () => document.removeEventListener('pointerdown', close);
  }, [open]);

  const onClick = (event: MouseEvent) => {
    // Radix closes on click; a tap must open instead.
    event.preventDefault();
    setOpen(true);
  };

  return { open, setOpen, trigger, onClick };
}
