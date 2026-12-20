import { Checkbox } from '@/components/common/Checkbox';
import { Text } from '@/components/common/Text';

/**
 * Shown when a guardian's phone belongs to someone saved under another name: the reason, and the box
 * that says "this person really is the guardian".
 */
export function GuardianConfirm({ error, checked, label, onChange }: {
  error?: string;
  checked: boolean;
  label: string;
  onChange: (checked: boolean) => void;
}) {
  return (
    <div className="flex flex-col gap-2">
      {error ? <Text role="alert" tone="danger" weight="semibold">{error}</Text> : null}
      <Checkbox id="guardian-confirmed" checked={checked} onCheckedChange={onChange} label={label} />
    </div>
  );
}
