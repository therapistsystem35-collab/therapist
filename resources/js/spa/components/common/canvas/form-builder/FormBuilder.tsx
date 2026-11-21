import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Button } from '@/components/common/Button';
import { HeadingIcon, Icon, PlusIcon } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import { QuestionCard } from './QuestionCard';
import { formQuestionInputId, type FormBuilderErrors, type FormBuilderTypes, type FormQuestion } from './types';

export interface FormBuilderProps<Q extends FormQuestion> {
  title: string;
  description: string;
  onTitleChange: (title: string) => void;
  onDescriptionChange: (description: string) => void;
  questions: Q[];
  onQuestionsChange: (questions: Q[]) => void;
  /** A fresh row of the given type, with a new uid. */
  createQuestion: (type: string) => Q;
  types: FormBuilderTypes;
  scaleBounds: { min: number; max: number };
  /** Saved ids of answered questions: their content is frozen. */
  lockedIds: ReadonlySet<number>;
  readOnly?: boolean;
  errors?: FormBuilderErrors;
  /** Shown in the header card under the description (status, a note). */
  headerExtra?: ReactNode;
  /** Leaves out the title card, for a host form that edits the name and description itself. */
  headerless?: boolean;
}

const TITLE_INPUT =
  'w-full min-w-0 border-0 border-b border-transparent bg-transparent py-1 text-3xl font-semibold tracking-tight text-foreground outline-none transition-colors placeholder:text-muted-foreground hover:border-border focus:border-b-2 focus:border-primary disabled:cursor-default disabled:hover:border-transparent aria-invalid:border-destructive';

const DESCRIPTION_INPUT =
  'field-sizing-content min-h-6 w-full min-w-0 resize-none border-0 border-b border-transparent bg-transparent py-1 text-sm text-foreground outline-none transition-colors placeholder:text-muted-foreground hover:border-border focus:border-b-2 focus:border-primary disabled:cursor-default disabled:hover:border-transparent';

const newUid = () => (typeof crypto !== 'undefined' && 'randomUUID' in crypto ? crypto.randomUUID() : `q-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 8)}`);

/**
 * A Google Forms style builder: a title card, then one card per question edited in place, and a floating
 * toolbar that adds a question or a section under the active card. Cards reorder by drag handle or the
 * card menu, duplicate, and delete; an answered question (lockedIds) keeps its content and can only move
 * or be deactivated. The page owns the rows and the save; the builder only edits them.
 */
export function FormBuilder<Q extends FormQuestion>({
  title,
  description,
  onTitleChange,
  onDescriptionChange,
  questions,
  onQuestionsChange,
  createQuestion,
  types,
  scaleBounds,
  lockedIds,
  readOnly = false,
  errors = { byIndex: {} },
  headerExtra,
  headerless = false,
}: FormBuilderProps<Q>) {
  const { t } = useT();
  const [activeUid, setActiveUid] = useState<string | null>(null);
  const [dragUid, setDragUid] = useState<string | null>(null);
  const pendingFocusUid = useRef<string | null>(null);
  const [focusTick, setFocusTick] = useState(0);

  const requestFocus = (uid: string) => {
    pendingFocusUid.current = uid;
    setFocusTick((tick) => tick + 1);
  };

  useEffect(() => {
    const uid = pendingFocusUid.current;
    if (uid === null) return;
    pendingFocusUid.current = null;
    const input = document.getElementById(formQuestionInputId(uid));
    if (input instanceof HTMLInputElement) {
      input.focus();
      input.scrollIntoView?.({ block: 'center', behavior: 'smooth' });
    }
  }, [focusTick]);

  const activeIndex = questions.findIndex((question) => question.uid === activeUid);
  const isLocked = (question: Q) => question.id !== null && lockedIds.has(question.id);

  const insert = (question: Q) => {
    const at = activeIndex === -1 ? questions.length : activeIndex + 1;
    onQuestionsChange([...questions.slice(0, at), question, ...questions.slice(at)]);
    setActiveUid(question.uid);
    requestFocus(question.uid);
  };

  const patch = (uid: string, change: Partial<FormQuestion>) =>
    onQuestionsChange(questions.map((question) => (question.uid === uid ? { ...question, ...change } : question)));

  const duplicate = (index: number) => {
    const source = questions[index];
    const copy = { ...source, id: null, uid: newUid(), archived: false, options: [...source.options] } as Q;
    onQuestionsChange([...questions.slice(0, index + 1), copy, ...questions.slice(index + 1)]);
    setActiveUid(copy.uid);
    requestFocus(copy.uid);
  };

  const remove = (index: number) => {
    const next = questions.filter((_, at) => at !== index);
    onQuestionsChange(next);
    const neighbour = next[Math.min(index, next.length - 1)] ?? null;
    setActiveUid(neighbour?.uid ?? null);
  };

  const move = (from: number, to: number) => {
    if (to < 0 || to >= questions.length || from === to) return;
    const next = [...questions];
    const [row] = next.splice(from, 1);
    next.splice(to, 0, row);
    onQuestionsChange(next);
  };

  // Numbers count questions and sections separately, as a patient sees them.
  let questionNumber = 0;
  let sectionNumber = 0;
  const numbers = questions.map((question) => (question.type === types.section ? ++sectionNumber : ++questionNumber));

  const toolbar = !readOnly ? (
    <div
      role="toolbar"
      aria-label={t('kit.form_builder.toolbar')}
      className="sticky bottom-4 z-10 mx-auto flex gap-1 rounded-lg border border-border bg-card p-1 shadow-elevated-soft lg:top-24 lg:bottom-auto lg:mx-0 lg:flex-col lg:self-start"
    >
      <Button variant="ghost" iconOnly icon={<Icon icon={PlusIcon} />} title={t('kit.form_builder.add_question')} onClick={() => insert(createQuestion(types.text))}>
        {t('kit.form_builder.add_question')}
      </Button>
      <Button variant="ghost" iconOnly icon={<Icon icon={HeadingIcon} />} title={t('kit.form_builder.add_section')} onClick={() => insert(createQuestion(types.section))}>
        {t('kit.form_builder.add_section')}
      </Button>
    </div>
  ) : null;

  return (
    <div className="mx-auto flex w-full max-w-4xl flex-col gap-3 lg:grid lg:grid-cols-[minmax(0,1fr)_auto] lg:items-start lg:gap-4">
      <div className="flex min-w-0 flex-col gap-3">
        {headerless ? null : (
          <section
            aria-label={t('kit.form_builder.header')}
            onFocusCapture={() => setActiveUid(null)}
            className="relative overflow-hidden rounded-lg border border-border border-t-8 border-t-primary bg-card px-6 py-5 shadow-card"
          >
            <div className="flex flex-col gap-2">
              <input
                id="fb-title"
                value={title}
                disabled={readOnly}
                maxLength={255}
                aria-label={t('kit.form_builder.title')}
                aria-invalid={errors.title !== undefined || undefined}
                placeholder={t('kit.form_builder.title_placeholder')}
                onChange={(event) => onTitleChange(event.target.value)}
                className={TITLE_INPUT}
              />
              {errors.title !== undefined ? <p role="alert" className="text-sm text-destructive">{errors.title}</p> : null}
              <textarea
                id="fb-description"
                value={description}
                disabled={readOnly}
                rows={1}
                maxLength={5000}
                aria-label={t('kit.form_builder.description')}
                placeholder={readOnly ? '' : t('kit.form_builder.description_placeholder')}
                onChange={(event) => onDescriptionChange(event.target.value)}
                className={DESCRIPTION_INPUT}
              />
              {headerExtra}
            </div>
          </section>
        )}

        {questions.length === 0 ? (
          <div className="flex flex-col items-center gap-3 rounded-lg border border-dashed border-border bg-card px-6 py-10 text-center">
            <p className="font-medium text-foreground">{t('kit.form_builder.empty')}</p>
            <p className="text-sm text-muted-foreground">{t('kit.form_builder.empty_body')}</p>
            {!readOnly ? (
              <Button variant="secondary" icon={<Icon icon={PlusIcon} />} onClick={() => insert(createQuestion(types.text))}>
                {t('kit.form_builder.add_question')}
              </Button>
            ) : null}
          </div>
        ) : null}

        {questions.map((question, index) => (
          <QuestionCard
            key={question.uid}
            question={question}
            index={index}
            number={numbers[index]}
            total={questions.length}
            types={types}
            scaleBounds={scaleBounds}
            active={question.uid === activeUid}
            locked={isLocked(question)}
            readOnly={readOnly}
            dragging={question.uid === dragUid}
            errors={errors.byIndex[index]}
            onActivate={() => setActiveUid(question.uid)}
            onChange={(change) => patch(question.uid, change)}
            onDuplicate={() => duplicate(index)}
            onRemove={() => remove(index)}
            onMove={(delta) => move(index, index + delta)}
            onDragStart={(event) => {
              event.dataTransfer.effectAllowed = 'move';
              event.dataTransfer.setData('text/plain', question.uid);
              setDragUid(question.uid);
              setActiveUid(question.uid);
            }}
            onDragEnter={() => {
              if (dragUid === null || dragUid === question.uid) return;
              move(questions.findIndex((row) => row.uid === dragUid), index);
            }}
            onDragEnd={() => setDragUid(null)}
          />
        ))}

        {errors.questions !== undefined ? <p role="alert" className="text-sm text-destructive">{errors.questions}</p> : null}
      </div>
      {/* Desktop: a column as tall as the cards, so the toolbar can stick beside them. Mobile: it sticks to the bottom. */}
      <div className="contents lg:flex lg:flex-col lg:self-stretch">{toolbar}</div>
    </div>
  );
}

export { newUid as newFormQuestionUid };
