import { z } from 'zod';

/** PHP sends an empty associative array as `[]`. */
const stringRecord = z.preprocess((value) => (Array.isArray(value) && value.length === 0 ? {} : value), z.record(z.string(), z.string()));

/** App\Http\Resources\Site\SiteChromeResource. */
export const siteChromeSchema = z.object({
  links: z.object({
    home: z.string(),
    about: z.string(),
    blog: z.string().nullable(),
    policies: z.string(),
    contact: z.string(),
    signIn: z.string(),
    locales: z.object({ en: z.string(), ar: z.string(), fr: z.string().optional() }),
  }),
  contact: z.object({ phoneE164: z.string(), phoneDisplay: z.string(), email: z.string(), instagramUrl: z.string() }),
  current: z.enum(['home', 'about', 'blog', 'policies', 'contact']).nullable(),
  assetVersion: z.string(),
  siteName: z.string(),
  organization: z.object({ name: z.string(), url: z.string(), logo: z.string(), sameAs: z.array(z.string()) }),
});

/** One favicon `<link>`: absolute URL with the `?v=` cache buster (MarketingSeo::icons). */
const iconSchema = z.object({ rel: z.string(), href: z.string(), type: z.string().optional(), sizes: z.string().optional() });

/** App\Http\Resources\Blog\BlogHead. */
export const blogHeadSchema = z.object({
  title: z.string(),
  description: z.string(),
  canonical: z.string(),
  robots: z.string(),
  alternates: stringRecord,
  type: z.enum(['website', 'article']),
  image: z.object({ url: z.string(), width: z.number().nullable(), height: z.number().nullable() }).nullable(),
  themeColor: z.string(),
  verification: z.object({ google: z.string().nullable(), bing: z.string().nullable() }),
  feed: z.object({ url: z.string(), title: z.string() }),
  icons: z.array(iconSchema),
  fonts: z.array(z.string()),
});

/** Structured data nodes, built on the server. */
export const jsonLdNodesSchema = z.array(z.looseObject({ '@type': z.string() }));

/** App\Http\Resources\Blog\BlogImageResource. */
export const blogImageSchema = z.object({ hero: z.string(), card: z.string(), width: z.number(), height: z.number(), alt: z.string() });

const dateSchema = z.object({ iso: z.string(), label: z.string() });

/** App\Http\Resources\Blog\BlogCardResource. */
export const blogCardSchema = z.object({
  url: z.string(),
  title: z.string(),
  excerpt: z.string(),
  /** The language of the title and excerpt: the page's, unless the post is not written in it (the fallback). */
  lang: z.string().optional(),
  dir: z.enum(['ltr', 'rtl']).optional(),
  category: z.string().nullable(),
  image: blogImageSchema.nullable(),
  published: dateSchema,
  minutes: z.number(),
  author: z.string(),
});

/** App\Http\Resources\Blog\BlogIndexResource: the index and a category. */
export const blogIndexSchema = z.object({
  chrome: siteChromeSchema,
  head: blogHeadSchema,
  jsonLd: jsonLdNodesSchema,
  heading: z.string().nullable(),
  description: z.string(),
  search: z.object({ action: z.string(), query: z.string() }),
  categories: z.object({
    all: z.object({ url: z.string(), current: z.boolean() }),
    items: z.array(z.object({ slug: z.string(), name: z.string(), url: z.string(), current: z.boolean() })),
  }),
  featured: blogCardSchema.nullable(),
  posts: z.array(blogCardSchema),
  pagination: z.object({ current: z.number(), last: z.number(), urls: stringRecord }),
  links: z.object({ contact: z.string(), features: z.string() }),
});

/** App\Http\Resources\Blog\BlogArticleResource: an article or its admin preview. */
export const blogArticleSchema = z.object({
  chrome: siteChromeSchema,
  head: blogHeadSchema,
  jsonLd: jsonLdNodesSchema,
  preview: z.boolean(),
  /** The language and direction of the post's text; another language than the page's when the post is not written in it. */
  contentLocale: z.string().optional(),
  contentDir: z.enum(['ltr', 'rtl']).optional(),
  breadcrumbs: z.array(z.object({ name: z.string(), url: z.string() })),
  category: z.object({ slug: z.string(), name: z.string(), url: z.string() }).nullable(),
  title: z.string(),
  /** The card teaser, shown as the lead under the title. */
  excerpt: z.string(),
  byline: z.object({
    author: z.string(),
    reviewer: z.string().nullable(),
    reviewedOn: dateSchema.nullable(),
    published: dateSchema,
    updated: dateSchema.nullable(),
    minutes: z.number(),
    draft: z.boolean(),
  }),
  author: z.object({
    name: z.string(),
    jobTitle: z.string().nullable(),
    bio: z.string().nullable(),
    photo: z.string().nullable(),
    linkedin: z.string().nullable(),
  }).nullable(),
  cover: blogImageSchema.nullable(),
  coverCaption: z.string().nullable(),
  /** The 2–3 sentence direct answer above the body (BlogPost::tldr). */
  tldr: z.string().nullable(),
  toc: z.array(z.object({ id: z.string(), title: z.string() })),
  bodyHtml: z.string(),
  faqs: z.array(z.object({ question: z.string(), answer: z.string() })),
  contactUrl: z.string(),
  related: z.array(blogCardSchema),
});

export type SiteChromeProps = z.infer<typeof siteChromeSchema>;
export type BlogCardProps = z.infer<typeof blogCardSchema>;
export type BlogIndexProps = z.infer<typeof blogIndexSchema>;
export type BlogArticleProps = z.infer<typeof blogArticleSchema>;
