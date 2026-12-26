import type { ComponentType, SVGProps } from 'react';
import { Dialog } from 'radix-ui';
import { GlobeIcon, MailIcon, MessagesSquareIcon, PencilIcon, PhoneIcon, XIcon } from '@/components/common/icons';
import type { Lead } from '@/lib/api/admin/leads';
import { CameraIcon } from './leads/icons';
import { drawerMeta, formatCount, formatDate, notRecorded } from './leads/leadFormat';

/** A lead's details as a right side drawer (a full height sheet on phones). Read only, apart from Edit lead. */
export function LeadDrawer({ lead, onClose, onEdit }: { lead: Lead | null; onClose: () => void; onEdit: (lead: Lead) => void }) {
  return (
    <Dialog.Root open={lead !== null} onOpenChange={(open) => { if (!open) onClose(); }}>
      <Dialog.Portal>
        {lead === null ? null : <Panel lead={lead} onClose={onClose} onEdit={onEdit} />}
      </Dialog.Portal>
    </Dialog.Root>
  );
}

function Panel({ lead, onClose, onEdit }: { lead: Lead; onClose: () => void; onEdit: (lead: Lead) => void }) {
  const links = lead.contact_links;
  const actions: { label: string; href: string | null; icon: ComponentType<SVGProps<SVGSVGElement>>; newTab?: boolean; tone?: string }[] = [
    { label: 'WhatsApp', href: links.whatsapp, icon: MessagesSquareIcon, newTab: true, tone: ' leads-page__quick-action--whatsapp' },
    { label: 'Instagram', href: links.instagram, icon: CameraIcon, newTab: true },
    { label: 'Email', href: links.email, icon: MailIcon },
    { label: 'Website', href: links.website, icon: GlobeIcon, newTab: true },
    { label: 'Call', href: links.tel, icon: PhoneIcon },
  ];
  const rows: [string, string][] = [
    ['Phone', lead.phone_display],
    ['Instagram', lead.instagram_handle === '' ? '' : `@${lead.instagram_handle}`],
    ['Email', lead.email],
    ['Website', lead.website],
    ['Follow-up', formatDate(lead.follow_up_date)],
    ['Last contacted', lead.last_contacted_at_label ?? ''],
    ['Found', formatDate(lead.found_at)],
    ['Followers', lead.followers === null ? '' : formatCount(lead.followers)],
  ];
  const meta = drawerMeta(lead);
  const missing = notRecorded(lead);

  return (
    <div className="leads-page__drawer">
      <Dialog.Overlay className="leads-page__drawer-backdrop" />
      <Dialog.Content className="leads-page__drawer-panel" aria-describedby={undefined}>
        <header className="leads-page__drawer-header">
          <div className="leads-page__drawer-heading">
            <Dialog.Title className="leads-page__drawer-title">{lead.name}</Dialog.Title>
            {meta !== '' ? <p className="leads-page__drawer-meta">{meta}</p> : null}
            <div className="leads-page__drawer-badges">
              <span className={`leads-page__badge leads-page__badge--${lead.badge}`}>{lead.status_label}</span>
              {lead.source_label ? <span className="leads-page__badge leads-page__badge--source">{lead.source_label}</span> : null}
            </div>
          </div>
          <button type="button" className="leads-page__drawer-close" onClick={onClose} aria-label="Close lead details">
            <XIcon className="leads-page__drawer-close-icon" aria-hidden="true" />
          </button>
        </header>

        <div className="leads-page__drawer-body">
          {actions.some((action) => action.href) ? (
            <div className="leads-page__quick-actions" role="group" aria-label="Contact this lead">
              {actions.map(({ label, href, icon: ActionIcon, newTab, tone }) => (href ? (
                <a key={label} className={`leads-page__quick-action${tone ?? ''}`} href={href} target={newTab ? '_blank' : undefined} rel={newTab ? 'noopener noreferrer' : undefined}>
                  <ActionIcon className="leads-page__quick-action-icon" aria-hidden="true" />
                  <span>{label}</span>
                  {newTab ? <span className="leads-page__sr-only">(opens in a new tab)</span> : null}
                </a>
              ) : null))}
            </div>
          ) : null}

          <dl className="leads-page__dl">
            {rows.map(([label, value]) => (value !== '' ? (
              <div key={label}>
                <dt>{label}</dt>
                <dd className="leads-page__dl-number">
                  {value}
                  {label === 'Follow-up' && lead.overdue ? <span className="leads-page__overdue-tag">Overdue</span> : null}
                </dd>
              </div>
            ) : null))}
          </dl>

          <section className="leads-page__drawer-section" aria-labelledby="lead-details-notes-title">
            <h3 id="lead-details-notes-title" className="leads-page__drawer-section-title">Notes</h3>
            {lead.notes !== '' ? <p className="leads-page__drawer-notes">{lead.notes}</p> : <p className="leads-page__drawer-empty">No notes yet.</p>}
          </section>

          <div className="leads-page__drawer-record">
            {missing !== '' ? <p>{missing}</p> : null}
            {lead.record_line !== '' ? <p>{lead.record_line}</p> : null}
            {lead.converted_user_id !== null ? <p>Linked to a therapist account (user ID {lead.converted_user_id})</p> : null}
          </div>
        </div>

        <footer className="leads-page__drawer-footer">
          <button type="button" className="leads-page__toggle" onClick={onClose}>Close</button>
          <button type="button" className="leads-page__toggle leads-page__drawer-edit" onClick={() => onEdit(lead)}>
            <PencilIcon className="leads-page__drawer-btn-icon" aria-hidden="true" />
            Edit lead
          </button>
        </footer>
      </Dialog.Content>
    </div>
  );
}
