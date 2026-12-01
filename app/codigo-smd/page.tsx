import type { Metadata } from "next";
import { getCodes, TYPE_LABEL } from "@/lib/data";
import CodeGrid from "@/components/CodeGrid";
import Crumbs from "@/components/Crumbs";
import SearchBox from "@/components/SearchBox";

export const metadata: Metadata = {
  title: "Tabela de códigos SMD: transistores e diodos",
  description: "Lista de marcações SMD conferidas, com a peça, o encapsulamento, o substituto e onde comprar no Brasil.",
  alternates: { canonical: "/codigo-smd/" },
};

export default function CodesIndex() {
  const codes = getCodes();
  const types = [...new Set(codes.map((c) => c.type_hint))];
  return (
    <>
      <Crumbs items={[{ name: "Códigos", path: "/codigo-smd/" }]} />
      <h1>Códigos SMD</h1>
      <p className="lead">
        {codes.length} marcações conferidas com fonte em datasheet de fabricante. A lista cresce conforme os códigos mais
        buscados que ainda faltam.
      </p>
      <SearchBox />
      {types.map((t) => (
        <section key={t}>
          <h2>{TYPE_LABEL[t]}</h2>
          <CodeGrid codes={codes.filter((c) => c.type_hint === t)} />
        </section>
      ))}
    </>
  );
}
