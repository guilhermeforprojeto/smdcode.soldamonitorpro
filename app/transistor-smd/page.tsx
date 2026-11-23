import type { Metadata } from "next";
import { getCodes } from "@/lib/data";
import CodeGrid from "@/components/CodeGrid";
import Crumbs from "@/components/Crumbs";
import SearchBox from "@/components/SearchBox";

export const metadata: Metadata = {
  title: "Transistores SMD: identifique pela marcação",
  description: "Identifique transistores SMD pela marcação (J3Y, 1AM, 2TY…): NPN ou PNP, pinagem, substituto e onde comprar no Brasil.",
  alternates: { canonical: "/transistor-smd/" },
};

export default function Hub() {
  const codes = getCodes().filter((c) => c.type_hint === "transistor");
  return (
    <>
      <Crumbs items={[{ name: "Transistores SMD", path: "/transistor-smd/" }]} />
      <h1>Transistores SMD: como identificar pela marcação</h1>
      <p className="lead">A maioria dos transistores SMD de uso geral vem em SOT-23, com 3 pinos. A marcação diz qual é a peça, mas a pinagem muda entre fabricantes. Antes de trocar, confirme no datasheet qual pino é base, emissor e coletor.</p>
      <SearchBox />
      <h2>Códigos de transistores SMD</h2>
      <CodeGrid codes={codes} />
    </>
  );
}
