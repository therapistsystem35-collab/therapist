import { Fragment, useState, type ReactNode } from 'react';
import { ArrowUpRightIcon, InfoIcon, TriangleAlertIcon } from '@/components/common/icons';
import type { WhatsAppMessageDetail, WhatsAppTimelineStep } from '@/lib/api/admin/whatsappMessages';
import { PanelLink } from '@/lib/navigation/PanelLink';
import { formatCount } from '../whatsappMessageDisplay';

const ROOT = 'whatsapp-reminders-page';

/** The details modal body (partials/whatsapp-message-details-modal.blade.php): the chat preview left, the sections right. */
export function MessageDetails({ message }: { message: WhatsAppMessageDetail }) {
  const body = message.message;
  const problem = message.problem;
  const therapistUrl = message.therapist_id !== null ? `/admin-dashboard/therapist-details?therapist_id=${encodeURIComponent(message.therapist_id)}` : null;
  const patientUrl = message.patient_id !== null ? `/admin-dashboard/patient-detail?patient=${encodeURIComponent(message.patient_id)}` : null;
  const missingNote = message.is_reminder
    ? 'Message text was not stored for reminders sent before detailed logging.'
    : `The text of this message is not stored. It used the approved ${message.type_label} template.`;

  return (
    <div className={ROOT}>
    <div className={`${ROOT}__detail`}>
      <div className={`${ROOT}__detail-left`}>
        <section aria-label="Message preview">
          <h3 className={`${ROOT}__section-title`}>Message</h3>
          <div className={`${ROOT}__chat`}>
            <div className={`${ROOT}__bubble`}>
              {body.header ? <p className={`${ROOT}__bubble-header`}>{body.header}</p> : null}
              {body.stored ? (
                <div>
                  <div className={`${ROOT}__bubble-body`} dir="ltr">{boldText((body.ltr_text ?? '').trim())}</div>
                  {body.rtl_text ? (
                    <div>
                      <p className={`${ROOT}__bubble-divider`} aria-hidden="true">━━━━━━━━━━</p>
                      <div className={`${ROOT}__bubble-body`} dir="rtl" lang="ar">{boldText(body.rtl_text.trim())}</div>
                    </div>
                  ) : null}
                </div>
              ) : (
                <p className={`${ROOT}__bubble-missing`}>{missingNote}</p>
              )}
              {body.footer ? <p className={`${ROOT}__bubble-footer`}>{body.footer}</p> : null}
              <span className={`${ROOT}__bubble-time`}>{message.sent_label}</span>
            </div>
            <ul className={`${ROOT}__bubble-buttons`} aria-label="Message buttons">
              {body.buttons.map((label) => (
                <li key={label} className={`${ROOT}__bubble-button`}>
                  <ArrowUpRightIcon aria-hidden="true" />
                  <span>{label}</span>
                </li>
              ))}
            </ul>
          </div>
          {body.copy_version ? <p className={`${ROOT}__muted`}>{message.type_label}, template text version {body.copy_version}</p> : null}
        </section>
      </div>

      <div className={`${ROOT}__detail-right`}>
        <section className={`${ROOT}__detail-card`} aria-label="From and to">
          <h3 className={`${ROOT}__section-title`}>From and to</h3>
          <dl className={`${ROOT}__dl`}>
            <div>
              <dt>From</dt>
              <dd>
                <Person name={message.from_name} url={therapistUrl} />
                {message.from_note ? <small>{message.from_note}</small> : null}
              </dd>
            </div>
            <div>
              <dt>To</dt>
              <dd>
                <Person name={message.to_name} url={patientUrl} />
                {message.file_no ? <small>File {message.file_no}</small> : null}
              </dd>
            </div>
            {message.is_reminder ? (
              <div>
                <dt>Sent to</dt>
                <dd>
                  <span>{message.is_guardian ? 'Guardian of the patient' : 'The patient'}</span>
                  {message.is_guardian && message.recipient_name ? <small>{message.recipient_name}</small> : null}
                </dd>
              </div>
            ) : null}
            <div>
              <dt>Phone</dt>
              <dd dir="ltr">{message.phone ?? 'Not stored'}</dd>
            </div>
          </dl>
        </section>

        <section className={`${ROOT}__detail-card`} aria-label="Message type">
          <h3 className={`${ROOT}__section-title`}>Message</h3>
          <dl className={`${ROOT}__dl`}>
            <div><dt>Type</dt><dd>{message.type_label}</dd></div>
            <div><dt>Status</dt><dd>{message.status_label}</dd></div>
            {message.is_backfill ? <div><dt>Source</dt><dd>Recorded from older records</dd></div> : null}
          </dl>
        </section>

        {message.is_reminder ? (
          <section className={`${ROOT}__detail-card`} aria-label="Appointment">
            <h3 className={`${ROOT}__section-title`}>Appointment</h3>
            <dl className={`${ROOT}__dl`}>
              <div><dt>When</dt><dd>{message.appointment_label ?? 'Not recorded'}</dd></div>
              <div><dt>Where</dt><dd>{message.location ?? ''}</dd></div>
            </dl>
          </section>
        ) : null}

        {problem !== null ? (
          <section className={`${ROOT}__detail-card ${ROOT}__problem`} aria-label="What went wrong">
            <h3 className={`${ROOT}__section-title`}>
              <TriangleAlertIcon aria-hidden="true" />
              <span>{problem.label}</span>
            </h3>
            <p className={`${ROOT}__problem-stage`}>{problem.stage}</p>
            <p>{problem.explanation}</p>
            <p><strong>What to do:</strong> <span>{problem.what_to_do}</span></p>
            <dl className={`${ROOT}__dl ${ROOT}__dl--compact`}>
              {problem.code ? <div><dt>Meta code</dt><dd>{problem.code}</dd></div> : null}
              {problem.title ? <div><dt>Meta title</dt><dd>{problem.title}</dd></div> : null}
              {problem.message ? <div><dt>Meta message</dt><dd>{problem.message}</dd></div> : null}
              {problem.details ? <div><dt>Details</dt><dd>{problem.details}</dd></div> : null}
            </dl>
            <a className={`${ROOT}__link`} href={problem.reference_url} target="_blank" rel="noopener noreferrer">
              Meta error reference<ArrowUpRightIcon aria-hidden="true" />
            </a>
          </section>
        ) : null}

        {message.not_sent_reason ? (
          <section className={`${ROOT}__detail-card`} aria-label="Not sent">
            <h3 className={`${ROOT}__section-title`}>Not sent</h3>
            <p>{message.not_sent_reason}</p>
          </section>
        ) : null}

        <section className={`${ROOT}__detail-card`} aria-label="Timeline">
          <h3 className={`${ROOT}__section-title`}>Timeline</h3>
          <ol className={`${ROOT}__timeline`}>
            {message.timeline.map((step) => (
              <TimelineStep key={step.key} step={step} days={message.raw_retention_days} />
            ))}
          </ol>
        </section>

        <section className={`${ROOT}__detail-card`} aria-label="Recipient actions">
          <h3 className={`${ROOT}__section-title`}>Recipient actions</h3>
          {message.taps.length === 0 && message.clicks.length === 0 ? <p className={`${ROOT}__muted`}>No button tap or link open has been reported yet.</p> : null}
          <ul className={`${ROOT}__actions`}>
            {message.clicks.map((click, index) => (
              <li key={`click-${index}`}>
                <span>{click.label}</span>
                <time>{click.at}</time>
                {click.by_bot ? <span className={`${ROOT}__tag ${ROOT}__tag--muted`}>Link preview, not a person</span> : null}
              </li>
            ))}
            {message.taps.map((tap, index) => (
              <li key={`tap-${index}`}><span>Tapped {tap.label}</span><time>{tap.at}</time></li>
            ))}
          </ul>
        </section>

        {message.pricing !== null ? (
          <section className={`${ROOT}__detail-card`} aria-label="Pricing">
            <h3 className={`${ROOT}__section-title`}>Pricing</h3>
            <dl className={`${ROOT}__dl`}>
              <div><dt>Category</dt><dd>{message.pricing.category}</dd></div>
              <div><dt>Billable</dt><dd>{message.pricing.billable}</dd></div>
            </dl>
          </section>
        ) : null}
      </div>
    </div>
    </div>
  );
}

/** A name, a link in the same tab when the record has a page. */
function Person({ name, url }: { name: string; url: string | null }): ReactNode {
  return url !== null ? (
    <PanelLink to={url} className={`${ROOT}__link`}>
      <span>{name}</span>
      <ArrowUpRightIcon aria-hidden="true" />
    </PanelLink>
  ) : (
    <span>{name}</span>
  );
}

function TimelineStep({ step, days }: { step: WhatsAppTimelineStep; days: number }) {
  const [hintOpen, setHintOpen] = useState(false);

  return (
    <li className={`${ROOT}__timeline-step ${ROOT}__timeline-step--${step.tone}`}>
      <span className={`${ROOT}__timeline-dot`} aria-hidden="true" />
      <div className={`${ROOT}__timeline-body`}>
        <p className={`${ROOT}__timeline-label`}>
          <span>{step.label}</span>
          {step.hint ? (
            <span className={`${ROOT}__hint`}>
              <button type="button" className={`${ROOT}__hint-button`} onClick={() => setHintOpen((open) => !open)} aria-expanded={hintOpen} aria-label="What does this mean?">
                <InfoIcon aria-hidden="true" />
              </button>
              {hintOpen ? <span className={`${ROOT}__hint-text`} role="note">{step.hint}</span> : null}
            </span>
          ) : null}
        </p>
        {step.at ? <time className={`${ROOT}__timeline-time`} dateTime={step.at_iso ?? undefined}>{step.at}</time> : null}
        {step.note ? <p className={`${ROOT}__timeline-note`}>{step.note}</p> : null}
        {step.raw ? (
          <details className={`${ROOT}__raw`}>
            <summary>Raw Meta data</summary>
            <pre>{step.raw}</pre>
          </details>
        ) : null}
        {step.raw_pruned ? <p className={`${ROOT}__muted`}>Raw data removed after {formatCount(days)} days</p> : null}
      </div>
    </li>
  );
}

/** WhatsApp's `*bold*` markers as <strong>; everything else stays plain text (never HTML from the server). */
function boldText(text: string): ReactNode[] {
  return text.split(/(\*[^*\n]+\*)/u).map((part, index) =>
    part.length > 2 && part.startsWith('*') && part.endsWith('*') ? <strong key={index}>{part.slice(1, -1)}</strong> : <Fragment key={index}>{part}</Fragment>,
  );
}
