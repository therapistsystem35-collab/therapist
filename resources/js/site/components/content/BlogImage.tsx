/** A blog image's variants and size, from BlogContentRenderer::imageUrl (the `blog.media` route). */
export interface BlogImageData {
  /** The 1600w hero variant. */
  hero: string;
  /** The 800w card variant. */
  card: string;
  width: number;
  height: number;
  alt: string;
}

/** Responsive blog image (P:components/blog-image): 800w and 1600w variants, lazy unless `eager` (then high fetch priority). The 16:9 crop is in the class's CSS. */
export function BlogImage({ image, sizes = '(max-width: 768px) 100vw, 50vw', eager = false, variant }: { image: BlogImageData; sizes?: string; eager?: boolean; variant?: 'card' | 'cover' }) {
  return (
    <img
      className={variant === 'card' ? 'tl-blog-card__image' : variant === 'cover' ? 'tl-article__cover-image' : undefined}
      src={image.hero}
      srcSet={`${image.card} 800w, ${image.hero} 1600w`}
      sizes={sizes}
      width={image.width}
      height={image.height}
      alt={image.alt}
      loading={eager ? undefined : 'lazy'}
      fetchPriority={eager ? 'high' : undefined}
      decoding="async"
    />
  );
}
