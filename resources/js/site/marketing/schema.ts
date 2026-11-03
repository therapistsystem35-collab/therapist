import { z } from 'zod';

/** `chrome` props (App\Http\Resources\Site\Marketing\MarketingChrome): the S3 SiteLayout links. */
export const chromeSchema = z.object({
  links: z.object({
    home: z.string(),
    about: z.string(),
    blog: z.string().nullable().optional(),
    policies: z.string(),
    contact: z.string(),
    signIn: z.string(),
    locales: z.object({ en: z.string(), ar: z.string() }),
  }),
  contact: z.object({
    phoneE164: z.string(),
    phoneDisplay: z.string(),
    email: z.string(),
    instagramUrl: z.string(),
  }),
  current: z.enum(['home', 'about', 'blog', 'policies', 'contact']),
  assetVersion: z.string(),
});

/** `seo` props (App\Http\Resources\Site\Marketing\MarketingSeo): the URLs and config of the head. */
export const seoSchema = z.object({
  themeColor: z.string(),
  canonical: z.string(),
  alternates: z.record(z.string(), z.string()),
  image: z.object({ url: z.string(), width: z.number(), height: z.number() }),
  siteName: z.string(),
  siteUrl: z.string(),
  logoUrl: z.string(),
  sameAs: z.array(z.string()),
  verification: z.object({ google: z.string().nullable(), bing: z.string().nullable() }),
  fonts: z.array(z.string()),
});

export const marketingPageSchema = z.object({ chrome: chromeSchema, seo: seoSchema });

export type MarketingChrome = z.infer<typeof chromeSchema>;
export type MarketingSeo = z.infer<typeof seoSchema>;
export type MarketingPageProps = z.infer<typeof marketingPageSchema>;
