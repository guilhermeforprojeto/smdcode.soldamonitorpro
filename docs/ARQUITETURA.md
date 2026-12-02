# Arquitetura

## Visão geral

```
data/codigos/*.json  ──►  next build (output: "export")  ──►  out/  ──FTPS──►  cPanel (Apache + PHP)
   curadoria               SSG de todas as páginas            HTML estático       smdcode.soldamonitorpro.com.br
                                                              + public/api/*.php  └ api/ → SQLite
```

- **Sem Node no servidor.** O cPanel serve arquivos estáticos; o único código de servidor é PHP em `api/`.
- **Revalidação = novo build + deploy.** Não há ISR: mudou um JSON de código, rode `npm run build && npm run deploy`.
- **Next.js 16 (App Router), TypeScript, CSS puro** (`app/globals.css`, tema claro/escuro via `prefers-color-scheme`).

## Estrutura de pastas

| Caminho | O que é |
|---|---|
| `app/` | Páginas (App Router). Cada pasta = uma URL com barra final (`trailingSlash: true`). |
| `app/codigo-smd/[codigo]/` | Página programática por código. `generateStaticParams` lê só os publicados. |
| `app/buscar/` | Busca client-side (`noindex`). Recebe o índice enxuto no HTML. |
| `components/` | SearchBox, WhereToBuy (onde comprar), Calculator, Crumbs (trilha + JSON-LD), CodeGrid, JsonLd. |
| `lib/data.ts` | Lê `data/codigos/*.json` no build; filtra `status: "published"` com candidato de confiança alta. |
| `lib/normalize.ts` | Normalização do código (maiúsculas, sem espaço/hífen), confusões de leitura, prefixos (código de data). |
| `lib/search.ts` | Ordem de resultados: exato > part number > sem código de data > troca de leitura. |
| `lib/calc.ts` | Decodificação de resistor (3/4 dígitos, EIA-96, R, M) e capacitor (pF, letra de tensão de tântalo). |
| `lib/site.ts` | URL canônica, nome, IDs de afiliado (`NEXT_PUBLIC_ML_AFFILIATE`, `NEXT_PUBLIC_SHOPEE_AFFILIATE`). |
| `lib/ocr.ts`, `scripts/ocr-assets.mjs` | Leitura grátis da marcação no navegador (Tesseract.js). O script copia worker, núcleo WASM (LSTM) e o modelo `eng` best_int para `public/ocr/<versão>/` e o QR do painel para `public/admin/qrcode.js` (gerados, fora do git) e roda antes do build. |
| `public/tema.js` | Tema claro/escuro/automático (localStorage `smd_tema`), carregado no `<head>` do site e das páginas do `api/pagina.php`. |
| `public/api/` | PHP: `espera.php`, `evento.php`, `relatorio.php`; `_db.php` cria o SQLite. |
| `public/admin/` | Painel de gestão em PHP (login por senha). Ver [PAINEL.md](PAINEL.md). |
| `public/api/identificar.php`, `_ia.php` | Identificação por foto/texto com IA (Claude + busca de datasheet). Ver [IA.md](IA.md). |
| `server/` | `composer.json` do SDK PHP da Anthropic; `server/vendor` vai para `out/api/vendor` no build. |
| `app/identificar/`, `components/Identifier.tsx`, `lib/enhance.ts` | Tela de identificação e tratamento da foto no navegador. |
| `scripts/check-data.mjs` | Valida os JSON (roda antes do build e falha se houver página publicada sem fonte). |
| `scripts/postbuild.mjs` | Gera `out/.htaccess` (HTTPS, 404, cache, cabeçalhos, 301 das variações de código) e copia os segmentos de prefetch do Next com nome achatado (`__next.pro.__PAGE__.txt`), que o export grava em pastas. |
| `scripts/deploy.mjs` | Envia `out/` por FTPS. |
| `data/codigos/` | Base curada, um JSON por código. Formato em [data/CURADORIA.md](../data/CURADORIA.md). |

## URLs

| URL | Indexa | Origem |
|---|---|---|
| `/` | sim | `app/page.tsx` |
| `/codigo-smd/` e `/codigo-smd/{codigo}/` | sim | índice e páginas programáticas |
| `/diodo-smd/`, `/transistor-smd/` | sim | hubs por tipo |
| `/calculadora-resistor-smd/`, `/calculadora-capacitor-smd/` | sim | ferramentas |
| `/pro/`, `/sobre/`, `/privacidade/`, `/termos/` | sim | lista de espera, E-E-A-T, LGPD, termos de uso |
| `/buscar/?q=` | **não** | resultados de busca |
| `/sitemap.xml`, `/robots.txt` | — | gerados no build |

Variações como `/codigo-smd/J3Y`, `/codigo-smd/j3-y` e `/codigo-smd/j3y` (sem barra) recebem **301** para `/codigo-smd/j3y/` via `.htaccess`.

## Busca nos datasheets (`/m/`)

A busca (`/buscar/?q=`) junta duas fontes: as páginas revisadas (`data/codigos/`, índice embutido no build) e os pares "marcação → peça" extraídos dos PDFs oficiais (consolidados em `data/marcacoes-alta/`, versionados; o cache por PDF fica em `data/marcacoes/`, fora do git; ver data/CURADORIA.md).

- `scripts/marcacoes-consolidar.mjs` roda antes do índice: junta o cache `data/marcacoes/*.json` (um arquivo por PDF, ~35 mil, **não versionado**) em `data/marcacoes-alta/<fabricante>.json` (versionado, só confiança alta, um par por linha; fabricante grande é dividido pela 1ª letra da peça, ex.: `texas-instruments-t.json`). Sem cache (clone novo), não faz nada e o build usa o consolidado.
- `scripts/marcacoes-indice.mjs` lê `data/marcacoes-alta/`, roda no fim do `npm run build` e grava `out/m/<2 primeiras letras>.json` (por marcação), `out/m/p-<2 letras>.json` (por nome da peça) e `out/m/_partes.json` (lista das partes, para o navegador não pedir arquivo que não existe). Só entram pares de confiança alta; variantes de pedido da TI (rolo, tubo, G4/E4) viram uma linha.
- Registro: `{ m, p, f, k, u, g, t? }` = marcação, peça, fabricante, encapsulamento, URL do PDF, página; `t: "d"` = datasheet pelo nome da peça (sem marcação, de `data/datasheets.json`).
- Cada registro entra pela marcação, pelo nome e pelo nome sem prefixo do fabricante (UA78L05 → 78L05). Arquivo acima de ~150 KB é dividido pela 3ª letra (`p-LM` → `p-LM2`…); `_partes.json` diz quais existem. Datasheet de série (MC7800, UA78L00) responde por 7805, 7812, 78L05.
- Nome de peça (BC547) não passa pela regra de código de data (cortar letras do fim dava resultado errado).
- `lib/marcacoes.ts` baixa só as partes que a busca precisa (cada uma ≤ ~110 KB) e ordena: marcação exata, marcação com uma letra a mais (A48 → A48A), nome da peça, sem código de data e trocas de leitura. O link abre o PDF do fabricante na página (`#page=N`).
- Não indexa: são dados de busca, não páginas. Página de código (`/codigo-smd/`) continua exigindo revisão.

## SEO / GEO / AEO na página de código
- `<title>` e `description` únicos; `canonical` absoluto; OpenGraph.
- Resposta direta de 40–60 palavras no topo (`summary_pt`, marcada `data-speakable`).
- Headings em forma de pergunta ("Qual o substituto do J3Y?").
- Tabela de candidatos em HTML real; vira cartões no celular (`.stack`).
- Fonte de cada candidato (datasheet) listada na página; data de revisão visível.
- JSON-LD: `BreadcrumbList`, `FAQPage`, `WebPage` com `speakable` e `dateModified`. `Organization` e `WebSite` (com `SearchAction`) no layout.

## API (PHP 8.1+, PDO SQLite)

| Endpoint | Método | Corpo | Grava |
|---|---|---|---|
| `/api/espera.php` | POST JSON | `email, perfil, consentimento, origem` (+ honeypot `site`) | `waitlist` |
| `/api/evento.php` | POST JSON | `{tipo:"busca", q, resultados}`, `{tipo:"clique", codigo, loja, peca}` ou `{tipo:"visita", pagina, origem, utm, aparelho, nova}` | `search_log`, `outbound_click`, `pageview` |
| `/api/identificar.php?status=1` | GET | — | — (diz se a IA está ativa; o site só oferece a IA quando está) |
| `/api/evento.php` `tipo: ocr` | POST JSON | `lida, confirmada, achou, ms` | `ocr_log` (acerto da leitura grátis; sem foto, sem IP) |
| `/api/reporte.php` | POST JSON | `tipo, mensagem, pagina, tela, aparelho, email?, print?` (base64) `, autoriza_print` (+ honeypot `site`); máx. 30 por hora no site | `reporte` (+ print em `data/reportes/AAAA-MM/`, só com autorização, apagado em 90 dias) |
| `/api/datasheet.php?q=PEÇA` | GET | — | `datasheet_busca` (30 dias se achou, 7 se não), `fila_coleta`, `robots_cache`. Peça fora da base: testa em paralelo os endereços previsíveis da TI, onsemi, Infineon e AOS (lê só 1 KB, respeita robots.txt), tira sufixos de rolo/encapsulamento (LM358DR → lm358). Máx. 150 buscas novas por hora |
| `/api/relatorio.php?token=…&tipo=buscas\|espera\|cliques\|visitas\|paginas\|origens` | GET | — | CSV (`;`, UTF-8 BOM) |

- Nenhuma tabela guarda IP, user-agent ou cookie (LGPD).
- SQLite com `busy_timeout` de 5 s antes de qualquer comando. Depois de um `fetch()` de uma linha, feche o cursor (`closeCursor()`) antes de escrever na mesma conexão: com a leitura aberta, a escrita falha na hora com "database is locked" quando outra requisição escreveu (aconteceu com a busca + registro da busca, 25/11/2026).
- **Busca sem resultado:** a tela de busca chama `/api/datasheet.php` quando o texto parece nome de peça (4 a 24 letras e números, com número). Achando, mostra "Datasheet oficial de X" com o link do PDF do fabricante (o site encaminha; não guarda cópia). Uma consulta concluída registra a peça na `fila_coleta`, que o painel local da coleta baixa (`/admin/?api=fila`) e lê antes do catálogo. Uma falha nos fabricantes retorna `503` e pode ser tentada novamente. O aviso por e-mail é separado e fica condicionado à publicação de uma página para um código de até 8 caracteres.
- `config.php` (fora do git) define `admin_token` e, opcionalmente, `data_dir` fora do `public_html`.
- `api/data/` e os arquivos internos têm acesso negado por `.htaccess`.

## Conteúdo automático
Páginas de código criadas no servidor (fila → IA com busca em datasheets → conferência no PDF → publicação), servidas por `api/pagina.php` via `.htaccess` quando não há página estática; busca (`api/codigos.php`) e sitemap (`/sitemap-codigos.xml`) incluem essas páginas. Detalhes em [CONTEUDO.md](CONTEUDO.md).

## Analytics (próprio, sem cookie)
Não usamos GA4 nem serviço de terceiros: sem cookie, sem IP e sem banner de consentimento.
- `components/Analytics.tsx` (no layout) envia `{tipo:"visita"}` a cada página, inclusive nas navegações internas (`usePathname`).
- **Visita** = 1ª página da aba (marca `smd_v` no `sessionStorage`, sem identificador). Página vista = cada linha de `pageview`.
- `origem` é só o domínio do referrer externo (ex.: `google.com`); `utm` é o `utm_source`. Os dois só são enviados na entrada.
- `aparelho` vem da largura da janela: < 768 px celular, < 1100 px tablet, senão desktop.
- Robôs (user-agent com bot, crawl, spider, headless etc.) são descartados no PHP; o user-agent não é gravado.
- Não conta em `localhost` nem quando `localStorage.smd_ignorar = "1"` (para a equipe não contar as próprias visitas).
- Tráfego de busca do Google (impressões, posição) continua no Search Console; este analytics mede o que acontece no site.

## Afiliados
O bloco "onde comprar" gera links de busca no Mercado Livre e na Shopee, com `rel="sponsored nofollow"`. Quando os programas forem aprovados, defina `NEXT_PUBLIC_ML_AFFILIATE` / `NEXT_PUBLIC_SHOPEE_AFFILIATE` (query string a anexar) no build; o aviso na página muda para "links de afiliado" automaticamente. Não há preço na v1 (evita manter `offer.price_brl` atualizado).

## Testes
- `npm test`: casos das calculadoras e da normalização (`scripts/test-calc.mts`).
- `npm run check`: validação dos dados.
- Para testar o build sem a base real: `SMD_DATA_DIR=/caminho/fixture npm run build`.
- Servidor local com PHP: `cd out && php -S 127.0.0.1:8765`.

## Formato de `data/codigos/{slug}.json`

| Campo | Regra |
|---|---|
| `code`, `slug` | Código como impresso; slug minúsculo sem espaço (igual ao nome do arquivo). |
| `variants` | Formas de escrita que redirecionam (301) para a página. Não incluir abreviações que levem a outra peça. |
| `status` | `published` só com pelo menos um candidato `confidence: "alta"` (o build falha caso contrário). `draft` não gera página. |
| `type_hint` | `transistor`, `diodo`, `regulador`, `ci` ou `outro` (define o hub e o texto). |
| `summary_pt` | Resposta direta de 40–60 palavras (snippet / IA). Também vira a meta description. |
| `seo_title` | Opcional. Usar quando o título automático passar de ~60 caracteres. |
| `candidates[]` | `part_number`, `manufacturer`, `type`, `package`, `pins`, `pinout`, `specs`, `confidence`, `source`, `source_ref` (URL), `source_note`, `datasheet_url`, `notes_pt`. |
| `disambiguation_pt` | Como diferenciar na bancada (encapsulamento, pinos, circuito). |
| `substitutes[]` | `part_number`, `compatibility` (`direta`/`com_ressalva`), `notes_pt` e `source_ref` opcional (URL do datasheet em que os números foram conferidos; não aparece na página). Máx. 3. |
| `faq[]` | 3 perguntas em linguagem natural; geram o `FAQPage`. |
| `related[]` | Slugs de outros códigos (só os publicados viram link). |
| `verified_at`, `verified_by` | Data e responsável da última revisão (aparece na página). |

Para incluir um código: crie o JSON, rode `npm run check`, depois `npm run build && npm run deploy`. Priorize os códigos que aparecem com `sem_resultado` no relatório `/api/relatorio.php?tipo=buscas`.
