import { z } from 'zod';
import { Health } from '../templates/Health';
import { defineEntry, type Registry } from './types';

/** Renderer-owned templates. `_health` is registered for every kind. */
export const registry: Registry = {
    _health: defineEntry({
        component: Health,
        schema: z.object({ message: z.string().min(1) }),
        fixture: { message: 'renderer ok' },
        subject: (props) => props.message,
    }),
};
