import { Skeleton } from '@/components/ui/skeleton';
import { useT } from '@/lib/i18n/I18nProvider';

export type PageSkeletonVariant = 'list' | 'detail' | 'form';

function Bar({ width }: { width: 'sm' | 'md' | 'lg' | 'full' }) {
  const size = { sm: 'w-24', md: 'w-48', lg: 'w-72', full: 'w-full' }[width];
  return <Skeleton className={`h-4 ${size}`} />;
}

/**
 * The placeholder a page shows while its first load runs: the shape of a list, a detail page or a form. It
 * is marked busy with a screen-reader label, and holds no numbers, so a skeleton can never be read as an empty result.
 */
export function PageSkeleton({ variant = 'list' }: { variant?: PageSkeletonVariant }) {
  const { t } = useT();

  return (
    <div aria-busy="true" className="flex flex-col gap-4">
      <span className="sr-only">{t('kit.loading')}</span>
      {variant === 'list' ? (
        <>
          <Skeleton className="h-9 w-72 max-w-full" />
          <div className="flex flex-col gap-3 rounded-md border p-4">
            {Array.from({ length: 5 }, (_, row) => (
              <div key={row} className="flex items-center gap-4">
                <Skeleton className="size-8 shrink-0 rounded-full" />
                <Bar width="md" />
                <Bar width="sm" />
              </div>
            ))}
          </div>
        </>
      ) : null}
      {variant === 'detail' ? (
        <>
          <div className="flex items-center gap-4">
            <Skeleton className="size-14 shrink-0 rounded-full" />
            <div className="flex flex-col gap-2">
              <Skeleton className="h-6 w-56" />
              <Bar width="md" />
            </div>
          </div>
          <div className="flex flex-col gap-3 rounded-lg border p-4">
            <Bar width="sm" />
            <Bar width="full" />
            <Bar width="lg" />
          </div>
        </>
      ) : null}
      {variant === 'form' ? (
        <div className="flex flex-col gap-4 rounded-lg border p-4">
          {Array.from({ length: 4 }, (_, field) => (
            <div key={field} className="flex flex-col gap-2">
              <Bar width="sm" />
              <Skeleton className="h-9 w-full" />
            </div>
          ))}
        </div>
      ) : null}
    </div>
  );
}

const CARD_SKELETON_FRAME = 'flex min-h-51 flex-col justify-between gap-4 rounded-2xl border p-4';

/**
 * One card-shaped placeholder (icon tile, badges, title, two lines of text, the action row) for a card grid that is loading.
 * `frameClassName` replaces the default frame classes for a grid whose cards paint their own frame (physio Templates).
 */
export function CardSkeleton({ frameClassName = CARD_SKELETON_FRAME }: { frameClassName?: string }) {
  return (
    <div data-slot="card-skeleton" className={frameClassName}>
      <div className="flex items-start gap-3.5">
        <Skeleton className="size-12 shrink-0 rounded-[0.9rem]" />
        <div className="flex min-w-0 flex-1 flex-col gap-2">
          <Skeleton className="h-4 w-24" />
          <Skeleton className="h-5 w-3/4" />
          <Skeleton className="h-4 w-full" />
        </div>
      </div>
      <Skeleton className="h-9 w-full" />
    </div>
  );
}
