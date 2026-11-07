import type { ReactNode } from 'react';
import { Card } from './Card';

/** A chart in a card: the kit Card with the chart's actions beside the title. Props: title, actions, children (the chart canvas). */
export function ChartCard({ title, actions, children }: { title: ReactNode; actions?: ReactNode; children?: ReactNode }) {
  return (
    <Card title={title} headerActions={actions}>
      {children}
    </Card>
  );
}
