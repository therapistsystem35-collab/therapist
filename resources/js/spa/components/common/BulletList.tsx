/** A plain bulleted list of short reasons or notes. */
export function BulletList({ items }: { items: string[] }) {
  return (
    <ul className="list-disc ps-5">
      {items.map((item) => (
        <li key={item}>{item}</li>
      ))}
    </ul>
  );
}
