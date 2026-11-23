"use client";
import { SITE } from "@/lib/site";
import { track } from "@/lib/track";

function mlUrl(part: string) {
  const base = `https://lista.mercadolivre.com.br/${encodeURIComponent(part.toLowerCase())}-smd`;
  return SITE.affiliate.mercadolivre ? `${base}?${SITE.affiliate.mercadolivre}` : base;
}
function shopeeUrl(part: string) {
  const base = `https://shopee.com.br/search?keyword=${encodeURIComponent(part + " smd")}`;
  return SITE.affiliate.shopee ? `${base}&${SITE.affiliate.shopee}` : base;
}

export default function WhereToBuy({ code, parts }: { code: string; parts: string[] }) {
  const isAffiliate = Boolean(SITE.affiliate.mercadolivre || SITE.affiliate.shopee);
  const click = (store: string, part: string) => track({ tipo: "clique", codigo: code, loja: store, peca: part });
  return (
    <>
      <div className="table-wrap">
        <table>
          <thead>
            <tr><th>Peça</th><th>Mercado Livre</th><th>Shopee</th></tr>
          </thead>
          <tbody>
            {parts.map((p) => (
              <tr key={p}>
                <td className="mono">{p}</td>
                <td><a href={mlUrl(p)} rel="sponsored nofollow noopener" target="_blank" onClick={() => click("mercadolivre", p)}>Ver ofertas</a></td>
                <td><a href={shopeeUrl(p)} rel="sponsored nofollow noopener" target="_blank" onClick={() => click("shopee", p)}>Ver ofertas</a></td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <p className="small muted">
        {isAffiliate
          ? "Links de afiliado: se você comprar por eles, o site pode receber uma comissão, sem custo extra para você."
          : "Links para a busca de cada loja. Ainda não há loja parceira nem link de afiliado."}{" "}
        Confira código, encapsulamento e vendedor antes de comprar.
      </p>
    </>
  );
}
