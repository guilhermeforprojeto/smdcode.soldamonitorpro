import type { Metadata } from "next";
import Calculator from "@/components/Calculator";
import Crumbs from "@/components/Crumbs";
import JsonLd from "@/components/JsonLd";
import { abs } from "@/lib/site";
import { VOLT_LETTER } from "@/lib/calc";

export const metadata: Metadata = {
  title: "Calculadora de capacitor SMD: código 104, 106 e tensão",
  description:
    "Converta o código do capacitor SMD (104 = 100 nF, 106 = 10 µF) e a letra de tensão do capacitor de tântalo. Grátis e em português.",
  alternates: { canonical: "/calculadora-capacitor-smd/" },
};

const faq = [
  { q: "Como ler o código 104 do capacitor SMD?", a: "O código está em picofarads: dois dígitos de valor e um de zeros. 104 é 10 seguido de quatro zeros, 100.000 pF, que é 100 nF ou 0,1 µF." },
  { q: "Por que o capacitor cerâmico SMD não tem código?", a: "A maioria dos capacitores cerâmicos SMD sai de fábrica sem marcação. Para saber o valor é preciso medir com capacímetro, fora da placa, ou consultar o esquema e a lista de materiais do aparelho." },
  { q: "O que é a letra no capacitor de tântalo SMD?", a: "Nos capacitores de tântalo, a letra indica a tensão máxima: G = 4 V, J = 6,3 V, A = 10 V, C = 16 V, D = 20 V, E = 25 V, V = 35 V e H = 50 V. A faixa marca o polo positivo." },
];

export default function Page() {
  return (
    <>
      <Crumbs items={[{ name: "Calculadora de capacitor SMD", path: "/calculadora-capacitor-smd/" }]} />
      <h1>Calculadora de código de capacitor SMD</h1>
      <p className="answer lead" data-speakable>
        Digite o código impresso no capacitor SMD. O número está em picofarads: 104 é 100 nF e 106 é 10 µF. Nos
        capacitores de tântalo, uma letra junto ao código indica a tensão, como C = 16 V. A maioria dos cerâmicos não tem
        código impresso.
      </p>
      <Calculator kind="capacitor" />

      <h2>Letra de tensão do capacitor de tântalo</h2>
      <div className="table-wrap">
        <table>
          <thead><tr><th>Letra</th><th>Tensão máxima</th></tr></thead>
          <tbody>{Object.entries(VOLT_LETTER).map(([l, v]) => <tr key={l}><td className="mono">{l}</td><td>{v}</td></tr>)}</tbody>
        </table>
      </div>

      <h2>Perguntas frequentes</h2>
      {faq.map((f) => (
        <details key={f.q}><summary>{f.q}</summary><p>{f.a}</p></details>
      ))}
      <JsonLd data={{ "@context": "https://schema.org", "@type": "SoftwareApplication", name: "Calculadora de capacitor SMD", applicationCategory: "UtilitiesApplication", operatingSystem: "Web", url: abs("/calculadora-capacitor-smd/"), inLanguage: "pt-BR", offers: { "@type": "Offer", price: "0", priceCurrency: "BRL" } }} />
      <JsonLd data={{ "@context": "https://schema.org", "@type": "FAQPage", mainEntity: faq.map((f) => ({ "@type": "Question", name: f.q, acceptedAnswer: { "@type": "Answer", text: f.a } })) }} />
    </>
  );
}
