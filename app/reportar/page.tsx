import type { Metadata } from "next";
import Crumbs from "@/components/Crumbs";
import ReportPage from "./ReportPage";

export const metadata: Metadata = {
  title: "Reportar um problema",
  description: "Achou um erro numa página ou algo que não funciona? Conte o que aconteceu e, se quiser, envie um print da tela.",
  alternates: { canonical: "/reportar/" },
  robots: { index: false, follow: true },
};

export default function Reportar() {
  return (
    <>
      <Crumbs items={[{ name: "Reportar um problema", path: "/reportar/" }]} />
      <h1>Reportar um problema</h1>
      <p className="lead">
        Viu uma informação errada, uma peça que não bate ou algo que não funciona? Conte aqui. Cada reporte é lido e,
        quando for erro de dado, a página é conferida de novo no datasheet.
      </p>
      <div className="card report-card">
        <ReportPage />
      </div>
    </>
  );
}
