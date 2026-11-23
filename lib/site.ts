export const SITE = {
  name: "Código SMD BR",
  url: "https://smdcode.soldamonitorpro.com.br",
  description:
    "Descubra qual componente é pela marcação SMD: transistor, diodo ou regulador, com substituto e onde comprar no Brasil.",
  // Preencher quando os programas de afiliado forem aprovados (ver docs/ARQUITETURA.md).
  affiliate: {
    mercadolivre: process.env.NEXT_PUBLIC_ML_AFFILIATE ?? "",
    shopee: process.env.NEXT_PUBLIC_SHOPEE_AFFILIATE ?? "",
  },
};

export const abs = (path: string) => SITE.url + path;
