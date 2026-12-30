import { useState } from 'react';
import { Button } from '@/components/common/Button';
import { Checkbox } from '@/components/common/Checkbox';
import { Drawer } from '@/components/common/Drawer';
import { Field } from '@/components/common/Field';
import { ChevronDownIcon, ChevronUpIcon, ClipboardListIcon, Icon, PlusIcon, Trash2Icon } from '@/components/common/icons';
import { Input } from '@/components/common/Input';
import { IcfItemActions, IcfItemControl, IcfItemList, IcfItemRow, IcfPrefillBanner, IcfPrefillPanel, IcfSourceRow } from '@/components/common/casepage/IcfParts';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { Text } from '@/components/common/Text';
import { Textarea } from '@/components/common/Textarea';
import type { IcfSource } from '../../../../../lib/api/physio/caseIcf';
import {
  MAX_CODE,
  MAX_ITEMS,
  MAX_TEXT,
  QUALIFIERS,
  addItems,
  addedSources,
  isRated,
  itemsOf,
  moveItem,
  newItem,
  removeItem,
  sourcesOf,
  updateItem,
  type IcfBox,
  type IcfItem,
  type Polarity,
  type Qualifier,
} from './icfModel';
import { boxHint, boxName, qualifierName, sourceLabel, sourceText, text } from './icfText';

/**
 * The editor of one ICF box, in the sheet that opens once the canvas has zoomed onto it: the box's items (text,
 * qualifier, barrier or facilitator for environmental factors, an optional ICF code, order) and "Prefill from case",
 * which lists the case fields that fit the box to copy in as new items. Edits go straight into the chart's form;
 * the chart is saved from the page.
 */
export function IcfBoxSheet({
  box,
  items,
  sources,
  readOnly,
  onChange,
  onClose,
}: {
  box: IcfBox | null;
  items: IcfItem[];
  sources: IcfSource[];
  readOnly: boolean;
  onChange: (items: IcfItem[]) => void;
  onClose: () => void;
}) {
  return (
    <Drawer
      open={box !== null}
      size="lg"
      title={box !== null ? boxName(box) : ''}
      subtitle={box !== null ? boxHint(box) : undefined}
      onClose={onClose}
      footer={<Button variant="primary" onClick={onClose}>{text('done')}</Button>}
    >
      {box !== null ? <BoxEditor key={box} box={box} items={items} sources={sources} readOnly={readOnly} onChange={onChange} /> : null}
    </Drawer>
  );
}

function BoxEditor({ box, items, sources, readOnly, onChange }: { box: IcfBox; items: IcfItem[]; sources: IcfSource[]; readOnly: boolean; onChange: (items: IcfItem[]) => void }) {
  const own = itemsOf(items, box);
  const fits = sourcesOf(sources, box);
  const added = addedSources(items, box);
  const [prefilling, setPrefilling] = useState(false);
  const [picked, setPicked] = useState<Set<string>>(() => new Set());
  const full = items.length >= MAX_ITEMS;
  const rated = isRated(box);

  const startPrefill = () => {
    // The fields not in the box yet start ticked; one already copied is there to copy again on purpose.
    setPicked(new Set(fits.filter((source) => !added.has(source.key)).map((source) => source.key)));
    setPrefilling(true);
  };

  const prefill = () => {
    const room = MAX_ITEMS - items.length;
    const chosen = fits.filter((source) => picked.has(source.key)).slice(0, Math.max(0, room));
    onChange(addItems(items, chosen.map((source) => newItem(box, sourceText(source), source.key))));
    setPrefilling(false);
  };

  const qualifierOptions = [
    { value: '', label: text('not_rated_short') },
    ...QUALIFIERS.map((value) => ({ value: String(value), label: String(value) })),
  ];

  return (
    <div className="grid gap-4">
      {readOnly ? <Text size="sm" tone="muted">{text('read_only')}</Text> : null}

      {!readOnly && fits.length > 0 && !prefilling ? (
        <IcfPrefillBanner
          text={text('prefill_hint', { count: fits.length })}
          action={<Button variant="tinted" size="sm" icon={<Icon icon={ClipboardListIcon} />} onClick={startPrefill}>{text('prefill')}</Button>}
        />
      ) : null}

      {prefilling ? (
        <IcfPrefillPanel
          title={text('prefill_title')}
          body={text('prefill_body')}
          actions={(
            <>
              <Button variant="ghost" size="sm" onClick={() => setPrefilling(false)}>{text('cancel')}</Button>
              <Button variant="primary" size="sm" disabled={picked.size === 0 || full} onClick={prefill}>{text('add_selected', { count: picked.size })}</Button>
            </>
          )}
        >
            {fits.map((source) => (
              <IcfSourceRow
                key={source.key}
                value={sourceText(source)}
                note={added.has(source.key) ? text('already_added') : null}
                control={(
                  <Checkbox
                    id={`icf-source-${box}-${source.key}`}
                    label={sourceLabel(source.key)}
                    checked={picked.has(source.key)}
                    onCheckedChange={(checked) => setPicked((current) => {
                      const next = new Set(current);
                      if (checked) next.add(source.key);
                      else next.delete(source.key);
                      return next;
                    })}
                  />
                )}
              />
            ))}
        </IcfPrefillPanel>
      ) : null}

      {own.length === 0 ? (
        <Text size="sm" tone="muted">{readOnly ? text('box_empty_read_only') : text('box_empty')}</Text>
      ) : (
        <IcfItemList label={text('items_of', { box: boxName(box) })}>
          {own.map((item, index) => (
            <IcfItemRow
              key={item.id}
              field={(
                <Field id={`icf-item-${item.id}`} label={text('item_label', { number: index + 1 })} hint={item.source !== null ? text('from_field', { field: sourceLabel(item.source) }) : undefined}>
                  <Textarea
                    rows={2}
                    maxLength={MAX_TEXT}
                    readOnly={readOnly}
                    placeholder={text(`placeholder_${box}`)}
                    value={item.text}
                    onChange={(event) => onChange(updateItem(items, item.id, { text: event.target.value }))}
                  />
                </Field>
              )}
              controls={(
                <>
                  {rated ? (
                    <IcfItemControl kind="qualifier" label={text('qualifier')} note={readOnly ? undefined : item.qualifier !== null ? qualifierName(item.qualifier) : text('not_rated')}>
                      {readOnly ? (
                        <Text size="sm">{item.qualifier !== null ? `${item.qualifier} · ${qualifierName(item.qualifier)}` : text('not_rated')}</Text>
                      ) : (
                        <SegmentedControl
                          full
                          label={text('qualifier_of', { item: item.text || text('item_label', { number: index + 1 }) })}
                          value={item.qualifier === null ? '' : String(item.qualifier)}
                          options={qualifierOptions}
                          onChange={(value) => onChange(updateItem(items, item.id, { qualifier: value === '' ? null : (Number(value) as Qualifier) }))}
                        />
                      )}
                    </IcfItemControl>
                  ) : null}
                  {box === 'environmental' ? (
                    <IcfItemControl kind="polarity" label={text('polarity')}>
                      {readOnly ? (
                        <Text size="sm">{text(item.polarity ?? 'barrier')}</Text>
                      ) : (
                        <SegmentedControl
                          full
                          label={text('polarity_of', { item: item.text || text('item_label', { number: index + 1 }) })}
                          value={item.polarity ?? 'barrier'}
                          options={[{ value: 'barrier', label: text('barrier') }, { value: 'facilitator', label: text('facilitator') }]}
                          onChange={(value) => onChange(updateItem(items, item.id, { polarity: value as Polarity }))}
                        />
                      )}
                    </IcfItemControl>
                  ) : null}
                  {box === 'personal' ? null : (
                    <IcfItemControl kind="code">
                      <Field id={`icf-code-${item.id}`} label={text('code')} optional>
                        <Input maxLength={MAX_CODE} readOnly={readOnly} placeholder={text(`code_example_${box}`)} value={item.code} onChange={(event) => onChange(updateItem(items, item.id, { code: event.target.value }))} />
                      </Field>
                    </IcfItemControl>
                  )}
                  {readOnly ? null : (
                    <IcfItemActions>
                      <Button variant="ghost" size="sm" iconOnly icon={<Icon icon={ChevronUpIcon} />} disabled={index === 0} onClick={() => onChange(moveItem(items, item.id, -1))}>{text('move_up')}</Button>
                      <Button variant="ghost" size="sm" iconOnly icon={<Icon icon={ChevronDownIcon} />} disabled={index === own.length - 1} onClick={() => onChange(moveItem(items, item.id, 1))}>{text('move_down')}</Button>
                      <Button variant="danger" size="sm" iconOnly icon={<Icon icon={Trash2Icon} />} onClick={() => onChange(removeItem(items, item.id))}>{text('remove_item')}</Button>
                    </IcfItemActions>
                  )}
                </>
              )}
            />
          ))}
        </IcfItemList>
      )}

      {readOnly ? null : (
        <div className="grid gap-1">
          <Button variant="outlined" icon={<Icon icon={PlusIcon} />} disabled={full} onClick={() => onChange(addItems(items, [newItem(box)]))}>{text('add_item')}</Button>
          {full ? <Text size="caption" tone="warning">{text('too_many', { max: MAX_ITEMS })}</Text> : null}
        </div>
      )}
    </div>
  );
}
