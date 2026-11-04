import { createContext } from 'react';
import type { Direction, Locale } from '../registry/types';

export interface RenderContextValue {
    locale: Locale;
    dir: Direction;
}

/** Locale and direction of the current server render. */
export const RenderContext = createContext<RenderContextValue>({ locale: 'en', dir: 'ltr' });
