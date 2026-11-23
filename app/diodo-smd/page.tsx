import type { Metadata } from "next";
import { getCodes } from "@/lib/data";
import CodeGrid from "@/components/CodeGrid";
import Crumbs from "@/components/Crumbs";
import SearchBox from "@/components/SearchBox";

export const metadata: Metadata = {
  title: "Diodos SMD: identifique pela marcação",
  description: "Identifique diodos SMD pela marcação (M7, SS34, T4…): retificador, Schottky ou de sinal, com substituto e onde comprar.",
  alternates: { canonical: "/diodo-smd/" },
};

export default function Hub() {
  const codes = getCodes().filter((c) => c.type_hint === "diodo");
  return (
    <>
      <Crumbs items={[{ name: "Diodos SMD", path: "/diodo-smd/" }]} />
      <h1>Diodos SMD: como identificar pela marcação</h1>
      <p className="lead">Diodos SMD aparecem como retificadores (M7, que substitui o 1N4007), Schottky (SS14, SS34) e de sinal (T4). O encapsulamento ajuda muito: SMA/SMB são os retangulares maiores, SOD-123 e SOD-323 os pequenos. A faixa pintada marca o catodo.</p>
      <SearchBox />
      <h2>Códigos de diodos SMD</h2>
      <CodeGrid codes={codes} />
    </>
  );
}
