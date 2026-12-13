import type { ReactNode } from 'react';
import { Button } from '@/components/common/Button';
import { useT } from '@/lib/i18n/I18nProvider';

export interface StickySaveBarProps {
  /** The form has unsaved edits. `false` keeps Save off; leave it out when the page cannot tell. */
  dirty?: boolean;
  busy?: boolean;
  saveLabel?: ReactNode;
  cancelLabel?: ReactNode;
  busyLabel?: ReactNode;
  onSave?: () => void;
  onCancel?: () => void;
  /** Further buttons between Cancel and Save, such as "Save as draft". Pass kit `Button`s. */
  actions?: ReactNode;
  /**
   * The id of the page's `<form>`: Save then submits it (`type="submit" form={formId}`), so a click and Enter in a
   * field take the same path, as in `FormModal`. `onSave` is unused.
   */
  formId?: string;
  /** Replaces the default "unsaved changes" note. */
  message?: ReactNode;
  /** An anchor for a "save your changes" link elsewhere on the page. */
  id?: string;
  /** Below `md` the fixed mobile bottom bar overlays the page area; `true` pins this bar above it instead of under it. */
  aboveMobileNav?: boolean;
}

/**
 * The save row of a long form, pinned to the bottom of the page area so it is always in reach. Replaces the
 * hand-built rows at the end of the blog post, template and settings forms.
 */
export function StickySaveBar({ dirty, busy = false, saveLabel, cancelLabel, busyLabel, onSave, onCancel, formId, message, id, actions, aboveMobileNav = false }: StickySaveBarProps) {
  const { t } = useT();
  const note = message ?? (dirty === true ? t('kit.sticky_save_bar.unsaved') : null);

  return (
    <section id={id} aria-label={t('kit.sticky_save_bar.label')} className={`sticky ${aboveMobileNav ? 'bottom-16 md:bottom-0' : 'bottom-0'} z-10 flex flex-wrap items-center gap-2 border-t border-border bg-background py-3`}>
      {note !== null ? <p className="me-auto text-sm text-muted-foreground">{note}</p> : <span className="me-auto" />}
      {onCancel ? (
        <Button variant="secondary" disabled={busy} onClick={onCancel}>
          {cancelLabel ?? t('kit.cancel')}
        </Button>
      ) : null}
      {actions}
      <Button
        writes
        variant="primary"
        type={formId !== undefined ? 'submit' : 'button'}
        form={formId}
        busy={busy}
        busyLabel={busyLabel}
        disabled={dirty === false}
        onClick={formId === undefined ? onSave : undefined}
      >
        {saveLabel ?? t('kit.sticky_save_bar.save')}
      </Button>
    </section>
  );
}
