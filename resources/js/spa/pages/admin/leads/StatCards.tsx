import type { LeadStats } from '@/lib/api/admin/leads';
import { formatCount } from './leadFormat';

export type Card = 'total' | 'new_this_week' | 'contacted' | 'interested' | 'subscribed' | 'overdue';

/** Lead summary cards. Each card is a button that applies the filter it counts. */
export function StatCards({ stats, days, active, onSelect }: { stats: LeadStats | undefined; days: number; active: Card | ''; onSelect: (card: Card) => void }) {
  const cards: { key: Card; label: string; note: string; tone?: 'teal' | 'green' | 'amber' }[] = [
    { key: 'total', label: 'Total leads', note: 'Show all leads' },
    { key: 'new_this_week', label: 'New this week', note: `Added in the last ${days} days`, tone: 'teal' },
    { key: 'contacted', label: 'Contacted', note: 'Status Contacted' },
    { key: 'interested', label: 'Interested', note: 'Status Interested', tone: 'teal' },
    { key: 'subscribed', label: 'Subscribed', note: 'Status Subscribed', tone: 'green' },
    { key: 'overdue', label: 'Overdue', note: 'Follow-up date has passed', tone: 'amber' },
  ];

  return (
    <section aria-label="Lead summary">
      <div className="leads-page__cards">
        {cards.map((card) => {
          const value = stats === undefined ? '…' : formatCount(stats[card.key]);
          return (
            <button
              key={card.key}
              type="button"
              className={`leads-page__card${card.tone ? ` leads-page__card--${card.tone}` : ''}${active === card.key ? ' leads-page__card--active' : ''}`}
              onClick={() => onSelect(card.key)}
              aria-pressed={active === card.key}
              aria-label={`${card.label}: ${value}. ${card.note}. Show these leads.`}
              title={card.note}
              data-card={card.key}
            >
              <span className="leads-page__card-label">{card.label}</span>
              <strong className="leads-page__card-value">{value}</strong>
            </button>
          );
        })}
      </div>
    </section>
  );
}
