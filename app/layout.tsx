import type { Metadata, Viewport } from "next";
import Link from "next/link";
import "./globals.css";
import { SITE } from "@/lib/site";
import JsonLd from "@/components/JsonLd";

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
            <p>
              <Link href="/sobre/">Sobre e metodologia</Link> · <Link href="/privacidade/">Privacidade</Link> ·{" "}
              <Link href="/diodo-smd/">Diodos SMD</Link> · <Link href="/transistor-smd/">Transistores SMD</Link>
            </p>
            <p>
              As informações vêm de datasheets de fabricantes e são revisadas, mas podem conter erros. Confirme sempre no
              datasheet antes de substituir uma peça.
            </p>
          </div>
        </footer>
        <JsonLd
          data={{
            "@context": "https://schema.org",
            "@type": "Organization",
            name: SITE.name,
            url: SITE.url,
            parentOrganization: { "@type": "Organization", name: "Solda Monitor Pro", url: "https://soldamonitorpro.com.br" },
          }}
        />
      </body>
    </html>
  );
}
