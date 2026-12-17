import { t } from '@/lib/i18n/t';
import { cn } from '@/lib/cn';

/** An unanswered score is distinct from pain-free. Press the selected score again to clear it. */
export function PainScore({
  id,
  label,
  value,
  onChange,
  error,
}: {
  id: string;
  label: string;
  value: number | null;
  onChange: (value: number | null) => void;
  error?: string | null;
}) {
  return (
    <fieldset id={id} className="@container min-w-0" aria-describedby={error ? id + '-error' : undefined}>
      <legend className="mb-1.5 w-full">
        <span className="flex items-center justify-between gap-2 text-sm font-medium">
          {label}
          <span aria-live="polite" className="text-xs text-muted-foreground tabular-nums">
            {value == null ? (
              t('physio.patients_case_detail_page.score_empty')
            ) : (
              <bdi dir="ltr" className="text-sm font-semibold text-primary-ink">
                {value}/10
              </bdi>
            )}
          </span>
        </span>
      </legend>
      <div className="grid grid-cols-5 gap-1.5 @min-[18.5rem]:grid-cols-6 @min-[34rem]:grid-cols-11">
        {Array.from({ length: 11 }, (_, score) => (
          <button
            key={score}
            type="button"
            aria-pressed={score === value}
            onClick={() => onChange(score === value ? null : score)}
            className={cn(
              'min-h-11 cursor-pointer rounded-md border text-sm font-semibold tabular-nums transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
              score === value
                ? 'border-primary bg-primary text-primary-foreground'
                : 'border-border bg-card hover:border-primary hover:bg-primary-soft',
            )}
          >
            {score}
          </button>
        ))}
      </div>
      {error && (
        <p id={id + '-error'} role="alert" className="mt-1 text-xs text-destructive">
          {error}
        </p>
      )}
    </fieldset>
  );
}
