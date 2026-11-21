import { z } from 'zod';

/** `chrome` props (App\Http\Resources\Site\SiteChromeResource::forRequest): the S3 SiteLayout links. */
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

/** One favicon `<link>`: absolute URL with the `?v=` cache buster (MarketingSeo::icons). */
export const iconSchema = z.object({ rel: z.string(), href: z.string(), type: z.string().optional(), sizes: z.string().optional() });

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
  icons: z.array(iconSchema),
  preloadImages: z.array(z.object({ href: z.string(), type: z.string() })),
  fonts: z.array(z.string()),
});

export const marketingPageSchema = z.object({ chrome: chromeSchema, seo: seoSchema });

const planPeriodSchema = z.object({
  available: z.boolean(),
  price: z.string(),
  originalPrice: z.string().nullable(),
  supporting: z.string().nullable(),
  discount: z.object({ label: z.string(), expiry: z.string() }).nullable(),
});

/** One public plan (App\Http\Resources\Site\Marketing\HomePageProps): prices, not copy. */
export const homePlanSchema = z.object({
  id: z.number(),
  name: z.string(),
  recommended: z.boolean(),
  contactOnly: z.boolean(),
  tier: z.enum(['starter', 'basic', 'other']),
  maxPatients: z.number(),
  storage: z.string(),
  /** Keyed by months; a contact-only plan sends PHP's empty array, which JSON writes as []. */
  periods: z.preprocess((value) => (Array.isArray(value) && value.length === 0 ? {} : value), z.record(z.string(), planPeriodSchema)),
});

export const homePageSchema = marketingPageSchema.extend({
  plans: z.object({ periods: z.array(z.number()), plans: z.array(homePlanSchema) }),
  waitingList: z
    .object({
      action: z.string(),
      phoneCountriesUrl: z.string(),
      limits: z.object({ fullName: z.number(), phone: z.number(), email: z.number() }),
    })
    .nullable(),
});

const stringRecord = z.preprocess((value) => (Array.isArray(value) && value.length === 0 ? {} : value), z.record(z.string(), z.string()));

/** `form` props of /{locale}/contact (App\Http\Resources\Site\Marketing\ContactPageProps). */
export const contactPageSchema = marketingPageSchema.extend({
  form: z.object({
    action: z.string(),
    /** The session CSRF token (hidden `_token`). */
    csrfToken: z.string(),
    /** The one-time spam token (hidden `_contact_token`). */
    token: z.string(),
    enquiryTypes: z.array(z.string()),
    contactEmail: z.string(),
    privacyUrl: z.string(),
    phoneCountries: z.array(z.object({ iso: z.string(), name: z.string(), dial: z.string(), label: z.string(), flag: z.string() }).passthrough()),
    phone: z.object({ iso: z.string(), local: z.string() }),
    values: stringRecord,
    errors: stringRecord,
    success: z.string().nullable(),
    error: z.string().nullable(),
  }),
});

export type ContactPageProps = z.infer<typeof contactPageSchema>;

export type HomePlan = z.infer<typeof homePlanSchema>;
export type HomeProps = z.infer<typeof homePageSchema> & { waitingList: NonNullable<z.infer<typeof homePageSchema>['waitingList']> };
export type HomePageProps = z.infer<typeof homePageSchema>;

export type MarketingSeo = z.infer<typeof seoSchema>;
export type MarketingPageProps = z.infer<typeof marketingPageSchema>;
