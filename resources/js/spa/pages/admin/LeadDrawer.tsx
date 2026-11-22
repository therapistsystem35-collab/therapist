import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { DescriptionList } from '@/components/common/DescriptionList';
import { Drawer } from '@/components/common/Drawer';
import { InlineLink } from '@/components/common/InlineLink';
import { Text } from '@/components/common/Text';
import { Icon, PencilIcon, Trash2Icon } from '@/components/common/icons';
import { Cluster, Stack } from '@/components/common/layout/layout';
import type { Lead } from '@/lib/api/admin/leads';
import { StatusBadge } from '@/components/common/admin/StatusBadge';
import { t } from '@/lib/i18n/t';

const DASH = '—';

/** A lead in full: every field, the contact links the server built, and the notes. */
export function LeadDrawer({ lead, onClose, onEdit, onDelete }: { lead: Lead | null; onClose: () => void; onEdit: (lead: Lead) => void; onDelete: (lead: Lead) => void }) {
  const links = lead?.contact_links;
  const contacts = lead === null || links === undefined ? [] : [
    { label: t('admin.leads.call'), href: links.tel, text: lead.phone_display },
    { label: t('admin.leads.whatsapp'), href: links.whatsapp, text: lead.phone_display },
    { label: t('admin.leads.instagram'), href: links.instagram, text: lead.instagram_handle === '' ? '' : `@${lead.instagram_handle}` },
    { label: t('admin.leads.email'), href: links.email, text: lead.email },
    { label: t('admin.leads.website'), href: links.website, text: lead.website },
  ].filter((contact) => contact.href !== null);

  return (
    <Drawer
      open={lead !== null}
      title={lead?.name ?? ''}
      subtitle={t('admin.leads.lead_details')}
      size="lg"
      onClose={onClose}
      footer={lead === null ? undefined : (
        <Cluster>
          <Button variant="secondary" type="button" icon={<Icon icon={PencilIcon} />} onClick={() => onEdit(lead)}>{t('admin.leads.edit')}</Button>
          <Button variant="danger-outline" type="button" icon={<Icon icon={Trash2Icon} />} onClick={() => onDelete(lead)}>{t('admin.leads.delete')}</Button>
        </Cluster>
      )}
    >
      {lead === null ? null : (
        <Stack gap="6">
          <DescriptionList
            columns={2}
            wrap
            items={[
              { label: t('admin.leads.status'), value: <StatusBadge status={lead.status} label={lead.status_label} /> },
              { label: t('admin.leads.source'), value: lead.source_label ?? DASH },
              { label: t('admin.leads.type'), value: lead.type_label ?? DASH },
              { label: t('admin.leads.city'), value: lead.city || DASH },
              { label: t('admin.leads.region'), value: lead.region || DASH },
              { label: t('admin.leads.followers'), value: lead.followers === null ? DASH : lead.followers.toLocaleString('en-US') },
              { label: t('admin.leads.found_on'), value: lead.found_at_label ?? DASH },
              { label: t('admin.leads.import_batch'), value: lead.import_batch ?? DASH },
              { label: t('admin.leads.follow_up_date'), value: lead.follow_up_label === null ? DASH : <Badge tone={lead.overdue ? 'danger' : 'neutral'}>{lead.follow_up_label}</Badge> },
              { label: t('admin.leads.last_contacted'), value: lead.last_contacted_label ?? DASH },
              { label: t('admin.leads.added_on'), value: lead.created_label ?? DASH },
            ]}
          />
          <Stack gap="2">
            <Text as="h3" weight="semibold">{t('admin.leads.contact_details')}</Text>
            {contacts.length === 0 ? (
              <Text tone="muted">{DASH}</Text>
            ) : (
              <Stack gap="2">
                {contacts.map((contact) => (
                  <Text as="div" key={contact.label}>
                    <InlineLink href={contact.href ?? '#'} dir="ltr">{contact.label}: {contact.text}</InlineLink>
                  </Text>
                ))}
              </Stack>
            )}
          </Stack>
          <Stack gap="2">
            <Text as="h3" weight="semibold">{t('admin.leads.notes')}</Text>
            <Text tone={lead.notes === '' ? 'muted' : 'default'} preWrap>{lead.notes === '' ? DASH : lead.notes}</Text>
          </Stack>
        </Stack>
      )}
    </Drawer>
  );
}
