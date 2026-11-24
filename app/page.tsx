import type { Metadata } from "next";
import Link from "next/link";
import { getCodes } from "@/lib/data";
import SearchBox from "@/components/SearchBox";
import CodeGrid from "@/components/CodeGrid";
import IconCamera from "@/components/IconCamera";
import { IconArrow } from "@/components/Icons";
import JsonLd from "@/components/JsonLd";
import { SITE } from "@/lib/site";

export const metadata: Metadata = {
  title: { absolute: "Código SMD: descubra qual é o componente pela marcação" },
  description:
    "Digite a marcação impressa no componente SMD (J3Y, M7, 1AM…) e veja qual transistor ou diodo é, o substituto e onde comprar no Brasil.",
  alternates: { canonical: "/" },
};

const EXEMPLOS = ["J3Y", "M7", "1AM", "2TY"];

export default function Home() {
  const codes = getCodes();
  const exemplos = EXEMPLOS.map((e) => codes.find((c) => c.code === e)).filter((c) => c !== undefined);
  return (
    <>
      <section className="hero" aria-labelledby="hero-titulo">
        <div className="hero-grid">
          <div className="hero-main">
            <p className="eyebrow">Marcação · datasheet · substituto</p>
            <h1 id="hero-titulo">Qual componente é <span>este código?</span></h1>
            <p className="hero-lead">
              Digite a marcação impressa na peça. Você vê o componente, o encapsulamento, o substituto e onde comprar no
              Brasil, conferido no datasheet do fabricante.
            </p>
            <SearchBox autoFocus />
            <p className="hero-try">
              <span>Experimente:</span>
              {exemplos.map((c) => (
                <Link key={c.slug} href={`/codigo-smd/${c.slug}/`}>{c.code}</Link>
              ))}
            </p>
          </div>
          <aside className="hero-card" aria-label="Identificar pela foto">
            <h2>Não dá para ler a marcação?</h2>
            <p>
              Tire uma foto. O site melhora a imagem, lê o código e explica o que a peça faz: SMD, CI, transistor, IGBT.
            </p>
            <Link className="btn" href="/identificar/"><IconCamera /> Identificar pela foto</Link>
          </aside>
        </div>
        <ol className="hero-strip">
          <li><span>01</span> Marcação conferida no datasheet</li>
          <li><span>02</span> Substituto direto</li>
          <li><span>03</span> Onde comprar no Brasil</li>
        </ol>
      </section>

      <section aria-labelledby="mais-buscados">
        <div className="sec-head">
          <div>
            <h2 id="mais-buscados">Códigos que os técnicos mais procuram</h2>
          </div>
          <Link className="btn ghost" href="/codigo-smd/">Ver todos os códigos <IconArrow /></Link>
        </div>
        <CodeGrid codes={codes.slice(0, 12)} />
      </section>

      <section className="split" aria-labelledby="o-que-e">
        <div>
          <h2 id="o-que-e">O que é um código SMD?</h2>
          <p>
            Componentes SMD são pequenos demais para ter o nome completo impresso. O fabricante grava um código curto, de 2
            a 4 caracteres, chamado marcação ou <i>marking code</i>.
          </p>
          <p>
            O mesmo código pode ser usado por peças diferentes. Por isso, além da marcação, contam o encapsulamento
            (SOT-23, SOD-123, SMA), o número de pinos e o circuito onde a peça está.
          </p>
        </div>
        <div className="card tips">
          <h3>Como ler a marcação certo</h3>
          <ul>
            <li>Digite só o que está impresso, como <code>J3Y</code>.</li>
            <li>Letras ou números a mais no fim costumam ser data de fabricação.</li>
            <li>Use lupa ou a câmera do celular com zoom e luz de lado.</li>
            <li>Anote o encapsulamento e quantos pinos a peça tem.</li>
          </ul>
        </div>
      </section>

      <section aria-labelledby="calculadoras">
        <h2 id="calculadoras" className="sec-title">Resistor e capacitor pelo código</h2>
        <div className="tools">
          <Link className="tool" href="/calculadora-resistor-smd/">
            <b>Código de resistor SMD</b>
            <span>103, 4R7, 01C (EIA-96) e 2K2 viram ohms.</span>
            <IconArrow className="icon chip-go" />
          </Link>
          <Link className="tool" href="/calculadora-capacitor-smd/">
            <b>Código de capacitor SMD</b>
            <span>104, 2p2 e 104K viram pF, nF e µF.</span>
            <IconArrow className="icon chip-go" />
          </Link>
        </div>
      </section>

      <JsonLd
        data={{
          "@context": "https://schema.org",
          "@type": "WebSite",
          name: SITE.name,
          url: SITE.url,
          inLanguage: "pt-BR",
          potentialAction: {
            "@type": "SearchAction",
            target: `${SITE.url}/buscar/?q={search_term_string}`,
            "query-input": "required name=search_term_string",
          },
        }}
      />
    </>
  );
}
