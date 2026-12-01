import type { Metadata } from "next";
import Crumbs from "@/components/Crumbs";
import { SITE } from "@/lib/site";

export const metadata: Metadata = {
  title: "Política de privacidade",
  description: "Quais dados o ConsultCIBR coleta, por quê e como pedir a exclusão (LGPD).",
  alternates: { canonical: "/privacidade/" },
};

export default function Privacidade() {
  return (
    <>
      <Crumbs items={[{ name: "Privacidade", path: "/privacidade/" }]} />
      <h1>Política de privacidade</h1>
      <p>Última atualização: 24/11/2026.</p>
      <h2>O que coletamos</h2>
      <ul>
        <li><b>Buscas:</b> o código digitado, já normalizado, e quantos resultados houve. Não guardamos IP, nome nem qualquer identificador. Serve para descobrir quais códigos faltam na base.</li>
        <li><b>Páginas visitadas:</b> qual página foi aberta, o site de onde você veio (só o domínio, ex.: google.com), se é celular, tablet ou computador, e se foi a primeira página da visita. Não guardamos IP, navegador nem identificador, e não seguimos você entre visitas. Serve para saber quais páginas são úteis.</li>
        <li><b>Identificação pela foto:</b> primeiro o site tenta ler a marcação no seu próprio aparelho, sem enviar a foto. Quando não consegue ler com segurança, a foto e o texto que você envia são analisados por inteligência artificial (Anthropic, empresa que fornece o modelo Claude), que os processa só para responder e não os usa para treinar modelos. Guardamos o resultado (código lido e peça identificada), sem identificar você. <b>A foto só fica guardada se você marcar a autorização</b>, para melhorar a identificação; sem ela, a foto é descartada depois da análise. Para pedir a exclusão de uma foto autorizada, escreva para o contato abaixo.</li>
        <li><b>Cliques em "onde comprar":</b> qual loja e qual peça foram clicadas, sem identificar quem clicou.</li>
        <li><b>Reportar um problema:</b> o que você escreveu, a página em que estava, o tamanho da tela e o tipo de aparelho (celular, tablet ou computador). Não guardamos IP nem dados do navegador. <b>O print só fica guardado se você marcar a autorização</b>, e é apagado em até 90 dias. O e-mail é opcional e serve só para responder a esse reporte. Para pedir a exclusão de um reporte, escreva para o contato abaixo.</li>
        <li><b>Lista de espera do Pro:</b> e-mail, perfil (técnico, loja ou hobby) e a data do seu consentimento.</li>
        <li><b>Aviso de busca sem resultado:</b> e-mail, o código que você buscou, a data do seu consentimento e, se você marcar, o aceite de receber novidades do ConsultCIBR. Usamos o e-mail para avisar quando o código entrar no site; as novidades só chegam se você marcar a caixa separada. Não guardamos IP.</li>
      </ul>
      <h2>Cookies</h2>
      <p>Este site não usa cookies. Para não contar a mesma visita duas vezes, guardamos uma marca temporária no seu navegador (sessionStorage), sem nenhum identificador, que some quando você fecha a aba. As lojas para onde os links levam têm as próprias políticas.</p>
      <h2>Seus direitos (LGPD)</h2>
      <p>
        Você pode pedir acesso, correção ou exclusão do seu e-mail a qualquer momento
        {SITE.contactEmail ? <>, por <a href={`mailto:${SITE.contactEmail}`}>{SITE.contactEmail}</a></> : <>, respondendo a qualquer e-mail que enviarmos</>}. O e-mail da lista de espera é
        usado só para avisar sobre o lançamento do Pro e não é compartilhado com terceiros.
      </p>
    </>
  );
}
