import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { getCode, getCodes, TYPE_LABEL } from "@/lib/data";
import { abs } from "@/lib/site";
import Crumbs from "@/components/Crumbs";
import JsonLd from "@/components/JsonLd";
import SearchBox from "@/components/SearchBox";
import WhereToBuy from "@/components/WhereToBuy";

export const dynamicParams = false;

export function generateStaticParams() {
  return getCodes().map((c) => ({ codigo: c.slug }));
}

type Props = { params: Promise<{ codigo: string }> };

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const c = getCode((await params).codigo);
  if (!c) return {};
  const top = c.candidates[0];
  const label = TYPE_LABEL[c.type_hint].toLowerCase();
  const path = `/codigo-smd/${c.slug}/`;
  return {
    title: c.seo_title ?? `Código SMD ${c.code}: ${label} SMD ${top.part_number} (${top.package.replace(/\s*\(.*\)$/, "")})`,
    description: c.summary_pt.length > 158 ? c.summary_pt.slice(0, 155).replace(/\s+\S*$/, "") + "…" : c.summary_pt,
    alternates: { canonical: path },
    openGraph: { title: `Código SMD ${c.code}: qual componente é?`, description: c.summary_pt, url: abs(path) },
  };
}

const CONF = { alta: "Confiança alta", media: "Confiança média", baixa: "Confiança baixa" };

export default async function CodePage({ params }: Props) {
  const c = getCode((await params).codigo);
  if (!c) notFound();
  const published = new Set(getCodes().map((x) => x.slug));
  const related = c.related.filter((r) => published.has(r) && r !== c.slug);
  const isPart = (s: string) => /^[A-Za-z0-9][A-Za-z0-9-]+$/.test(s);
  const parts = [...new Set([...c.candidates.map((k) => k.part_number), ...c.substitutes.map((s) => s.part_number)].map((s) => s.replace(/\s*\(.*?\)/g, "").trim()))].filter(isPart);
  const hub =
    c.type_hint === "diodo"
      ? { name: "Diodos SMD", path: "/diodo-smd/" }
      : c.type_hint === "transistor"
        ? { name: "Transistores SMD", path: "/transistor-smd/" }
        : null;

  return (
    <article>
      <Crumbs
        items={[
          hub ?? { name: "Códigos", path: "/codigo-smd/" },
          { name: c.code, path: `/codigo-smd/${c.slug}/` },
        ]}
      />
      <h1>
        Código SMD <span className="mono">{c.code}</span>: qual {c.type_hint === "diodo" ? "diodo" : "componente"} é?
      </h1>
      <p className="answer lead" data-speakable>{c.summary_pt}</p>
      {c.variants.length > 1 && (
        <p className="small muted">
          Também aparece escrito como: {c.variants.map((v) => <code key={v}>{v} </code>)}
        </p>
      )}

      <h2>Quais componentes usam a marcação {c.code}?</h2>
      <div className="table-wrap">
        <table className="stack">
          <thead>
            <tr>
              <th>Peça</th><th>Fabricante</th><th>Tipo</th><th>Encapsulamento</th><th>Especificações</th><th>Confiança</th>
            </tr>
          </thead>
          <tbody>
            {c.candidates.map((k) => (
              <tr key={k.part_number + k.manufacturer}>
                <td data-label="Peça" className="mono"><div><b>{k.part_number}</b></div></td>
                <td data-label="Fabricante">{k.manufacturer}</td>
                <td data-label="Tipo">{k.type}</td>
                <td data-label="Encapsulamento"><div>{k.package} · {k.pins} pinos{k.pinout && <><br /><span className="small muted">{k.pinout}</span></>}</div></td>
                <td data-label="Especificações" className="small"><div>{Object.entries(k.specs).map(([s, v]) => <div key={s}>{s}: {v}</div>)}</div></td>
                <td data-label="Confiança"><div><span className={`badge ${k.confidence}`}>{CONF[k.confidence]}</span></div></td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {c.candidates.some((k) => k.notes_pt) && (
        <ul className="small">
          {c.candidates.filter((k) => k.notes_pt).map((k) => <li key={k.part_number + k.manufacturer}><b>{k.part_number}:</b> {k.notes_pt}</li>)}
        </ul>
      )}

      <h2>Como saber qual é o {c.code} da sua placa?</h2>
      <p>{c.disambiguation_pt}</p>

      {c.substitutes.length > 0 && (
        <>
          <h2>Qual o substituto do {c.code}?</h2>
          <div className="table-wrap">
            <table className="stack">
              <thead><tr><th>Substituto</th><th>Compatibilidade</th><th>O que conferir</th></tr></thead>
              <tbody>
                {c.substitutes.map((s) => (
                  <tr key={s.part_number}>
                    <td data-label="Substituto" className="mono"><div><b>{s.part_number}</b></div></td>
                    <td data-label="Compatibilidade"><div>{s.compatibility === "direta" ? "Direta" : "Com ressalva"}</div></td>
                    <td data-label="O que conferir"><div>{s.notes_pt}</div></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </>
      )}

      <h2>Onde comprar o {c.code} no Brasil?</h2>
      <WhereToBuy code={c.code} parts={parts} />

      <h2>Datasheets e fontes</h2>
      <ul>
        {c.candidates.map((k) => (
          <li key={k.part_number + k.manufacturer + "ds"}>
            <a href={k.datasheet_url || k.source_ref} rel="noopener" target="_blank">
              {k.part_number} ({k.manufacturer})
            </a>{" "}
            <span className="small muted">{k.source === "datasheet" ? "datasheet do fabricante" : "página do distribuidor"}{k.source_note ? ` · ${k.source_note}` : ""}</span>
          </li>
        ))}
      </ul>
      <p className="warn">
        Confirme a marcação, o encapsulamento e a pinagem no datasheet antes de trocar a peça. Marcações iguais podem
        ser de componentes diferentes conforme o fabricante. Última revisão: {new Date(c.verified_at + "T12:00:00").toLocaleDateString("pt-BR")}.{" "}
        <a href={`/reportar/?de=/codigo-smd/${c.slug}/`} data-reportar>Viu algo errado? Reporte.</a>
      </p>

      <h2>Perguntas frequentes sobre o {c.code}</h2>
      {c.faq.map((f) => (
        <details key={f.q}>
          <summary>{f.q}</summary>
          <p>{f.a}</p>
        </details>
      ))}

      {related.length > 0 && (
        <>
          <h2>Códigos relacionados</h2>
          <div className="grid">
            {related.map((r) => (
              <Link key={r} className="chip" href={`/codigo-smd/${r}/`}><b>{r.toUpperCase()}</b></Link>
            ))}
          </div>
        </>
      )}

      <h2>Buscar outro código</h2>
      <SearchBox />
      <p className="small muted" style={{ marginTop: 10 }}>
        A marcação não bate ou está apagada? <Link href="/identificar/">Identifique pela foto</Link>.
      </p>

      <JsonLd
        data={{
          "@context": "https://schema.org",
          "@type": "FAQPage",
          mainEntity: c.faq.map((f) => ({ "@type": "Question", name: f.q, acceptedAnswer: { "@type": "Answer", text: f.a } })),
        }}
      />
      <JsonLd
        data={{
          "@context": "https://schema.org",
          "@type": "WebPage",
          name: `Código SMD ${c.code}`,
          url: abs(`/codigo-smd/${c.slug}/`),
          dateModified: c.verified_at,
          inLanguage: "pt-BR",
          speakable: { "@type": "SpeakableSpecification", cssSelector: ["[data-speakable]"] },
        }}
      />
    </article>
  );
}
