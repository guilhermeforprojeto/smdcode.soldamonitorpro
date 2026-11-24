export const SITE = {
  name: "Código SMD BR",
  // Endereço temporário (fase de teste). Para o domínio próprio, defina NEXT_PUBLIC_SITE_URL no build.
  url: (process.env.NEXT_PUBLIC_SITE_URL ?? "https://smdcode.soldamonitorpro.com.br").replace(/\/$/, ""),
  // E-mail de contato do produto (encaminhador no cPanel; trocar junto com o domínio). Vazio = "canal em breve".
  contactEmail: process.env.NEXT_PUBLIC_CONTACT_EMAIL ?? "contato@smdcode.soldamonitorpro.com.br",
  description:
    "Descubra qual componente é pela marcação SMD: transistor, diodo ou regulador, com substituto e onde comprar no Brasil.",
  // Preencher quando os programas de afiliado forem aprovados (ver docs/ARQUITETURA.md).
  affiliate: {
    mercadolivre: process.env.NEXT_PUBLIC_ML_AFFILIATE ?? "",
    shopee: process.env.NEXT_PUBLIC_SHOPEE_AFFILIATE ?? "",
  },
  // Créditos do rodapé (pedido do dono em 23/11/2026). Só no rodapé: nunca em textos, JSON-LD ou e-mails.
  credits: {
    devBy: { name: "Arbeltec", url: "https://arbeltec.com.br/" },
    partner: { name: "Solda Monitor Pro", url: "https://soldamonitorpro.com.br/" },
    siteBy: { name: "ExpertLP", url: "https://expertlp.com.br/" },
    host: { name: "SystemBee", url: "https://systembee.com.br/", hosting: "https://systembee.com.br/hospedagem/" },
  },
};

export const abs = (path: string) => SITE.url + path;
