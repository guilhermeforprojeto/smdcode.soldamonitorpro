import type { Metadata } from "next";
import Crumbs from "@/components/Crumbs";
import { SITE } from "@/lib/site";

export const metadata: Metadata = {
  title: "Política de privacidade",
  description: "Quais dados o Código SMD BR coleta, por quê e como pedir a exclusão (LGPD).",
  alternates: { canonical: "/privacidade/" },
};

export default function Privacidade() {
  return (
    <>
      <Crumbs items={[{ name: "Privacidade", path: "/privacidade/" }]} />
      <h1>Política de privacidade</h1>
      <p>Última atualização: 23/11/2026.</p>
      <h2>O que coletamos</h2>
      <ul>
        <li><b>Buscas:</b> o código digitado, já normalizado, e quantos resultados houve. Não guardamos IP, nome nem qualquer identificador. Serve para descobrir quais códigos faltam na base.</li>
        <li><b>Cliques em "onde comprar":</b> qual loja e qual peça foram clicadas, sem identificar quem clicou.</li>
        <li><b>Lista de espera do Pro:</b> e-mail, perfil (técnico, loja ou hobby) e a data do seu consentimento.</li>
      </ul>
      <h2>Cookies</h2>
      <p>Este site não usa cookies próprios de rastreamento. As lojas para onde os links levam têm as próprias políticas.</p>
      <h2>Seus direitos (LGPD)</h2>
      <p>
        Você pode pedir acesso, correção ou exclusão do seu e-mail a qualquer momento
        {SITE.contactEmail ? <>, por <a href={`mailto:${SITE.contactEmail}`}>{SITE.contactEmail}</a></> : <>, respondendo a qualquer e-mail que enviarmos</>}. O e-mail da lista de espera é
        usado só para avisar sobre o lançamento do Pro e não é compartilhado com terceiros.
      </p>
    </>
  );
}
