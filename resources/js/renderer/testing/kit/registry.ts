import { z } from 'zod';
import { defineEntry, type Registry } from '../../registry/types';
import { KitMail, KitPrint, KitSite, KitStatus } from './KitTemplates';

const schema = z.object({ heading: z.string().min(1), body: z.string().min(1) });
const fixture = { heading: 'TheraLink kit', body: 'Server-rendered shells for the site, mail and print templates.' };

/**
 * S3 shells (SiteLayout, MailLayout, PrintLayout) as contract fixtures, so the SSR bundle proves
 * they render on the server. Test-only: not merged into registry/index.ts, never served.
 */
export const kitRegistries: Record<'page' | 'mail' | 'pdf', Registry> = {
    page: {
        _kit_site: defineEntry({ component: KitSite, schema, fixture }),
        _kit_status: defineEntry({ component: KitStatus, schema, fixture }),
    },
    mail: { _kit_mail: defineEntry({ component: KitMail, schema, fixture, subject: (props) => props.heading }) },
    pdf: { _kit_print: defineEntry({ component: KitPrint, schema, fixture }) },
};
