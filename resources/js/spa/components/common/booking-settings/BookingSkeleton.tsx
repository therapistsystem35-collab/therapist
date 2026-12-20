import { Skeleton } from "@/components/ui/skeleton";
import { useT } from "@/lib/i18n/I18nProvider";

function CardShape({ rows }: { rows: number }) {
    return (
        <div className="flex flex-col gap-4 rounded-2xl border border-border bg-card px-6 py-5 shadow-xs">
            <Skeleton className="h-6 w-48 max-w-full" />
            {Array.from({ length: rows }, (_, row) => (
                <Skeleton key={row} className="h-10 w-full" />
            ))}
        </div>
    );
}

/** The Booking tab while it loads: the shapes of its cards (status, places, session length, time off), with no numbers in them. */
export function BookingSkeleton() {
    const { t } = useT();

    return (
        <div aria-busy="true" className="flex flex-col gap-4">
            <span className="sr-only">{t("kit.loading")}</span>
            <CardShape rows={4} />
            <CardShape rows={3} />
            <CardShape rows={2} />
            <CardShape rows={1} />
        </div>
    );
}
