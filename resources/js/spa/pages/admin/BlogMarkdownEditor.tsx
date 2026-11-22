import { useLayoutEffect, useRef } from 'react';
import { IconButton } from '@/components/common/IconButton';
import { BoldIcon, CodeIcon, HeadingIcon, Icon, ItalicIcon, LinkIcon, ListIcon, ListOrderedIcon, QuoteIcon, TableIcon, type IconComponent } from '@/components/common/icons';
import { Textarea } from '@/components/common/Textarea';
import { t } from '@/lib/i18n/t';

type Edit = { value: string; start: number; end: number };

const TABLE = '| Column 1 | Column 2 | Column 3 |\n| --- | --- | --- |\n| Text | Text | Text |';

/** Puts `before` and `after` around the selection (or around the caret when nothing is selected). */
function wrap(value: string, start: number, end: number, before: string, after: string): Edit {
  return {
    value: value.slice(0, start) + before + value.slice(start, end) + after + value.slice(end),
    start: start + before.length,
    end: end + before.length,
  };
}

/** Starts every line the selection touches with `prefix` (a numbered list counts up). */
function prefixLines(value: string, start: number, end: number, prefix: (index: number) => string): Edit {
  const from = value.lastIndexOf('\n', start - 1) + 1;
  const found = value.indexOf('\n', end);
  const to = found === -1 ? value.length : found;
  const lines = value.slice(from, to).split('\n').map((line, index) => prefix(index) + line);
  const block = lines.join('\n');

  return { value: value.slice(0, from) + block + value.slice(to), start: from, end: from + block.length };
}

function insertBlock(value: string, start: number, end: number, block: string): Edit {
  const lead = start > 0 && value[start - 1] !== '\n' ? '\n\n' : '';

  return { value: value.slice(0, start) + lead + block + value.slice(end), start: start + lead.length, end: start + lead.length + block.length };
}

/**
 * The body of a blog post: a Markdown textarea with the toolbar the Filament editor has (bold, italic, link, heading,
 * quote, code block, lists, table). The textarea keeps its own undo history for the keyboard.
 */
export function BlogMarkdownEditor({
  id,
  value,
  onChange,
  dir,
  invalid,
  required,
  ...rest
}: {
  id?: string;
  value: string;
  onChange: (value: string) => void;
  dir?: 'ltr' | 'rtl';
  invalid?: boolean;
  required?: boolean;
  'aria-invalid'?: boolean | 'true' | 'false';
  'aria-describedby'?: string;
  'aria-required'?: boolean;
}) {
  const ref = useRef<HTMLTextAreaElement>(null);
  const selection = useRef<{ start: number; end: number } | null>(null);

  useLayoutEffect(() => {
    const pending = selection.current;
    if (pending && ref.current) {
      ref.current.focus();
      ref.current.setSelectionRange(pending.start, pending.end);
      selection.current = null;
    }
  }, [value]);

  const run = (edit: (current: string, start: number, end: number) => Edit) => {
    const area = ref.current;
    const result = edit(value, area?.selectionStart ?? value.length, area?.selectionEnd ?? value.length);
    selection.current = { start: result.start, end: result.end };
    onChange(result.value);
  };

  const tools: { key: string; label: string; icon: IconComponent; apply: (current: string, start: number, end: number) => Edit }[] = [
    { key: 'bold', label: t('admin.blog_post_form.md_bold'), icon: BoldIcon, apply: (v, s, e) => wrap(v, s, e, '**', '**') },
    { key: 'italic', label: t('admin.blog_post_form.md_italic'), icon: ItalicIcon, apply: (v, s, e) => wrap(v, s, e, '*', '*') },
    { key: 'link', label: t('admin.blog_post_form.md_link'), icon: LinkIcon, apply: (v, s, e) => wrap(v, s, e, '[', '](https://)') },
    { key: 'heading', label: t('admin.blog_post_form.md_heading'), icon: HeadingIcon, apply: (v, s, e) => prefixLines(v, s, e, () => '## ') },
    { key: 'quote', label: t('admin.blog_post_form.md_quote'), icon: QuoteIcon, apply: (v, s, e) => prefixLines(v, s, e, () => '> ') },
    { key: 'code', label: t('admin.blog_post_form.md_code'), icon: CodeIcon, apply: (v, s, e) => wrap(v, s, e, '```\n', '\n```') },
    { key: 'bullets', label: t('admin.blog_post_form.md_bullets'), icon: ListIcon, apply: (v, s, e) => prefixLines(v, s, e, () => '- ') },
    { key: 'numbers', label: t('admin.blog_post_form.md_numbers'), icon: ListOrderedIcon, apply: (v, s, e) => prefixLines(v, s, e, (index) => `${index + 1}. `) },
    { key: 'table', label: t('admin.blog_post_form.md_table'), icon: TableIcon, apply: (v, s, e) => insertBlock(v, s, e, TABLE) },
  ];

  return (
    <div className="flex flex-col gap-2">
      <div role="toolbar" aria-label={t('admin.blog_post_form.md_toolbar')} className="flex flex-wrap items-center gap-1">
        {tools.map((tool) => (
          <IconButton key={tool.key} type="button" size="sm" label={tool.label} icon={<Icon icon={tool.icon} />} onClick={() => run(tool.apply)} />
        ))}
      </div>
      <Textarea ref={ref} id={id} rows={20} dir={dir} invalid={invalid} required={required} value={value} onChange={(event) => onChange(event.target.value)} {...rest} />
    </div>
  );
}
