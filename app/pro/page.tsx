import type { Metadata } from "next";
import Crumbs from "@/components/Crumbs";
import WaitlistForm from "./WaitlistForm";

// Preço proposto para medir disposição de pagar (CONTEXTO §9). Ajustar aqui.
const PRICE = "R$ 19,90/mês";

export const metadata: Metadata = {
  title: "Código SMD Pro para assistências técnicas",
  description: "Leitura do código por foto, histórico de placas e lista de compras para assistências técnicas. Entre na lista de espera.",
  alternates: { canonical: "/pro/" },
};

export default function ProPage() {
  return (
    <>
      <Crumbs items={[{ name: "Pro", path: "/pro/" }]} />
      <h1>Código SMD Pro</h1>
      <p className="lead">Para quem conserta placas todo dia e precisa da resposta rápido.</p>
      <ul>
        <li><b>Leitura por foto:</b> aponte a câmera para o componente e receba os candidatos.</li>
        <li><b>Histórico de placas:</b> guarde o que já identificou em cada aparelho.</li>
        <li><b>Lista de compras:</b> junte as peças do serviço e compare onde comprar.</li>
      </ul>
      <p>
        Preço previsto: <b>{PRICE}</b>, pago por Pix ou boleto, com nota fiscal. A busca de códigos e as calculadoras
        continuam gratuitas.
      </p>
      <h2>Entre na lista de espera</h2>
      <WaitlistForm />
    </>
  );
}
