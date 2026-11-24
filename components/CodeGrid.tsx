import Link from "next/link";
import type { CodeEntry } from "@/lib/types";
import { IconArrow } from "./Icons";

export default function CodeGrid({ codes }: { codes: CodeEntry[] }) {
  if (codes.length === 0) return <p className="muted">Nenhum código publicado ainda nesta categoria.</p>;
  return (
    <div className="grid">
      {codes.map((c) => (
        <Link key={c.slug} className="chip" href={`/codigo-smd/${c.slug}/`}>
          <b>{c.code}</b>
          <span className="chip-part">{c.candidates[0].part_number}</span>
          <small>{c.candidates[0].package}</small>
          <IconArrow className="icon chip-go" />
        </Link>
      ))}
    </div>
  );
}
