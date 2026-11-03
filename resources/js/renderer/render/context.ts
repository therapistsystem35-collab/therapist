import { createContext, useContext } from 'react';
import type { Direction, Locale } from '../registry/types';

export interface RenderContextValue {
    locale: Locale;
    dir: Direction;
}

export const RenderContext = createContext<RenderContextValue>({ locale: 'en', dir: 'ltr' });

/** Locale and direction of the current server render (layouts set `lang`/`dir` from it). */
export function useRenderContext(): RenderContextValue {
    return useContext(RenderContext);
}
