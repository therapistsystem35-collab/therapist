import { useId, type ReactNode } from 'react';
import { Grid, Stack } from '@/components/common/layout/layout';

export interface FormSectionProps {
  title: ReactNode;
  description?: ReactNode;
  /** `2` lays the fields out in two columns from `sm` up; a Field with `full` spans both. */
  columns?: 1 | 2;
  children?: ReactNode;
}

/**
 * A titled group of fields inside a form or a modal. It is the in-form heading that pages used to fake with a bare
 * `<p>`, or with `SettingsSection`, which is a three-column page layout and does not belong inside a modal.
 */
export function FormSection({ title, description, columns = 1, children }: FormSectionProps) {
  const id = useId();
  const hasDescription = description !== undefined && description !== null && description !== '';

  return (
    <section aria-labelledby={id} className="flex flex-col gap-3">
      <div className="grid gap-0.5">
        <h3 id={id} className="text-sm font-semibold text-foreground">
          {title}
        </h3>
        {hasDescription ? <p className="text-label text-muted-foreground">{description}</p> : null}
      </div>
      {columns === 2 ? <Grid>{children}</Grid> : <Stack gap="3">{children}</Stack>}
    </section>
  );
}
