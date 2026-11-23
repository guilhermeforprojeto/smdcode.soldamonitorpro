import type { Metadata } from "next";
import Calculator from "@/components/Calculator";
import Crumbs from "@/components/Crumbs";
import JsonLd from "@/components/JsonLd";
import { abs } from "@/lib/site";

export const metadata: Metadata = {
  title: "Calculadora de resistor SMD: código 3, 4 dígitos e EIA-96",
  description:
    "Descubra o valor do resistor SMD pelo código: 3 dígitos (103), 4 dígitos (1002), EIA-96 (01C) e notação R (4R7). Grátis e com explicação.",
  alternates: { canonical: "/calculadora-resistor-smd/" },
};

const faq = [
  { q: "Como ler o código de resistor SMD de 3 dígitos?", a: "Os dois primeiros dígitos são o valor e o terceiro é quantos zeros acrescentar. 103 é 10 seguido de três zeros: 10.000 Ω, ou 10 kΩ. 472 é 4.700 Ω (4,7 kΩ)." },
  { q: "O que significa o R no código do resistor SMD?", a: "O R marca a posição da vírgula. 4R7 é 4,7 Ω, R10 é 0,10 Ω e 10R é 10 Ω. É comum em resistores de valor baixo, como os shunts de fonte." },
  { q: "Como ler o código EIA-96 do resistor SMD?", a: "Os dois números são a posição do valor na tabela E96 (01 = 100, 02 = 102…) e a letra é o multiplicador: A = ×1, B = ×10, C = ×100, D = ×1.000, X = ×0,1. Assim, 01C é 100 × 100 = 10 kΩ, com tolerância de 1%." },
  { q: "Resistor SMD com código 000 é o quê?", a: "É um resistor de 0 Ω, usado como jumper na placa. Se estiver aberto, provavelmente queimou por um curto em outra parte do circuito." },
];

export default function Page() {
  return (
    <>
      <Crumbs items={[{ name: "Calculadora de resistor SMD", path: "/calculadora-resistor-smd/" }]} />
      <h1>Calculadora de código de resistor SMD</h1>
      <p className="answer lead" data-speakable>
        Digite o código impresso no resistor SMD para ver o valor em ohms. A calculadora reconhece o código de 3 dígitos
        (103 = 10 kΩ), o de 4 dígitos (1002 = 10 kΩ), o EIA-96 (01C = 10 kΩ) e a notação com R (4R7 = 4,7 Ω).
      </p>
      <Calculator kind="resistor" />

      <h2>Exemplos de códigos de resistor SMD</h2>
      <div className="table-wrap">
        <table>
          <thead><tr><th>Código</th><th>Formato</th><th>Valor</th></tr></thead>
          <tbody>
            {[["100", "3 dígitos", "10 Ω"], ["101", "3 dígitos", "100 Ω"], ["102", "3 dígitos", "1 kΩ"], ["103", "3 dígitos", "10 kΩ"], ["104", "3 dígitos", "100 kΩ"], ["472", "3 dígitos", "4,7 kΩ"], ["1001", "4 dígitos", "1 kΩ"], ["4702", "4 dígitos", "47 kΩ"], ["01C", "EIA-96", "10 kΩ"], ["68X", "EIA-96", "49,9 Ω"], ["4R7", "Notação R", "4,7 Ω"], ["R100", "Notação R", "0,1 Ω"], ["000", "Jumper", "0 Ω"]].map(([c, f, v]) => (
              <tr key={c}><td className="mono">{c}</td><td>{f}</td><td>{v}</td></tr>
            ))}
          </tbody>
        </table>
      </div>

      <h2>Perguntas frequentes</h2>
      {faq.map((f) => (
        <details key={f.q}><summary>{f.q}</summary><p>{f.a}</p></details>
      ))}
      <JsonLd data={{ "@context": "https://schema.org", "@type": "SoftwareApplication", name: "Calculadora de resistor SMD", applicationCategory: "UtilitiesApplication", operatingSystem: "Web", url: abs("/calculadora-resistor-smd/"), inLanguage: "pt-BR", offers: { "@type": "Offer", price: "0", priceCurrency: "BRL" } }} />
      <JsonLd data={{ "@context": "https://schema.org", "@type": "FAQPage", mainEntity: faq.map((f) => ({ "@type": "Question", name: f.q, acceptedAnswer: { "@type": "Answer", text: f.a } })) }} />
    </>
  );
}
