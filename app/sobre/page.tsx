import type { Metadata } from "next";
import Crumbs from "@/components/Crumbs";
import { SITE } from "@/lib/site";

export const metadata: Metadata = {
  title: "Sobre o Código SMD BR e como os dados são revisados",
  description: "De onde vêm as informações do Código SMD BR, como cada marcação é verificada e como avisar sobre um erro.",
  alternates: { canonical: "/sobre/" },
};

export default function Sobre() {
  return (
    <>
      <Crumbs items={[{ name: "Sobre", path: "/sobre/" }]} />
      <h1>Sobre o Código SMD BR</h1>
      <p className="lead">
        O Código SMD BR é um buscador em português para técnicos de bancada: você digita a marcação impressa no componente
        e descobre qual peça é, o substituto e onde comprar no Brasil.
      </p>
      <h2>De onde vêm os dados?</h2>
      <p>
        Cada candidato de uma marcação vem do <b>datasheet oficial do fabricante</b> (onsemi, Nexperia, Diodes Inc., Vishay,
        JCET e outros) ou da página de um distribuidor reconhecido. A fonte fica listada no fim de cada página de código.
        Não copiamos bases de outros sites de códigos.
      </p>
      <h2>O que significa a confiança alta, média ou baixa?</h2>
      <ul>
        <li><b>Alta:</b> a marcação aparece no datasheet do fabricante para aquela peça e encapsulamento.</li>
        <li><b>Média:</b> a marcação é usada por esse fabricante, mas a fonte é indireta ou a variante não está clara.</li>
        <li><b>Baixa:</b> é um candidato plausível, ainda sem confirmação em fonte primária.</li>
      </ul>
      <p>Só publicamos uma página de código quando ela tem pelo menos um candidato com confiança alta.</p>
      <h2>Achou um erro?</h2>
      <p>
        Use o <a href="/reportar/" data-reportar>Reportar um problema</a> (também no rodapé de todas as páginas): conte o
        código, a peça que estava na placa e o aparelho, e anexe um print se ajudar. Corrigimos e registramos a data da
        revisão na página.
        {SITE.contactEmail && <> Se preferir, escreva para <a href={`mailto:${SITE.contactEmail}`}>{SITE.contactEmail}</a>.</>}
      </p>
    </>
  );
}
