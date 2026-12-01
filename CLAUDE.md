# ConsultCIBR

Buscador de códigos SMD em português: o técnico digita a marcação impressa (ex.: `J3Y`, `M7`) e descobre qual peça é, o substituto e onde comprar no Brasil.

**Visão do dono (24/11/2026):** o produto principal é identificar **qualquer componente eletrônico** (SMD, PTH, DIP, CI, IGBT…) pela foto. A IA melhora a imagem, lê a marcação e, quando não dá, pergunta o que falta ("qual é a inicial?"). Depois entrega o datasheet e explica o que a peça faz, onde é usada e a função de cada pino (ex.: "como funciona o 3845"). SMD é a porta de entrada, por ser o caso mais difícil. Decisões: grátis sem limite na fase de teste (com teto de gasto mensal); foto guardada só com consentimento; nome **ConsultCIBR** desde 25/11/2026 (antes "Código SMD BR"); a palavra-chave "Código SMD X" continua nos títulos das páginas de código, porque é o que as pessoas buscam.

- **Contexto de produto, SEO e dados:** [CONTEXTO_DESENVOLVIMENTO.md](CONTEXTO_DESENVOLVIMENTO.md). Leia antes de decidir qualquer coisa.
- **Onde parou / o que falta (passagem de bastão, 01/12/2026):** [docs/HANDOFF.md](docs/HANDOFF.md). Comece por aqui se está retomando o trabalho.
- **Arquitetura e operação:** [docs/ARQUITETURA.md](docs/ARQUITETURA.md) · **Painel:** [docs/PAINEL.md](docs/PAINEL.md) · **IA (foto):** [docs/IA.md](docs/IA.md) · **Deploy:** [docs/DEPLOY.md](docs/DEPLOY.md) · **Dados/curadoria:** [data/CURADORIA.md](data/CURADORIA.md) · **Histórico:** [CHANGELOG.md](CHANGELOG.md)

## Status
- **GO dado pelo dono em 23/11/2026** para construir e publicar a v1 (o contexto ainda lista KD/DR como pendência do Gate 1).
- **Produto independente.** Não tem relação com o Solda Monitor Pro (outra empresa/produto). Nunca citar Solda Monitor Pro no site, nos textos, no JSON-LD nem em e-mails. **Única exceção** (pedido do dono, 23/11/2026): a linha de créditos do rodapé ("Conheça o Solda Monitor Pro", junto de Arbeltec, ExpertLP e SystemBee), configurada em `SITE.credits` (`lib/site.ts`).
- **Endereço (25/11/2026):** `https://consultcibr.arbeltec.com.br` (subdomínio da Arbeltec, no mesmo cPanel `cpanel.soldamonitorpro.com.br`, conta de 20 GB). O antigo `smdcode.soldamonitorpro.com.br` redireciona (301) para o novo desde 25/11/2026; não publicar mais na pasta dele (ver docs/DEPLOY.md). Nada no código pode depender desse domínio: use `SITE.url` (`NEXT_PUBLIC_SITE_URL`).
- Sem Node no servidor: o site é **export estático** + PHP mínimo em `public/api/`.

## Regras de trabalho
- **Commits pequenos e frequentes**, mensagem em português, a cada etapa concluída.
- **Documentar junto com o código:** toda mudança de arquitetura, dado ou deploy atualiza `docs/` e o `CHANGELOG.md` no mesmo commit.
- Nunca publicar página de código (`status: "published"`) sem candidato verificado em fonte primária (datasheet do fabricante ou distribuidor) com `source_ref`.
- Nunca copiar base, texto ou imagem de concorrentes (smdcode.net, s-manuals, alltransistors etc.). Só lógica e fluxos.
- LGPD: `search_log` sem IP nem dado pessoal; lista de espera com consentimento explícito.
- Links de afiliado sempre identificados como tal.
- Não commitar credenciais (`.env*`, `deploy.config.*` ficam no `.gitignore`).

## Regras de design (obrigatórias em qualquer mudança de interface)
- **Identidade visual (pedido do dono, 24/11/2026):** a da Arbeltec (arbeltec.com.br): azul `#2563EB`, marinho `#0B1220`, Inter, rótulo mono maiúsculo só no topo da página, faixa marinho no topo da home e no rodapé. Tema claro/escuro escolhido pela pessoa (`public/tema.js`, `data-theme` no `<html>`) ou automático.
Fontes: [claude-web-designer](https://github.com/guilhermeforprojeto/claude-web-designer) e [cantos-apple](https://github.com/guilhermeforprojeto/cantos-apple).
- **Fluxo:** construir → print com o Playwright em **390 px e 1440 px** → `impeccable detect --viewport 390x844` e `1440x900` nas páginas alteradas (com o build servido) → corrigir, no máximo 3 rodadas → entregar com os prints e as decisões.
- **Cantos (cantos-apple):** tokens em `app/globals.css`: `--radius` (16px, blocos), `--pad` (16px), `--radius-in` = `max(--radius − --pad, 4px)` para tudo **dentro** de um card, `--radius-ctl` (8px, como os botões da Arbeltec) para controles soltos. Pílulas continuam pílulas. `corner-shape: squircle` dentro de `@supports`. Nunca o mesmo raio dentro e fora.
- **Nunca:** barra colorida num lado só de caixa arredondada (use borda inteira + tinta), emoji ou caractere Unicode no lugar de ícone (ícones em SVG, traço 2px, ex.: `components/IconCamera.tsx`), gradiente roxo/azul, neon, glassmorphism, sombras gigantes, chips coloridos em tudo, texto de exemplo, animação sem motivo (respeitar `prefers-reduced-motion`).
- **Sempre:** contraste AA (placeholder inclusive), foco visível, área de toque ≥ 24 px (ideal 44), texto de leitura até ~75 caracteres por linha, títulos com `text-wrap: balance`, números de tabela em `tabular-nums`, textos em português do Brasil natural.

## Comandos
```
npm install
npm run dev        # desenvolvimento em http://localhost:3000
npm run build      # gera o site estático em out/
npm run check      # valida os JSON de data/codigos
```

## Skills do projeto
- `seo-geo-aeo` (em `.claude/skills/`): auditoria SEO/GEO/AEO de qualquer URL; relatórios em `docs/auditorias/`.
- `cantos-apple` (em `.agents/skills/`, versão travada em `skills-lock.json`): cantos concêntricos e contínuos na interface. Instalada com `npx skills add guilhermeforprojeto/cantos-apple`; num clone novo, `npx skills install` recria o atalho em `.claude/skills/`.
