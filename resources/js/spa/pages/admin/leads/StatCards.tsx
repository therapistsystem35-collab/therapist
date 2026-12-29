import { AdminStatCard } from '@/components/common/admin/AdminStatCard';
import { CircleCheckIcon, ClockIcon, Icon, PhoneIcon, SparklesIcon, UserPlusIcon, UsersIcon } from '@/components/common/icons';
import { StatGrid, type StatTone } from '@/components/common/StatCard';
import type { LeadStats } from '@/lib/api/admin/leads';
import { formatCount } from './leadFormat';

export type Card = 'total' | 'new_this_week' | 'contacted' | 'interested' | 'subscribed' | 'overdue';

/** Lead summary cards, the admin stat card like every other admin page. Each card applies the filter it counts. */
export function StatCards({ stats, days, active, onSelect }: { stats: LeadStats | undefined; days: number; active: Card | ''; onSelect: (card: Card) => void }) {
  const cards: { key: Card; label: string; note: string; tone: StatTone; icon: typeof UsersIcon }[] = [
    { key: 'total', label: 'Total leads', note: 'Show all leads', tone: 'primary', icon: UsersIcon },
    { key: 'new_this_week', label: 'New this week', note: `Added in the last ${days} days`, tone: 'primary', icon: UserPlusIcon },
    { key: 'contacted', label: 'Contacted', note: 'Status Contacted', tone: 'neutral', icon: PhoneIcon },
    { key: 'interested', label: 'Interested', note: 'Status Interested', tone: 'primary', icon: SparklesIcon },
    { key: 'subscribed', label: 'Subscribed', note: 'Status Subscribed', tone: 'success', icon: CircleCheckIcon },
    { key: 'overdue', label: 'Overdue', note: 'Follow-up date has passed', tone: 'warning', icon: ClockIcon },
  ];

  return (
    <section aria-label="Lead summary">
      <StatGrid columns="auto">
        {cards.map((card) => {
          const value = stats === undefined ? '…' : formatCount(stats[card.key]);
          return (
            <AdminStatCard
              key={card.key}
              label={card.label}
              value={value}
              helper={card.note}
              tone={card.tone}
              icon={<Icon icon={card.icon} />}
              loading={stats === undefined}
              pressed={active === card.key}
              onClick={() => onSelect(card.key)}
              actionLabel={`${card.label}: ${value}. ${card.note}. Show these leads.`}
            />
          );
        })}
      </StatGrid>
    </section>
  );
}
