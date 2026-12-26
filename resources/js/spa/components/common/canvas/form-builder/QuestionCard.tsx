import type { DragEvent, ReactNode } from 'react';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { DropdownMenu, DropdownMenuItem } from '@/components/common/DropdownMenu';
import {
  ArchiveIcon,
  ArchiveRestoreIcon,
  CalendarIcon,
  ChevronDownIcon,
  ChevronUpIcon,
  CircleIcon,
  CopyIcon,
  EllipsisVerticalIcon,
  GripHorizontalIcon,
  HashIcon,
  Icon,
  LockIcon,
  Trash2Icon,
} from '@/components/common/icons';
import { Select } from '@/components/common/Select';
import { Switch } from '@/components/common/Switch';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n/I18nProvider';
import { ChoiceOptionsEditor } from './ChoiceOptionsEditor';
import { formQuestionInputId, type FormBuilderTypes, type FormQuestion, type FormQuestionErrorKey } from './types';

const LABEL_INPUT =
  'w-full min-w-0 rounded-t-md border-0 border-b border-border bg-muted/60 px-3 py-3 text-base text-foreground outline-none transition-colors placeholder:text-muted-foreground hover:bg-muted focus:border-b-2 focus:border-primary focus:bg-muted disabled:cursor-not-allowed disabled:bg-transparent disabled:px-0 aria-invalid:border-destructive';

const NUMBER_INPUT =
  'no-spin-buttons h-9 w-20 rounded-md border border-input bg-transparent px-2 text-sm text-foreground outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-60 aria-invalid:border-destructive';

/** The most numbers a scale draws before it shortens to "0 … 100". */
const SCALE_DRAW_LIMIT = 11;

export interface QuestionCardProps<Q extends FormQuestion> {
  question: Q;
  index: number;
  /** 1-based position among questions (sections excluded), or the section's own number. */
  number: number;
  total: number;
  types: FormBuilderTypes;
  scaleBounds: { min: number; max: number };
  active: boolean;
  /** Answered: its content is frozen; it can still move, be required-locked and be deactivated. */
  locked: boolean;
  readOnly: boolean;
  dragging: boolean;
  errors?: Partial<Record<FormQuestionErrorKey, string>>;
  onActivate: () => void;
  onChange: (patch: Partial<FormQuestion>) => void;
  onDuplicate: () => void;
  onRemove: () => void;
  onMove: (delta: -1 | 1) => void;
  onDragStart: (event: DragEvent<HTMLElement>) => void;
  onDragEnter: () => void;
  onDragEnd: () => void;
}

function Placeholder({ icon, children, wide = false }: { icon?: ReactNode; children: ReactNode; wide?: boolean }) {
  return (
    <div className={cn('flex items-center gap-2 border-b border-dotted border-muted-foreground/40 py-2 text-sm text-muted-foreground', wide ? 'w-full' : 'w-full sm:w-1/2')}>
      <span className="flex-1">{children}</span>
      {icon}
    </div>
  );
}

function ErrorLine({ message }: { message?: string }) {
  return message !== undefined ? <p role="alert" className="text-sm text-destructive">{message}</p> : null;
}

/** One question of the form, edited in place (a Google Forms card). A section is a title row between questions. */
export function QuestionCard<Q extends FormQuestion>({
  question,
  index,
  number,
  total,
  types,
  scaleBounds,
  active,
  locked,
  readOnly,
  dragging,
  errors = {},
  onActivate,
  onChange,
  onDuplicate,
  onRemove,
  onMove,
  onDragStart,
  onDragEnter,
  onDragEnd,
}: QuestionCardProps<Q>) {
  const { t } = useT();
  const isSection = question.type === types.section;
  const archived = question.archived === true;
  const frozen = readOnly || locked;
  const knownType = types.options.some((option) => option.value === question.type);
  const typeLabel = types.options.find((option) => option.value === question.type)?.label ?? question.type;
  const cardLabel = isSection ? t('kit.form_builder.section_n', { n: number }) : t('kit.form_builder.question_n', { n: number });

  const changeType = (type: string) => {
    const patch: Partial<FormQuestion> = { type };
    if (types.choice.includes(type) && question.options.filter((option) => option.trim() !== '').length === 0) {
      patch.options = [t('kit.form_builder.option_n', { n: 1 })];
    }
    onChange(patch);
  };

  const body = (() => {
    if (isSection) return null;
    if (types.choice.includes(question.type)) {
      return (
        <ChoiceOptionsEditor
          uid={question.uid}
          options={question.options.length > 0 ? question.options : ['']}
          multiple={question.type === types.multiChoice}
          numbered={question.type !== types.multiChoice}
          disabled={frozen}
          error={errors.options}
          onChange={(options) => onChange({ options })}
        />
      );
    }
    if (question.type === types.scale) {
      const steps = question.scale_step > 0 ? Math.floor((question.scale_max - question.scale_min) / question.scale_step) + 1 : 0;
      const values = steps > 0 && steps <= SCALE_DRAW_LIMIT
        ? Array.from({ length: steps }, (_, at) => question.scale_min + at * question.scale_step)
        : null;
      const numberInput = (key: 'scale_min' | 'scale_max' | 'scale_step', label: string) => (
        <label className="flex items-center gap-2 text-sm text-muted-foreground">
          {label}
          <input
            type="number"
            inputMode="numeric"
            value={Number.isFinite(question[key]) ? question[key] : ''}
            min={key === 'scale_step' ? 1 : scaleBounds.min}
            max={key === 'scale_step' ? undefined : scaleBounds.max}
            disabled={frozen}
            aria-invalid={errors[key] !== undefined || undefined}
            onChange={(event) => onChange({ [key]: event.target.value === '' ? Number.NaN : Number(event.target.value) })}
            className={NUMBER_INPUT}
          />
        </label>
      );
      return (
        <div className="flex flex-col gap-3">
          <div className="flex flex-wrap items-center gap-4">
            {numberInput('scale_min', t('kit.form_builder.scale_from'))}
            {numberInput('scale_max', t('kit.form_builder.scale_to'))}
            {numberInput('scale_step', t('kit.form_builder.scale_step'))}
          </div>
          <ErrorLine message={errors.scale_min ?? errors.scale_max ?? errors.scale_step} />
          <div aria-hidden="true" className="flex flex-wrap items-end gap-3 text-sm text-muted-foreground">
            {values !== null ? values.map((value) => (
              <span key={value} className="flex flex-col items-center gap-1 tabular-nums">
                {value}
                <Icon icon={CircleIcon} size="md" />
              </span>
            )) : <span className="tabular-nums">{`${question.scale_min} … ${question.scale_max}`}</span>}
          </div>
        </div>
      );
    }
    if (question.type === types.textarea) return <Placeholder wide>{t('kit.form_builder.long_answer')}</Placeholder>;
    if (question.type === types.number) return <Placeholder icon={<Icon icon={HashIcon} />}>{t('kit.form_builder.number_answer')}</Placeholder>;
    if (question.type === types.date) return <Placeholder icon={<Icon icon={CalendarIcon} />}>{t('kit.form_builder.date_answer')}</Placeholder>;
    if (question.type === types.boolean) {
      return (
        <div aria-hidden="true" className="flex flex-col gap-2 text-sm text-foreground">
          {[t('kit.form_builder.yes'), t('kit.form_builder.no')].map((choice) => (
            <span key={choice} className="flex items-center gap-3"><span className="text-muted-foreground"><Icon icon={CircleIcon} size="md" /></span>{choice}</span>
          ))}
        </div>
      );
    }
    if (question.type === types.text) return <Placeholder>{t('kit.form_builder.short_answer')}</Placeholder>;
    return <p className="text-sm text-muted-foreground">{t('kit.form_builder.fixed_layout')}</p>;
  })();

  return (
    <section
      aria-label={cardLabel}
      data-active={active || undefined}
      onFocusCapture={onActivate}
      onMouseDown={onActivate}
      onDragEnter={onDragEnter}
      onDragOver={(event) => event.preventDefault()}
      className={cn(
        'group relative overflow-hidden rounded-lg border border-border bg-card shadow-card transition-[box-shadow,opacity]',
        active && !readOnly && 'shadow-elevated-soft',
        archived && 'opacity-70',
        dragging && 'opacity-40',
        isSection && 'border-t-4 border-t-primary/70',
      )}
    >
      {active && !readOnly ? <span aria-hidden="true" className="absolute inset-y-0 start-0 w-1.5 bg-primary" /> : null}

      {!readOnly ? (
        <div className="flex justify-center pt-1">
          <span
            draggable
            onDragStart={onDragStart}
            onDragEnd={onDragEnd}
            title={t('kit.form_builder.drag')}
            className={cn('cursor-grab text-muted-foreground transition-opacity active:cursor-grabbing', active ? 'opacity-100' : 'opacity-0 group-hover:opacity-100')}
          >
            <Icon icon={GripHorizontalIcon} />
          </span>
        </div>
      ) : null}

      <div className={cn('flex flex-col gap-4 px-6 pb-4', readOnly ? 'pt-5' : 'pt-1')}>
        {isSection || archived || locked ? (
          <div className="flex flex-wrap items-center gap-2">
            {isSection ? <Badge>{cardLabel}</Badge> : null}
            {archived ? <Badge tone="warning">{t('kit.form_builder.deactivated')}</Badge> : null}
            {locked && !readOnly ? (
              <span className="flex items-center gap-1 text-label text-muted-foreground">
                <Icon icon={LockIcon} />
                {t('kit.form_builder.locked')}
              </span>
            ) : null}
          </div>
        ) : null}

        <div className="flex flex-col gap-3 sm:flex-row sm:items-start">
          <div className="flex min-w-0 flex-1 flex-col gap-1">
            <input
              id={formQuestionInputId(question.uid)}
              value={question.label}
              disabled={frozen}
              maxLength={255}
              aria-label={isSection ? t('kit.form_builder.section_title') : t('kit.form_builder.question_text')}
              aria-invalid={errors.label !== undefined || undefined}
              placeholder={isSection ? t('kit.form_builder.section_title') : t('kit.form_builder.question_text')}
              onChange={(event) => onChange({ label: event.target.value })}
              className={cn(LABEL_INPUT, isSection && 'text-lg font-semibold')}
            />
            <ErrorLine message={errors.label} />
          </div>
          {!isSection ? (
            <div className="flex w-full flex-col gap-1 sm:w-56">
              {knownType ? (
                <Select
                  id={formQuestionInputId(question.uid, 'type')}
                  aria-label={t('kit.form_builder.question_type')}
                  value={question.type}
                  disabled={frozen}
                  onChange={(event) => changeType(event.target.value)}
                >
                  {types.options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                </Select>
              ) : <Badge>{typeLabel}</Badge>}
              <ErrorLine message={errors.type} />
            </div>
          ) : null}
        </div>

        {body}
      </div>

      {!readOnly ? (
        <div className="flex flex-wrap items-center justify-end gap-1 border-t border-border px-4 py-2">
          <Button variant="ghost" size="sm" iconOnly icon={<Icon icon={CopyIcon} />} onClick={onDuplicate}>
            {t('kit.form_builder.duplicate_n', { name: cardLabel })}
          </Button>
          {locked ? (
            <Button
              variant="ghost"
              size="sm"
              iconOnly
              icon={<Icon icon={archived ? ArchiveRestoreIcon : ArchiveIcon} />}
              title={archived ? t('kit.form_builder.activate') : t('kit.form_builder.deactivate')}
              onClick={() => onChange({ archived: !archived })}
            >
              {archived ? t('kit.form_builder.activate_n', { name: cardLabel }) : t('kit.form_builder.deactivate_n', { name: cardLabel })}
            </Button>
          ) : (
            <Button variant="ghost" size="sm" iconOnly icon={<Icon icon={Trash2Icon} />} onClick={onRemove}>
              {t('kit.form_builder.delete_n', { name: cardLabel })}
            </Button>
          )}
          {!isSection ? (
            <>
              <span aria-hidden="true" className="mx-2 h-6 w-px bg-border" />
              <Switch
                id={`fb-${question.uid}-required`}
                checked={question.required}
                disabled={locked}
                label={t('kit.form_builder.required')}
                onChange={(required) => onChange({ required })}
              />
            </>
          ) : null}
          <DropdownMenu
            align="end"
            trigger={(
              <Button variant="ghost" size="sm" iconOnly icon={<Icon icon={EllipsisVerticalIcon} />}>
                {t('kit.form_builder.more_n', { name: cardLabel })}
              </Button>
            )}
          >
            <DropdownMenuItem icon={<Icon icon={ChevronUpIcon} />} disabled={index === 0} onSelect={() => onMove(-1)}>
              {t('kit.form_builder.move_up')}
            </DropdownMenuItem>
            <DropdownMenuItem icon={<Icon icon={ChevronDownIcon} />} disabled={index === total - 1} onSelect={() => onMove(1)}>
              {t('kit.form_builder.move_down')}
            </DropdownMenuItem>
          </DropdownMenu>
        </div>
      ) : null}
    </section>
  );
}
