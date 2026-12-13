import { useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { ButtonLink } from '@/components/common/Button';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { SearchInput } from '@/components/common/SearchInput';
import { Text } from '@/components/common/Text';
import { FileTextIcon, Icon, PlusIcon, SearchIcon } from '@/components/common/icons';
import { Stack } from '@/components/common/layout/layout';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { usePhysioTemplates, useTemplateLibraryAction, type PhysioTemplateCard as PhysioTemplate } from '@/lib/api/physio/templates';
import { t } from '@/lib/i18n/t';
import { usePageMeta } from '@/lib/shell/pageMeta';
import { PhysioTemplateCard, PhysioTemplateCardSkeleton, TEMPLATE_EDITOR } from './PhysioTemplateCard';
import { createButtonClass, createClass, formActionDialogClass, formActionOverlayClass, gridClass, searchClass, skinClass, toolbarClass } from './templatesClasses';

function actionCopy(template: PhysioTemplate): { heading: string; body: string; confirm: string; danger: boolean } {
  if (template.action === 'Activate') {
    return {
      heading: t('physio.templates.activate_template'),
      body: t('physio.templates.this_template_will_appear_again_when_assigning_forms'),
      confirm: t('physio.templates.confirm'),
      danger: false,
    };
  }
  if (template.is_system) {
    return {
      heading: t('physio.templates.deactivate_template'),
      body: t('physio.templates.this_shared_template_will_stay_in_your_library'),
      confirm: t('physio.templates.confirm'),
      danger: false,
    };
  }
  if (template.action === 'Delete') {
    return {
      heading: t('physio.templates.delete_template'),
      body: t('physio.templates.this_action_cannot_be_undone_the_template_has'),
      confirm: t('physio.templates.action_delete'),
      danger: true,
    };
  }
  return {
    heading: t('physio.templates.deactivate_template'),
    body: t('physio.templates.existing_filled_entries_stay_intact_but_this_template'),
    confirm: t('physio.templates.confirm'),
    danger: false,
  };
}

/** How long the search box waits after the last key before the URL and the list follow it. */
const SEARCH_DEBOUNCE_MS = 200;
const SKELETON_CARDS = 6;

/** The typed text, the term the list filters by (the `search` URL parameter) and the typed-text setter. */
function useUrlSearch(): [string, string, (text: string) => void] {
  const [params, setParams] = useSearchParams();
  const applied = params.get('search') ?? '';
  const [text, setText] = useState(applied);

  useEffect(() => {
    if (text === applied) return undefined;
    const timer = window.setTimeout(() => {
      setParams((current) => {
        const next = new URLSearchParams(current);
        if (text === '') next.delete('search');
        else next.set('search', text);
        return next;
      }, { replace: true });
    }, SEARCH_DEBOUNCE_MS);
    return () => window.clearTimeout(timer);
  }, [text, applied, setParams]);

  return [text, applied, setText];
}

/** The therapist's form template library: search, open the editor (with its responses tab) and run a card's one action. */
export function PhysioTemplates() {
  usePageMeta({ title: t('physio.templates.templates'), breadcrumbs: [{ url: null, label: t('physio.templates.templates') }] });
  const [text, applied, setText] = useUrlSearch();
  const [pending, setPending] = useState<PhysioTemplate | null>(null);
  const list = usePhysioTemplates();
  const action = useTemplateLibraryAction();
  const copy = pending ? actionCopy(pending) : null;
  const cards = list.data ?? [];
  const term = applied.trim().toLowerCase();
  const visible = cards.filter((card) => term === '' || card.name.toLowerCase().includes(term) || card.description.toLowerCase().includes(term));
  const failed = list.isError && list.data === undefined;
  const loaded = list.data !== undefined;

  return (
    <Page>
      <div className={skinClass} data-templates-skin="">
        <PageHeader title={t('physio.templates.templates')} />
        <div data-part="toolbar" className={toolbarClass}>
          {failed ? null : (
            <div data-part="search" className={searchClass}>
              <SearchInput variant="record" value={text} placeholder={t('physio.templates.search_templates')} label={t('physio.templates.search_aria')} onChange={setText} />
            </div>
          )}
          <div data-part="create" className={createClass}>
            <ButtonLink writes to={TEMPLATE_EDITOR} size="section" icon={<Icon icon={PlusIcon} />} faceClassName={createButtonClass}>{t('physio.templates.create_template')}</ButtonLink>
          </div>
        </div>
        {failed ? <ErrorState onRetry={() => void list.refetch()} retrying={list.isFetching} /> : null}
        {list.isLoading ? (
          <div data-part="grid" data-tpl-grid aria-busy="true" className={gridClass}>
            <span className="sr-only">{t('kit.loading')}</span>
            {Array.from({ length: SKELETON_CARDS }, (_, index) => <PhysioTemplateCardSkeleton key={index} />)}
          </div>
        ) : null}
        {loaded && cards.length === 0 ? (
          <EmptyState appearance="physio" title={t('physio.templates.no_templates_yet')} description={t('physio.templates.create_a_reusable_intake_or_assessment_form')} icon={FileTextIcon} />
        ) : null}
        {cards.length > 0 && visible.length === 0 ? (
          <EmptyState appearance="physio" title={t('physio.templates.no_templates_match_your_search')} description={t('physio.templates.try_a_different_name_or_clear_the_search')} icon={SearchIcon} />
        ) : null}
        {visible.length > 0 ? (
          <ul data-part="grid" data-tpl-grid className={gridClass}>
            {visible.map((template) => <PhysioTemplateCard key={template.id} template={template} onAction={setPending} />)}
          </ul>
        ) : null}
      </div>
      <ConfirmModal
        title={copy?.heading ?? t('physio.templates.template_action')}
        dialogId="form-action-dialog"
        writes
        contentClassName={formActionDialogClass}
        overlayClassName={formActionOverlayClass}
        open={pending !== null}
        locked={action.isPending}
        variant={copy?.danger ? 'alert' : 'confirm'}
        onClose={() => {
          if (!action.isPending) setPending(null);
        }}
        onConfirm={() => { if (pending) action.mutate(pending, { onSuccess: () => setPending(null) }); }}
        confirmLabel={copy?.confirm ?? t('physio.templates.confirm')}
        busy={action.isPending}
        busyLabel={t('physio.templates.processing')}
        confirmDisabled={action.isPending}
      >
        {pending ? (
          <Stack gap="2">
            {pending.name.trim() !== '' ? <Text weight="medium" title={pending.name}>{pending.name}</Text> : null}
            <Text tone="muted">{copy?.body}</Text>
          </Stack>
        ) : null}
      </ConfirmModal>
    </Page>
  );
}
