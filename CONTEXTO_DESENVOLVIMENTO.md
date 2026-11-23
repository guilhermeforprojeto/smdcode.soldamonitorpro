# Contexto de desenvolvimento · Buscador de códigos SMD para o Brasil

> **Como usar este arquivo.** Copie para a raiz do repositório novo (como `CONTEXT.md` ou dentro do `CLAUDE.md`) e use como base para qualquer decisão de produto, SEO, dados ou código, seja web ou app.
> Origem: validação de mercado das Fases 1 e 2, feita em 21 e 22/11/2026 (pasta `validacoes/smdcode` do saas-venture-lab).
> Legenda: **[medido]** = dado coletado em fonte real · **[estimado]** = conta ou projeção · **[hipótese]** = ainda precisa ser provado.

---

## 1. Situação atual (ler antes de tudo)

| Item | Estado |
|---|---|
| Veredito da validação | **PIVOTAR**: existe demanda, mas no ângulo "código → peça → onde comprar", não como um clone do smdcode.net |
| Gate 1 (demanda) | Volume e CPC medidos. **KD e DR do Top 10 não foram medidos** (nenhum MCP de SEO estava ativo) |
| Gate 2 (brechas) | Fraquezas do concorrente mapeadas. Cunha orgânica e monetização ainda são **hipóteses** |
| Gate 3 (engenharia reversa + PRD) | **Não iniciado.** Precisa de GO explícito |
| Gate 4 (MVP) | Bloqueado até o GO do Gate 3 |

**Regra:** pelo `CLAUDE.md` do saas-venture-lab, nenhum código de aplicação é escrito antes do GO. Este documento é a base de partida, não a autorização.

**Pendências antes do GO**
1. Medir KD e DR do Top 10 dos 10 termos principais (DataForSEO, Ahrefs ou SE Ranking).
2. Decidir a fonte da base de dados de componentes (ver §8). É o maior risco técnico e jurídico do projeto.
3. Rodar a engenharia reversa funcional do smdcode.net (skill `res` + Playwright), extraindo só lógica e fluxos.

---

## 2. O produto em uma frase

Um site em português onde o técnico digita a marcação impressa no componente SMD (ex.: `J3Y`, `M7`, `1AM`) e descobre **qual peça é, qual o substituto e onde comprar no Brasil**. Ambiguidades são resolvidas por encapsulamento, número de pinos e tipo de aparelho.

**Por que isso, e não um clone:** quem busca um código quer, na maioria, **comprar a peça**. A SERP brasileira é dominada por lojas pequenas e marketplaces, e não existe nenhum buscador de códigos em português. **[medido · SERP google.com.br, 22/11/2026]**

### Público
- **Primário:** técnico de assistência (eletrodomésticos, TV, placas de fonte, celular). Está com a placa aberta na bancada e precisa da resposta rápido, muitas vezes pelo celular.
- **Secundário:** estudante e hobbista de eletrônica, que usa as calculadoras e o conteúdo educativo.
- **Pagante potencial [hipótese]:** assistências técnicas (plano Pro) e lojas de componentes (destaque pago).

---

## 3. Demanda medida (Google Ads Keyword Planner · Brasil · nov/2025 a out/2026)

**Agregados [medido]**
- 500 ideias somam 17.010 buscas/mês.
- 386 buscas por código ou part number somam 10.330/mês, com 245 códigos únicos. **56 códigos têm 50 ou mais buscas/mês.**
- O cluster de marcação curta (269 buscas como "transistor j3y" e "diodo smd m7") soma **~7.030 buscas/mês**.
- CPC ponderado nas buscas por código: **R$ 1,41** (lance de topo, maior valor). Fica abaixo do critério de R$ 3.
- Termos genéricos têm **volume zero**: "consultar codigo smd", "tabela de codigos smd", "identificar componente smd", "codigo de componente smd".

**Top 10 termos [medido]**

| Termo | Buscas/mês | CPC topo | Conc. Ads | Intenção | Quem ranqueia |
|---|---|---|---|---|---|
| diodo smd | 720 | R$ 2,49 | Alta | compra + identificação | Mercado Livre, Shopee, lojas BR |
| smd code | 480 | — | Baixa | ferramenta | s-manuals, smdcode.net, apps |
| transistor smd | 480 | R$ 1,38 | Alta | compra + identificação | lojas BR, Mercado Livre |
| componente smd | 260 | R$ 4,82 | Média | compra | — |
| calculadora de resistor smd | 260 | R$ 0,41 | Baixa | ferramenta grátis | Digi-Key, apps, blogs |
| codigo resistor smd | 260 | — | Baixa | ferramenta grátis | Digi-Key, blogs, eletroproj |
| diodo smd m7 (cluster m7: 830) | 170 | R$ 1,35 | Alta | identificação + substituto | lojas BR, Mercado Livre |
| mark code smd | 140 | — | Baixa | ferramenta | buscadores estrangeiros |
| transistor 1am smd (cluster: 260) | 140 | R$ 1,13 | Alta | identificação + substituto | alltransistors, lojas BR |
| transistor j3y (cluster: 340) | 110 | R$ 0,69 | Alta | identificação + substituto | acheicomponentes, Reddit, ML |

**Códigos mais buscados (volume do cluster) [medido]:** m7 830 · j3y 340 · 1am 260 · 2ty 250 · ss14 230 · ss34 220 · a7 220 · ss24 210 · 2l 200 · y1 170 · 2a 160 · t4 150 · lnk306 140 · g1 120 · bc817 120

Dados brutos: `raw/kp-volume-39.csv`, `raw/kp-ideias-agregado.json`, `raw/serp-br.csv`, `data.json`.

---

## 4. Concorrência

**smdcode.net (referência) [medido · navegação 21/11/2026]**
- Busca por código em `/tra?q=A7`, **sem página indexável por código**. Componentes em `/linh-kien/{part}` e datasheet em `/datasheet/{part}`.
- Endereços em vietnamita, idiomas VI e EN, nenhum conteúdo em português.
- Tem busca por foto, biblioteca de encapsulamentos, app instalável e login sem benefício declarado.
- Nenhuma monetização visível.

**Outros que aparecem:** s-manuals.com, alltransistors.com, smd.yooneed.one, sos.sk, alldatasheet; lojas BR (acheicomponentes, edfcomponentes, goldnews, fornell, casadoresistor, mamute); Mercado Livre e Shopee.

**Fraquezas exploráveis**
1. **Zero português.** O smdcode não aparece nas buscas por código no Brasil.
2. **Código ambíguo sem solução.** "1A" pode ser BC846 ou MMBT3904, e falta filtrar por encapsulamento, pinos e aparelho. Essa dor aparece em fóruns (Clube do Hardware, EEVblog).
3. **Para no datasheet.** Não indica substituto nem quem vende no Brasil.

---

## 5. Escopo do MVP (proposta para o PRD da Fase 3)

Ordem de construção, de fora para dentro (da aquisição orgânica para o produto pago):

| # | Entrega | Por quê | Status |
|---|---|---|---|
| 1 | **Página por código** `/codigo-smd/{codigo}`, começando pelos ~56 com 50+ buscas | É onde está o volume medido | núcleo |
| 2 | **Busca** com normalização de código e lista de candidatos | Core loop | núcleo |
| 3 | **Calculadora de resistor SMD** (3 dígitos, 4 dígitos, EIA-96) e de capacitor | ~740 buscas/mês somadas, Top 10 fraco | cunha orgânica |
| 4 | **Bloco "onde comprar"** com links de afiliado (Mercado Livre, Shopee, lojas) | Monetiza a intenção de compra | monetização [hipótese] |
| 5 | **Desambiguador** por encapsulamento, pinos e aparelho | Diferencial contra o smdcode | diferencial [hipótese] |
| 6 | **Lista de espera Pro** com preço em R$ via Pix | Mede disposição de pagar antes de construir | validação |
| 7 | **Registro de buscas sem resultado** | Mostra quais códigos faltam na base | operação |

**Fora do MVP:** busca por foto com IA, histórico de placas, app nativo, conta de usuário com benefícios, painel para lojas, outros idiomas.

### Página de código: conteúdo obrigatório
Para não ser "página rasa", que o Google rebaixa, cada página precisa ter:
- A marcação e as variações de escrita (ex.: `J3Y`, `j3y`, `J3 Y`).
- Uma tabela de **candidatos**: part number, fabricante, tipo, encapsulamento, pinagem e especificações-chave.
- Uma orientação para **desambiguar** ("se for SOT-23 com 3 pinos numa fonte chaveada, é provavelmente…").
- **Substitutos** equivalentes e cuidados na troca.
- **Onde comprar**, com preço e data de atualização.
- O datasheet, com link para o PDF oficial do fabricante.
- Um FAQ curto, que também gera o JSON-LD.
- Links para códigos relacionados (mesmo encapsulamento, mesma família).

---

## 6. Arquitetura de URLs e SEO

| URL | Tipo | Termo-alvo | Indexar |
|---|---|---|---|
| `/` | home + busca | smd code, código smd | sim |
| `/codigo-smd/{codigo}` | programática | "transistor j3y", "diodo smd m7", "smd a7" | sim |
| `/componente/{part-number}` | programática | "bc817 smd", "ss34", "lnk306" | sim |
| `/encapsulamento/{nome}` | hub | "sot-23", "sod-123" | sim |
| `/diodo-smd`, `/transistor-smd` | hub por tipo | diodo smd (720), transistor smd (480) | sim |
| `/calculadora-resistor-smd` | ferramenta | calculadora de resistor smd, codigo resistor smd | sim |
| `/calculadora-capacitor-smd` | ferramenta | código capacitor smd | sim |
| `/aparelho/{categoria}` | hub de desambiguação | "componente smd placa geladeira" [hipótese] | sim |
| `/alternativa-smdcode` | comparação | alternativa ao smdcode | sim |
| `/buscar?q=` | resultado de busca | — | **noindex** |
| `/pro` | lista de espera | — | sim |

**Requisitos técnicos obrigatórios**
- Páginas públicas renderizadas no servidor ou geradas estaticamente (SSR/SSG), com revalidação incremental quando preço ou base mudarem.
- URLs em minúsculas, sem acento, código normalizado (`/codigo-smd/j3y`). As variações redirecionam com 301 para a forma canônica.
- `<title>` e `<meta description>` únicos por página, além de OpenGraph e `canonical`.
- `sitemap.xml` dinâmico, dividido por tipo (códigos, componentes, hubs), e `robots.txt`.
- JSON-LD: `SoftwareApplication` nas calculadoras, `FAQPage` nas páginas de código, `Product` só quando houver oferta real, `BreadcrumbList` em todas.
- Core Web Vitals no verde, priorizando o celular: imagens WebP/AVIF e nenhum script bloqueante. Afiliado e analytics carregam depois.
- Search Console e Bing Webmaster Tools configurados no primeiro dia.
- **Nunca publicar página de código sem candidato verificado.** Melhor 56 páginas boas do que 2.000 vazias.

### Expectativa de tráfego orgânico [estimado]
| Período | Visitas/mês |
|---|---|
| Semanas 1–4 | 0–50 (indexação) |
| Meses 2–3 | 50–300 |
| Meses 4–6 | 500–2.000 |
| Meses 7–12 | 3.000–8.000 |
| Depois de 12 meses | teto do nicho; crescer exige espanhol ou um catálogo maior |

**Critério para continuar:** no mês 6, pelo menos 500 visitas/mês. **Abaixo de 200 visitas/mês no mês 6, rever o ângulo** antes de investir mais.

---

## 7. Modelo de dados (rascunho para o `DATA_MODEL.md`)

```
manufacturer      (id, name, slug, site)
package           (id, name, slug, pins, aliases[])                 -- SOT-23, SOD-123, SOT-223…
component         (id, part_number, slug, manufacturer_id, type,     -- diodo, transistor, regulador…
                   package_id, description_pt, specs jsonb,          -- Vce, Ic, Vf, If, potência…
                   datasheet_url, verified_at)
marking_code      (id, code_raw, code_norm, slug, search_volume,     -- code_norm = maiúsculo, sem espaço
                   page_status: draft|published|noindex)
code_mapping      (id, marking_code_id, component_id, package_id,    -- N:N, é o coração da base
                   manufacturer_id, confidence: alta|media|baixa,
                   source, source_ref, notes_pt, verified_by, verified_at)
substitute        (component_id, substitute_id, compatibility: direta|com_ressalva, notes_pt)
device_context    (id, category, slug, name_pt)                       -- geladeira, lavadora, TV, fonte ATX
mapping_context   (code_mapping_id, device_context_id, notes_pt)      -- base do desambiguador
store             (id, name, slug, url, affiliate_program, is_partner)
offer             (id, component_id, store_id, url, affiliate_url,
                   price_brl, in_stock, checked_at)
search_log        (id, query_raw, query_norm, results_count,          -- sem IP nem dado pessoal (LGPD)
                   device_hint, created_at)
waitlist          (id, email, profile: tecnico|loja|hobby,
                   consent_at, source_page, created_at)
outbound_click    (id, offer_id, page, created_at)                    -- mede o afiliado
```

**Regras de negócio**
- **Normalização do código:** maiúsculas, sem espaços nem hífen. Considerar confusões comuns de leitura (`O`/`0`, `I`/`1`, `S`/`5`, `Z`/`2`) e sugerir alternativas quando não houver resultado.
- **Marcação com código de data:** letras extras depois do código, como `A7W` ou `J3Yp`, devem cair no código base com aviso.
- **Um código leva a N componentes.** Ordenar os candidatos por `confidence` e, depois, pela popularidade (cliques e buscas).
- **Oferta com `checked_at` acima de 7 dias** some da página ou ganha o aviso "preço pode ter mudado".
- **`search_log` com zero resultado** alimenta a fila de curadoria. É assim que a base cresce na ordem certa.

---

## 8. Fonte da base de componentes (maior risco)

**Proibido:** copiar a base, os textos ou as imagens do smdcode.net, s-manuals, alltransistors ou qualquer outro concorrente. Além do risco jurídico, o conteúdo duplicado não ranqueia.

**Caminhos permitidos [hipótese: escolher na Fase 3]**
1. **Datasheets oficiais dos fabricantes** (onsemi, Nexperia, Diodes Inc., Vishay, ST, Infineon), que trazem a tabela de marking codes. Fonte primária, citável e com link para o PDF oficial.
2. **APIs de distribuidores** (Digi-Key, Mouser, LCSC) para especificações e encapsulamento. Verificar os termos de uso de cada uma antes.
3. **Curadoria própria**, começando pelos 56 códigos com mais volume. Cada mapeamento guarda `source` e `source_ref`.
4. **Contribuição de técnicos** [hipótese, depois do MVP], com moderação: "achei este código nesta placa".

Estimativa de esforço [estimado]: 56 códigos × cerca de 3 candidatos, com fonte verificada, dá algo como 2 a 4 dias de curadoria. Fazer isso antes de escrever código.

---

## 9. Monetização [hipóteses a validar]

| Fonte | Como | Como validar |
|---|---|---|
| Afiliado de peças | Links para Mercado Livre, Shopee e lojas parceiras | Cliques no "onde comprar" ÷ visitas: **≥ 15% é bom, < 5% é fraco** |
| Plano Pro (assistências) | Leitura por foto com IA, histórico de placas, lista de compras; em R$ via Pix | Inscrições na lista ÷ visitas: **≥ 3% é bom, < 1% é fraco** |
| Destaque para lojas | Loja paga para aparecer primeiro no "onde comprar" do código | Conversa com 5 lojas que já ranqueiam (acheicomponentes, edf, goldnews…) |
| AdSense | Complemento | Receita por visita estimada entre R$ 0,20 e R$ 1,00 com afiliado **[estimado]** |

**Teste pago (depois do GO, com páginas no ar):** Google Ads, rede de pesquisa, correspondência exata nos 15 códigos principais, **R$ 400 em 3 semanas**, o que dá pelo menos 280 cliques. O objetivo é comprar informação, não crescer. Custo por inscrição no Pro: **≤ R$ 30 é bom, > R$ 80 é fraco.** Meta e Instagram não servem aqui: a necessidade aparece na busca, com a placa aberta.

---

## 10. Diferenciais para o Brasil
- Tudo em português, com termos de bancada ("transistor queimado na placa da lavadora").
- Preço em R$, Pix e boleto via Asaas ou Mercado Pago, e emissão de NF-e no plano Pro.
- Lojas brasileiras no "onde comprar", com prazo e frete quando houver.
- LGPD: `search_log` sem dado pessoal, consentimento explícito na lista de espera, política de privacidade e de cookies.
- Feito primeiro para o celular, porque o técnico consulta com a placa na mão.

---

## 11. Stack recomendada (recomendação, não decisão)

| Camada | Escolha | Por quê |
|---|---|---|
| Web | **Next.js (App Router) com SSG + ISR**, TypeScript | SEO programático com milhares de páginas estáticas revalidáveis |
| Dados | **PostgreSQL** (Supabase ou Neon) | Relações N:N do modelo e `jsonb` para especificações |
| Busca | Postgres `pg_trgm` + tabela de normalização | Dá conta do volume do MVP sem serviço extra |
| Auth e pagamentos (Pro) | Supabase Auth + Asaas ou Mercado Pago (Pix) | Só depois que a lista de espera validar |
| Hospedagem | Vercel ou Cloudflare Pages | CDN e ISR nativos |
| App | **PWA** primeiro, instalável e com cache offline dos códigos mais buscados | Evita o custo de um app nativo antes da tração; nativo só com o Pro validado |
| Analytics | Plausible ou GA4 + Search Console | Cliques de afiliado e inscrições como eventos |
| E-mail | SMTP do cPanel (`mail.labs.systembee.com.br`, porta 465) já testado | Reaproveita a conta usada no painel de validação |

---

## 12. Guardrails
- Extrair do concorrente só **lógica, arquitetura de informação e fluxos**. Nada de código, texto, imagem, logo ou base de dados.
- Toda informação técnica precisa de fonte (`source_ref`). Na dúvida, mostrar a confiança como "baixa".
- Aviso de responsabilidade nas páginas de código: confirmar no datasheet antes de substituir uma peça.
- Links de afiliado identificados como tal.
- Fora do ar, sem exceção: páginas sem candidato verificado, conteúdo gerado em massa sem revisão e textos reescritos de concorrentes.

---

## 13. Métricas de acompanhamento

| Quando | Meta |
|---|---|
| Mês 1 | 80% das páginas publicadas indexadas |
| Mês 3 | Impressões crescendo toda semana; 10 ou mais códigos na primeira página |
| Mês 6 | 500 visitas/mês; CTR de afiliado ≥ 15%; conversão na lista Pro ≥ 3% |
| Mês 6 (corte) | Abaixo de 200 visitas/mês: rever o ângulo |
| Mês 12 | 3.000 ou mais visitas/mês e receita por visita medida com dado real |

---

## 14. Próximos passos
1. Medir KD e DR (Gate 1 completo) e reavaliar o veredito.
2. Receber o **GO** para a Fase 3.
3. Fase 3: engenharia reversa funcional do smdcode.net, gerando `PRD.md`, `DATA_MODEL.md` (a partir do §7) e `SEO_ARCHITECTURE.md` (a partir do §6).
4. Curar os 56 códigos principais com fonte (§8), antes de qualquer tela.
5. Fase 4: calculadora de resistor + páginas de código + "onde comprar" + lista Pro, no ar juntas.
6. Rodar o teste pago de R$ 400 e decidir entre Pro, afiliado ou parar.
