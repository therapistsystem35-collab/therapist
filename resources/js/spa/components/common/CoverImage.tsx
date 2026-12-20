/** A cover photo that fills its frame (an exercise thumbnail in a picker row), loaded lazily. */
export function CoverImage({ src }: { src: string }) {
  return <img src={src} alt="" loading="lazy" decoding="async" className="size-full object-cover" />;
}
