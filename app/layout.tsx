import type { Metadata, Viewport } from "next";
import Link from "next/link";
import "./globals.css";
import { SITE } from "@/lib/site";
import JsonLd from "@/components/JsonLd";
import Analytics from "@/components/Analytics";
import ReportDialog from "@/components/ReportDialog";

export const metadata: Metadata = {
  metadataBase: new URL(SITE.url),
  title: { default: `${SITE.name}: descubra o componente pela marcação`, template: `%s | ${SITE.name}` },
  description: SITE.description,
  openGraph: { siteName: SITE.name, locale: "pt_BR", type: "website" },
  robots: { index: true, follow: true },
};

export const viewport: Viewport = {
  width: "device-width",
  initialScale: 1,
  themeColor: [
    { media: "(prefers-color-scheme: light)", color: "#ffffff" },
    { media: "(prefers-color-scheme: dark)", color: "#161d27" },
  ],
};

export default function RootLayout({ children }: { children: React.ReactNode }) {
  return (
    <html lang="pt-BR">
      <body>
        <header className="top">
          <div className="wrap">
            <Link href="/" className="logo">Código <span>SMD</span> BR</Link>
            <nav className="nav" aria-label="Principal">
              <Link href="/identificar/">Identificar</Link>
              <Link href="/codigo-smd/">Códigos</Link>
              <Link href="/calculadora-resistor-smd/">Resistor</Link>
              <Link href="/calculadora-capacitor-smd/">Capacitor</Link>
              <Link href="/pro/">Pro</Link>
            </nav>
          </div>
        </header>
        <main className="wrap">{children}</main>
        <footer className="foot">
          <div className="wrap">
            <div className="foot-grid">
              <div className="foot-brand">
                <Link href="/" className="logo">Código <span>SMD</span> BR</Link>
                <p>{SITE.description}</p>
                {SITE.contactEmail && (
                  <p><a href={`mailto:${SITE.contactEmail}`}>{SITE.contactEmail}</a></p>
                )}
              </div>
              <nav aria-label="Ferramentas">
                <h2>Ferramentas</h2>
                <ul>
                  <li><Link href="/identificar/">Identificar pela foto</Link></li>
                  <li><Link href="/codigo-smd/">Buscar código SMD</Link></li>
                  <li><Link href="/calculadora-resistor-smd/">Calculadora de resistor</Link></li>
                  <li><Link href="/calculadora-capacitor-smd/">Calculadora de capacitor</Link></li>
                  <li><Link href="/pro/">Plano Pro</Link></li>
                </ul>
              </nav>
              <nav aria-label="Componentes">
                <h2>Componentes</h2>
                <ul>
                  <li><Link href="/diodo-smd/">Diodos SMD</Link></li>
                  <li><Link href="/transistor-smd/">Transistores SMD</Link></li>
                  <li><Link href="/codigo-smd/m7/">Diodo M7</Link></li>
                  <li><Link href="/codigo-smd/j3y/">Transistor J3Y</Link></li>
                </ul>
              </nav>
              <nav aria-label="Institucional">
                <h2>Institucional</h2>
                <ul>
                  <li><Link href="/sobre/">Sobre e metodologia</Link></li>
                  <li><Link href="/privacidade/">Política de privacidade</Link></li>
                  <li><Link href="/termos/">Termos de uso</Link></li>
                  <li><a href="/reportar/" data-reportar>Reportar um problema</a></li>
                  {SITE.contactEmail && <li><a href={`mailto:${SITE.contactEmail}`}>Fale conosco</a></li>}
                </ul>
              </nav>
            </div>
            <p className="foot-note">
              As informações vêm de datasheets de fabricantes e são revisadas, mas podem conter erros. Confirme sempre no
              datasheet antes de substituir uma peça. Links para lojas podem ser de afiliado.{" "}
              <a href="/reportar/" data-reportar>Achou um erro? Reporte aqui.</a>
            </p>
            <div className="foot-credits">
              <p>© {new Date().getFullYear()} {SITE.name}. Todos os direitos reservados.</p>
              <p>
                Ferramenta desenvolvida por{" "}
                <a href={SITE.credits.devBy.url} target="_blank" rel="noopener">{SITE.credits.devBy.name}</a>
                {" · "}Conheça o{" "}
                <a href={SITE.credits.partner.url} target="_blank" rel="noopener">{SITE.credits.partner.name}</a>
                {" · "}Site feito por{" "}
                <a href={SITE.credits.siteBy.url} target="_blank" rel="noopener">{SITE.credits.siteBy.name}</a>
                {" · "}Hospedado por{" "}
                <a href={SITE.credits.host.url} target="_blank" rel="noopener">{SITE.credits.host.name}</a>
                {" ("}<a href={SITE.credits.host.hosting} target="_blank" rel="noopener">hospedagem de sites</a>{")"}
              </p>
            </div>
          </div>
        </footer>
        <ReportDialog />
        <Analytics />
        <JsonLd
          data={{
            "@context": "https://schema.org",
            "@type": "Organization",
            name: SITE.name,
            url: SITE.url,
          }}
        />
      </body>
    </html>
  );
}
