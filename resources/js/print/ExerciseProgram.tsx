import { z } from 'zod';
import { useT } from '@/lib/i18n/I18nProvider';
import type { PdfOptions } from '../renderer/registry/types';
import { Logo, PrintLayout } from './PrintLayout';
import { escapeHtml } from './parts';
import { printFont, printToken } from './tokens';

/**
 * The patient's home exercise program (App\Domains\Exercises\Actions\ExportExerciseProgramAction): one card
 * per exercise with its picture (data: URIs), dose, steps, equipment, note and links. The dose lines and
 * frame labels come written by ExerciseProgramService; the footer lines come translated, because Chromium
 * draws them in the page margin outside React. Arabic text runs right to left on its own (dir="auto").
 */
const frame = z.object({ uri: z.string(), label: z.string().nullable(), width: z.number().int(), height: z.number().int() });

export const exerciseProgramSchema = z.object({
  logo: z.string(),
  therapistName: z.string(),
  clinic: z.object({ name: z.string(), phone: z.string(), address: z.string() }),
  patientName: z.string(),
  sessionDate: z.string(),
  footer: z.object({ contact: z.string(), address: z.string(), confidential: z.string(), pageOf: z.string() }),
  exercises: z.array(
    z.object({
      number: z.number().int(),
      name: z.string(),
      media: z.object({ isStrip: z.boolean(), frames: z.array(frame).min(1) }).nullable(),
      doseLines: z.array(z.string()),
      equipment: z.string().nullable(),
      notes: z.string().nullable(),
      description: z.string().nullable(),
      steps: z.array(z.string()),
      videoUrl: z.string().nullable(),
      playUrl: z.string().nullable(),
      isEmpty: z.boolean(),
      keepTogether: z.boolean(),
    }),
  ),
});

export type ExerciseProgramProps = z.infer<typeof exerciseProgramSchema>;

const PIXEL = 'data:image/gif;base64,R0lGODlhAQABAIAAAP///wAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==';

export const exerciseProgramFixture: ExerciseProgramProps = {
  logo: '',
  therapistName: 'Dr. Maya Haddad',
  clinic: { name: 'Haddad Physio Clinic', phone: '+961 71 555 555', address: 'Hamra Street, Beirut' },
  patientName: 'Rana Saleh',
  sessionDate: 'Jul 20, 2026',
  footer: {
    contact: 'Questions? Contact Dr. Maya Haddad · +961 71 555 555',
    address: 'Hamra Street, Beirut',
    confidential: 'Confidential. Prepared for Rana Saleh. Generated Oct 15, 2026.',
    pageOf: 'Page {page} of {pages}',
  },
  exercises: [
    {
      number: 1,
      name: 'Bridge hold',
      media: {
        isStrip: true,
        frames: [
          { uri: PIXEL, label: 'Start', width: 60, height: 60 },
          { uri: PIXEL, label: 'Middle', width: 60, height: 60 },
          { uri: PIXEL, label: 'End', width: 60, height: 60 },
        ],
      },
      doseLines: ['3 sets of 12 reps · hold 1 min 35 sec · 2.5 kg', '2 times a day, 5 days a week · each side'],
      equipment: 'Resistance band',
      notes: 'Slow tempo',
      description: 'A glute strengthening move.',
      steps: ['Lie on your back.', 'Lift your hips.', 'ارفع الوركين ببطء ثم أنزلهما.'],
      videoUrl: 'https://www.youtube.com/watch?v=abc123',
      playUrl: 'https://theralink.test/e/token',
      isEmpty: false,
      keepTogether: true,
    },
    { number: 2, name: 'Plain walk', media: null, doseLines: [], equipment: null, notes: null, description: null, steps: [], videoUrl: null, playUrl: null, isEmpty: true, keepTogether: true },
  ],
};

/** Contact, address and the confidential line on the start side, "Page x of y" on the end side, in the bottom margin. */
export function exerciseProgramPdf(props: ExerciseProgramProps): PdfOptions {
  const lines = [props.footer.contact, props.footer.address, props.footer.confidential].filter((line) => line !== '');
  const pageOf = escapeHtml(props.footer.pageOf)
    .replace('{page}', '<span class="pageNumber"></span>')
    .replace('{pages}', '<span class="totalPages"></span>');
  const style = [
    'width:100%',
    'margin:0 calc(9mm + 36px)',
    'padding-top:6px',
    `border-top:1px solid ${printToken('border')}`,
    'display:flex',
    'justify-content:space-between',
    'gap:12px',
    'font-size:9pt',
    'line-height:1.45',
    `font-family:${escapeHtml(printFont())}`,
    `color:${printToken('muted-foreground')}`,
  ].join(';');

  return {
    margin: { top: '10mm', bottom: '28mm', left: '9mm', right: '9mm' },
    footerTemplate: `<div style="${style}"><div>${lines.map((line) => `<div>${escapeHtml(line)}</div>`).join('')}</div><div style="white-space:nowrap">${pageOf}</div></div>`,
  };
}

function Label({ children }: { children: string }) {
  return <div className="mb-1 text-[9pt] uppercase tracking-wider text-muted-foreground">{children}</div>;
}

function Lines({ text }: { text: string }) {
  return (
    <>
      {text.split(/\r?\n/).map((line, index) => (
        <div key={index} dir="auto">
          {line.trim() === '' ? '\u00a0' : line}
        </div>
      ))}
    </>
  );
}

export function ExerciseProgram(props: ExerciseProgramProps) {
  const { t } = useT();

  return (
    <PrintLayout title={t('print.exercise_program.title')}>
      <header className="mb-3.5 flex items-start justify-between gap-6">
        {props.logo !== '' ? <Logo src={props.logo} width="sm" /> : <span />}
        <div className="grid justify-items-end text-end text-[10pt] text-muted-foreground">
          <span className="text-[11pt] font-bold text-foreground" dir="auto">
            {props.therapistName}
          </span>
          {props.clinic.name !== '' ? <span dir="auto">{props.clinic.name}</span> : null}
          {props.clinic.phone !== '' ? <span>{props.clinic.phone}</span> : null}
        </div>
      </header>

      <div className="mb-3.5 border-t-2 border-b border-t-primary border-b-border pt-3 pb-2.5">
        <h1 className="text-[20pt] leading-none font-bold text-foreground">{t('print.exercise_program.title')}</h1>
        <p className="mt-1 text-[11pt] text-muted-foreground">
          <span dir="auto">{t('print.exercise_program.prepared_for', { name: props.patientName })}</span>
          {props.sessionDate !== '' ? ` · ${props.sessionDate}` : null}
        </p>
      </div>

      <div className="mb-2.5 border-s-[3px] border-primary bg-primary/10 px-3 py-1.5 text-[11pt]">
        <div className="font-bold text-foreground">{t('print.exercise_program.howto_title')}</div>
        <div>{t('print.exercise_program.howto_order')}</div>
        <div>{t('print.exercise_program.howto_play')}</div>
        <div>{t('print.exercise_program.howto_pain')}</div>
      </div>

      {props.exercises.map((exercise) => (
        <article
          key={exercise.number}
          className={`mb-[14pt] border border-border px-[11pt] py-[10pt] text-[11pt] ${exercise.keepTogether ? 'break-inside-avoid' : 'break-before-page'}`}
          data-keep={exercise.keepTogether ? 'together' : 'long'}
        >
          <div className="flex items-start gap-3 break-inside-avoid">
            {exercise.media !== null ? (
              <div className="shrink-0" data-media={exercise.media.isStrip ? 'strip' : 'still'}>
                {exercise.media.isStrip ? (
                  <div className="flex gap-1">
                    {exercise.media.frames.map((item, index) => (
                      <figure key={index} className="text-center">
                        <img src={item.uri} width={item.width} height={item.height} alt="" className="border border-border" />
                        {item.label !== null ? <figcaption className="pt-0.5 text-[9pt] text-muted-foreground">{item.label}</figcaption> : null}
                      </figure>
                    ))}
                  </div>
                ) : (
                  <img src={exercise.media.frames[0].uri} width={exercise.media.frames[0].width} height={exercise.media.frames[0].height} alt="" className="border border-border" />
                )}
              </div>
            ) : null}
            <div className="min-w-0">
              <h2 className="text-[14pt] leading-tight font-bold text-foreground">
                <span className="text-primary">{`${exercise.number}.`}</span> <span dir="auto">{exercise.name}</span>
              </h2>
              {exercise.doseLines.map((line, index) => (
                <div key={index} className="mt-1 leading-snug" data-dose>
                  {line}
                </div>
              ))}
              {exercise.isEmpty ? <div className="mt-1 text-muted-foreground">{t('print.exercise_program.empty')}</div> : null}
            </div>
          </div>

          {exercise.description !== null ? (
            <div className="mt-[10pt] leading-snug">
              <Lines text={exercise.description} />
            </div>
          ) : null}

          {exercise.steps.length > 0 ? (
            <div className="mt-[10pt]">
              <Label>{t('print.exercise_program.how_to')}</Label>
              <ol className="grid gap-1">
                {exercise.steps.map((step, index) => (
                  <li key={index} className="flex gap-1.5 leading-snug" data-step>
                    <span className="w-[18px] shrink-0 font-bold text-primary">{`${index + 1}.`}</span>
                    <span dir="auto">{step}</span>
                  </li>
                ))}
              </ol>
            </div>
          ) : null}

          {exercise.equipment !== null ? (
            <div className="mt-[10pt] text-[9.5pt] text-muted-foreground" dir="auto">
              {t('print.exercise_program.equipment', { text: exercise.equipment })}
            </div>
          ) : null}

          {exercise.notes !== null ? (
            <div className="mt-[10pt] break-inside-avoid border-s-[1.5pt] border-primary ps-2 leading-snug">
              <Label>{t('print.exercise_program.note')}</Label>
              <Lines text={exercise.notes} />
            </div>
          ) : null}

          {exercise.playUrl !== null || exercise.videoUrl !== null ? (
            <div className="mt-[10pt] flex gap-1.5">
              {exercise.playUrl !== null ? (
                <a href={exercise.playUrl} className="inline-block border border-primary px-[9pt] py-[3pt] text-[10pt] font-bold text-primary no-underline">
                  {t('print.exercise_program.play')}
                </a>
              ) : null}
              {exercise.videoUrl !== null ? (
                <a href={exercise.videoUrl} className="inline-block border border-primary px-[9pt] py-[3pt] text-[10pt] font-bold text-primary no-underline">
                  {t('print.exercise_program.watch')}
                </a>
              ) : null}
            </div>
          ) : null}
        </article>
      ))}
    </PrintLayout>
  );
}
