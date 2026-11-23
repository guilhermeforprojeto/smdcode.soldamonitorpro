import Link from "next/link";
import JsonLd from "./JsonLd";
import { abs } from "@/lib/site";

export default function Crumbs({ items }: { items: { name: string; path: string }[] }) {
  const all = [{ name: "Início", path: "/" }, ...items];
  return (
    <>
      <nav className="crumbs" aria-label="Trilha">
        {all.map((it, i) => (
          <span key={it.path}>
            {i > 0 && " › "}
            {i < all.length - 1 ? <Link href={it.path}>{it.name}</Link> : <span>{it.name}</span>}
          </span>
        ))}
      </nav>
      <JsonLd
        data={{
          "@context": "https://schema.org",
          "@type": "BreadcrumbList",
          itemListElement: all.map((it, i) => ({ "@type": "ListItem", position: i + 1, name: it.name, item: abs(it.path) })),
        }}
      />
    </>
  );
}
