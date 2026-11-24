import type { Metadata } from "next";
import Link from "next/link";
import Crumbs from "@/components/Crumbs";
import Identifier from "@/components/Identifier";
import JsonLd from "@/components/JsonLd";
import { SITE, abs } from "@/lib/site";

export const metadata: Metadata = {
  title: "Identificar componente pela foto: código, datasheet e pinagem",
  description:
    "Tire uma foto do componente (SMD, CI, transistor, IGBT) e descubra qual é a peça, o datasheet, a pinagem e para que serve. Também responde dúvidas como \"como funciona o 3845\".",
  alternates: { canonical: "/identificar/" },
};

export default function Identificar() {
  return (
    <>
      <Crumbs items={[{ name: "Identificar pela foto", path: "/identificar/" }]} />
      <h1>Identificar componente pela foto</h1>
      <p className="lead">
        Tire uma foto da peça na placa. A inteligência artificial lê a marcação, descobre qual é o componente, acha o
        datasheet e explica como funciona e onde é usado. Se a marcação estiver difícil de ler, ela pergunta o que falta.
      </p>

      <Identifier />

      <h2>Como tirar uma foto que dá para ler</h2>
      <ul>
        <li><b>Luz de lado, não de frente.</b> Marcação a laser aparece com luz rasante; o flash direto costuma apagar o texto.</li>
        <li><b>Aproxime até ficar em foco</b> e, na tela de ajuste, toque no componente para recortar.</li>
        <li><b>Limpe o fluxo de solda</b> com álcool isopropílico. Giz ou talco esfregado sobre a marcação realça o laser.</li>
        <li><b>Fotografe a serigrafia da placa</b> (Q1, U3, D5) e diga em que aparelho a peça está: isso ajuda a desempatar.</li>
      </ul>

      <h2>Também serve para tirar dúvidas</h2>
      <p>
        Não precisa de foto para perguntar sobre uma peça que você já sabe o número. Digite, por exemplo, <code>3845</code>,{" "}
        <code>TL494</code> ou <code>IRF540</code> para ver o que é, a pinagem, para que serve e os substitutos. Para
        marcações SMD curtas já verificadas, veja também a <Link href="/codigo-smd/">lista de códigos SMD</Link>.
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
