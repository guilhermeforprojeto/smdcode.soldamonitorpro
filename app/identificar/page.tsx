import type { Metadata } from "next";
import Link from "next/link";
import Crumbs from "@/components/Crumbs";
import Identifier from "@/components/Identifier";
import JsonLd from "@/components/JsonLd";
import { getSearchIndex } from "@/lib/data";
import { SITE, abs } from "@/lib/site";

export const metadata: Metadata = {
  title: "Identificar componente pela foto: código, datasheet e pinagem",
  description:
    "Tire uma foto do componente SMD: o site lê a marcação, você confere o texto e vê qual é a peça, o substituto e onde comprar. Grátis.",
  alternates: { canonical: "/identificar/" },
};

export default function Identificar() {
  return (
    <>
      <Crumbs items={[{ name: "Identificar pela foto", path: "/identificar/" }]} />
      <h1>Identificar componente pela foto</h1>
      <p className="lead">
        Tire uma foto da peça na placa e aproxime a marcação. O site tenta ler o código no seu próprio celular; quando a
        marcação está difícil, a foto vai para a nossa inteligência artificial. Você confere o texto e vê qual é o componente, o
        substituto e onde comprar.
      </p>

      <Identifier index={getSearchIndex()} />

      <h2>Como tirar uma foto que dá para ler</h2>
      <ul>
        <li><b>Luz de lado, não de frente.</b> Marcação a laser aparece com luz rasante; o flash direto costuma apagar o texto.</li>
        <li><b>Aproxime até ficar em foco</b> e, na tela de ajuste, toque na marcação até ela ocupar boa parte do quadro.</li>
        <li><b>Marcação de lado ou de cabeça para baixo?</b> Use Girar antes de ler.</li>
        <li><b>Limpe o fluxo de solda</b> com álcool isopropílico. Giz ou talco esfregado sobre a marcação realça o laser.</li>
        <li><b>Fotografe a serigrafia da placa</b> (Q1, U3, D5) e diga em que aparelho a peça está: isso ajuda a desempatar.</li>
      </ul>

      <h2>Não achou o código?</h2>
      <p>
        A base cresce toda semana, sempre conferida no datasheet do fabricante. Use <b>Pedir este código</b> depois da
        leitura para entrar na fila, ou veja a <Link href="/codigo-smd/">lista de códigos SMD</Link> já verificados.
      </p>

      <JsonLd
        data={{
          "@context": "https://schema.org",
          "@type": "SoftwareApplication",
          name: `${SITE.name}: identificador de componentes por foto`,
          url: abs("/identificar/"),
          applicationCategory: "UtilitiesApplication",
          operatingSystem: "Web",
          inLanguage: "pt-BR",
          offers: { "@type": "Offer", price: "0", priceCurrency: "BRL" },
        }}
      />
    </>
  );
}
