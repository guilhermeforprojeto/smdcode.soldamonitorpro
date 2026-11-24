import type { Metadata, Viewport } from "next";
import Link from "next/link";
import { Inter } from "next/font/google";
import "./globals.css";
import { SITE } from "@/lib/site";
import JsonLd from "@/components/JsonLd";
import Analytics from "@/components/Analytics";
import ReportDialog from "@/components/ReportDialog";
import { IconAuto, IconLock, IconMessage, IconMoon, IconSun, LogoMark } from "@/components/Icons";
import IconCamera from "@/components/IconCamera";

// Identidade visual da Arbeltec: Inter com pesos fortes nos títulos.
const inter = Inter({ subsets: ["latin"], display: "swap", variable: "--font-inter" });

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
    { media: "(prefers-color-scheme: dark)", color: "#0b1220" },
  ],
};

export default function RootLayout({ children }: { children: React.ReactNode }) {
  return (
    // data-theme e data-tema-atual são definidos pelo /tema.js antes da pintura.
    <html lang="pt-BR" className={inter.variable} suppressHydrationWarning>
      <head>
        {/* eslint-disable-next-line @next/next/no-sync-scripts */}
        <script src="/tema.js" />
      </head>
      <body>
        <a className="skip" href="#conteudo">Pular para o conteúdo</a>
        <header className="top">
          <div className="wrap top-row">
            <Link href="/" className="logo" aria-label={`${SITE.name}, página inicial`}>
              <LogoMark />
              <span className="logo-text">
                <span className="logo-name">Código <b>SMD</b> BR</span>
                <span className="logo-tag">Identificador de componentes</span>
              </span>
            </Link>
            <nav className="nav" aria-label="Principal">
              <Link href="/codigo-smd/">Códigos</Link>
              <Link href="/calculadora-resistor-smd/">Resistor</Link>
              <Link href="/calculadora-capacitor-smd/">Capacitor</Link>
              <Link href="/pro/">Pro</Link>
            </nav>
            <div className="top-actions">
              <button type="button" className="icon-btn" data-tema-alternar aria-label="Alternar tema claro ou escuro" title="Tema claro ou escuro">
                <IconSun className="i-sun" size={20} />
                <IconMoon className="i-moon" size={20} />
              </button>
              <Link href="/identificar/" className="btn btn-sm top-cta"><IconCamera /> <span>Identificar<span className="hide-sm"> pela foto</span></span></Link>
            </div>
          </div>
        </header>
        <main className="wrap" id="conteudo">{children}</main>
        <footer className="foot">
          <div className="wrap">
            <div className="foot-grid">
              <div className="foot-brand">
                <Link href="/" className="logo">
                  <LogoMark />
                  <span className="logo-text">
                    <span className="logo-name">Código <b>SMD</b> BR</span>
                    <span className="logo-tag">Identificador de componentes</span>
                  </span>
                </Link>
                <p>{SITE.description}</p>
                {SITE.contactEmail && (
                  <p><a href={`mailto:${SITE.contactEmail}`}>{SITE.contactEmail}</a></p>
                )}
                <div className="theme-pick" role="group" aria-label="Tema do site">
                  <button type="button" data-tema="claro" suppressHydrationWarning><IconSun size={16} /> Claro</button>
                  <button type="button" data-tema="escuro" suppressHydrationWarning><IconMoon size={16} /> Escuro</button>
                  <button type="button" data-tema="auto" suppressHydrationWarning><IconAuto size={16} /> Automático</button>
                </div>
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
                  <li><a href="/admin/" rel="nofollow" className="foot-admin"><IconLock /> Área restrita</a></li>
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
          {/* Botão flutuante de melhorias (fase de teste com quem já usa outros sites de código SMD).
              Fica dentro do rodapé para aparecer também nas páginas montadas pelo servidor. */}
          <a href="/reportar/?tipo=melhoria" className="fab" data-reportar data-reportar-tipo="melhoria">
            <IconMessage size={20} />
            <span>O que melhorar?</span>
          </a>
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
