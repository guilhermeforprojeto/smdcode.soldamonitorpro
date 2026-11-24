import type { Metadata } from "next";
import Link from "next/link";
import Crumbs from "@/components/Crumbs";
import { SITE } from "@/lib/site";

export const metadata: Metadata = {
  title: "Termos de uso",
  description: "Condições de uso do Código SMD BR: natureza informativa dos dados, links de lojas e afiliados, e responsabilidade.",
  alternates: { canonical: "/termos/" },
};

export default function Termos() {
  return (
    <>
      <Crumbs items={[{ name: "Termos de uso", path: "/termos/" }]} />
      <h1>Termos de uso</h1>
      <p>Última atualização: 23/11/2026.</p>

      <h2>1. O que é o serviço</h2>
      <p>
        O {SITE.name} é uma ferramenta gratuita de consulta: a partir da marcação impressa num componente SMD, mostra os
        componentes prováveis, substitutos e lojas onde procurar a peça. As calculadoras de resistor e capacitor decodificam
        códigos padronizados.
      </p>

      <h2>2. Natureza informativa</h2>
      <p>
        Os dados vêm de datasheets de fabricantes e distribuidores e são revisados (veja a{" "}
        <Link href="/sobre/">metodologia</Link>). Ainda assim, uma mesma marcação pode ser usada por peças diferentes, e
        erros acontecem. <b>Confirme sempre no datasheet e no circuito antes de substituir uma peça.</b> O uso das
        informações é de responsabilidade de quem faz o reparo; não respondemos por danos causados por uma troca feita
        sem essa conferência.
      </p>

      <h2>3. Lojas e links de afiliado</h2>
      <p>
        O bloco &quot;onde comprar&quot; leva a sites de terceiros (como Mercado Livre e Shopee). Preço, estoque, entrega e
        garantia são da loja. Alguns links podem ser de afiliado, e nesse caso o site pode receber uma comissão, sem custo
        extra para você. Os links de afiliado são identificados na página.
      </p>

      <h2>4. Uso permitido</h2>
      <p>
        Você pode consultar, compartilhar links e citar as páginas com indicação da fonte. Não é permitido copiar a base de
        dados em massa, por robô ou por raspagem, nem sobrecarregar o site com acessos automatizados.
      </p>

      <h2>5. Privacidade</h2>
      <p>
        O que coletamos e como pedir a exclusão está na <Link href="/privacidade/">política de privacidade</Link>.
      </p>

      <h2>6. Alterações e contato</h2>
      <p>
        Estes termos podem mudar; a data no topo mostra a última versão.
        {SITE.contactEmail ? (
          <> Dúvidas ou correções: <a href={`mailto:${SITE.contactEmail}`}>{SITE.contactEmail}</a>.</>
        ) : null}
      </p>
    </>
  );
}
