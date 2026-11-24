import type { Metadata } from "next";
import Link from "next/link";
import { getCodes } from "@/lib/data";
import SearchBox from "@/components/SearchBox";
import CodeGrid from "@/components/CodeGrid";
import IconCamera from "@/components/IconCamera";
import JsonLd from "@/components/JsonLd";
import { SITE } from "@/lib/site";

export const metadata: Metadata = {
  title: { absolute: "Código SMD: descubra qual é o componente pela marcação" },
  description:
    "Digite a marcação impressa no componente SMD (J3Y, M7, 1AM…) e veja qual transistor ou diodo é, o substituto e onde comprar no Brasil.",
  alternates: { canonical: "/" },
};

export default function Home() {
  const codes = getCodes();
  return (
    <>
      <h1>Qual componente é este código SMD?</h1>
      <p className="lead">
        Digite a marcação impressa no componente. Você vê a peça, o encapsulamento, o substituto e onde comprar no Brasil.
      </p>
      <SearchBox autoFocus />
      <p className="small muted">
        Dica: digite só o que está impresso (ex.: <code>J3Y</code>). Letras extras no fim costumam ser código de data e
        são ignoradas.
      </p>

      <div className="card cta-photo">
        <div>
          <p><b>Não consegue ler a marcação? Tire uma foto.</b></p>
          <p className="small muted">A inteligência artificial lê o código, acha o datasheet e explica para que serve a peça: SMD, CI, transistor, IGBT.</p>
        </div>
        <Link className="btn" href="/identificar/"><IconCamera /> Identificar pela foto</Link>
      </div>

      <h2>Códigos mais buscados</h2>
      <CodeGrid codes={codes} />
      <p><Link href="/codigo-smd/">Ver todos os códigos</Link></p>

      <h2>O que é um código SMD?</h2>
      <p>
        Componentes SMD são pequenos demais para ter o nome completo impresso. O fabricante grava um código curto, de 2 a 4
        caracteres, chamado marcação ou <i>marking code</i>. O mesmo código pode ser usado por peças diferentes. Por isso,
        além da marcação, conta o encapsulamento (SOT-23, SOD-123, SMA…), o número de pinos e o circuito onde a peça está.
      </p>

      <h2>Calculadoras</h2>
      <div className="row">
        <Link className="btn ghost" href="/calculadora-resistor-smd/">Código de resistor SMD</Link>
        <Link className="btn ghost" href="/calculadora-capacitor-smd/">Código de capacitor SMD</Link>
      </div>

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
