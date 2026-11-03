import { useEffect, useRef, useState, type RefObject } from 'react';

type Listener = (visible: boolean) => void;

let observer: IntersectionObserver | null = null;
const listeners = new Map<Element, Listener>();

function sharedObserver(): IntersectionObserver {
  observer ??= new IntersectionObserver(
    (entries) => {
      for (const entry of entries) {
        if (!entry.isIntersecting) {
          continue;
        }

        listeners.get(entry.target)?.(true);
        listeners.delete(entry.target);
        observer?.unobserve(entry.target);
      }
    },
    { threshold: 0.15, rootMargin: '0px 0px -40px 0px' },
  );

  return observer;
}

/**
 * Scroll reveal (was public/js/public-home.js, section 2): one shared IntersectionObserver, each
 * element revealed once. The server HTML is visible; only an element that starts below the fold
 * is hidden on mount and faded up when it enters, so nothing on screen ever blinks.
 *
 * Returns the ref and the classes for the element.
 */
export function useReveal<T extends Element>(delayClass = ''): [RefObject<T | null>, string] {
  const ref = useRef<T>(null);
  const [state, setState] = useState<'static' | 'hidden' | 'shown'>('static');

  useEffect(() => {
    const element = ref.current;
    if (element === null || typeof IntersectionObserver !== 'function' || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      return;
    }

    if (element.getBoundingClientRect().top < window.innerHeight) {
      return;
    }

    setState('hidden');
    listeners.set(element, () => setState('shown'));
    sharedObserver().observe(element);

    return () => {
      listeners.delete(element);
      observer?.unobserve(element);
    };
  }, []);

  const classes = {
    static: '',
    hidden: 'translate-y-4 opacity-0 transition duration-500 ease-out',
    shown: `translate-y-0 opacity-100 transition duration-500 ease-out ${delayClass}`,
  }[state];

  return [ref, classes];
}
