import { useCallback, useMemo, useRef, useState } from 'react';

type Defaults<T extends Record<string, string>> = T;

/**
 * Pattern A-style filters: draft fields edit freely; Apply copies into applied.
 * Defaults are captured on first mount (pass a stable object literal from the page).
 */
export function useDeferredFilters<T extends Record<string, string>>(defaults: Defaults<T>) {
    const defaultsRef = useRef(defaults);
    const [draft, setDraft] = useState<T>(() => ({ ...defaultsRef.current }));
    const [applied, setApplied] = useState<T>(() => ({ ...defaultsRef.current }));

    const setDraftField = useCallback(<K extends keyof T>(key: K, value: T[K]) => {
        setDraft((current) => ({ ...current, [key]: value }));
    }, []);

    const apply = useCallback(() => {
        setApplied({ ...draft });
    }, [draft]);

    const clear = useCallback(() => {
        const next = { ...defaultsRef.current };
        setDraft(next);
        setApplied(next);
    }, []);

    const isActive = useMemo(() => {
        const base = defaultsRef.current;

        return (Object.keys(base) as Array<keyof T>).some((key) => applied[key] !== base[key]);
    }, [applied]);

    return {
        draft,
        applied,
        setDraftField,
        apply,
        clear,
        isActive,
    };
}
