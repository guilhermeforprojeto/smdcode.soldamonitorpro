# Conteúdo automático

O dono entra no painel (`/admin/` → **Conteúdo**) e as páginas de código SMD são criadas, conferidas no datasheet e publicadas sozinhas, conforme a agenda. Tudo roda no servidor do cPanel (PHP + SQLite + cron). Nada depende de GitHub nem de um novo build.

## Ciclo de uma página

1. **Fila (`pauta`).** As pautas entram sozinhas, por três caminhos:
   - semente com códigos que têm busca medida no Google (`CT_SEMENTE` em `api/_conteudo.php`, Keyword Planner da validação);
   - buscas sem resultado no site nos últimos 90 dias (`search_log`);
   - leituras curtas das identificações por foto.

   O painel também deixa pôr códigos na frente da fila. Código que já tem página (do build ou criada aqui) não entra.
2. **Agenda (`api/cron.php`).** O cron do cPanel roda a cada 5 minutos. Cada rodada gera **no máximo uma** página, e só quando:
   - a automação está ligada;
   - está dentro da janela de horário (padrão: 6 h às 22 h, Brasília);
   - a meta do dia não foi atingida (padrão: 3 páginas), com as páginas espaçadas ao longo da janela;
   - o gasto do mês está abaixo do limite.

   O botão "Criar a próxima agora" ignora a janela e o espaçamento. Uma trava (`flock`) impede duas rodadas ao mesmo tempo.
3. **Pesquisa e escrita.** Uma chamada ao Claude (`claude-opus-5-5`, pensamento adaptativo, esforço alto) usa `web_search` e `web_fetch` **restritos aos domínios de fabricantes e distribuidores** (`IA_DATASHEET_DOMAINS`) e entrega a página pela ferramenta estrita `salvar_pagina`, no mesmo formato de `data/codigos/*.json`. Sem PDF com a marcação, a resposta é `encontrado=false` e a pauta vira "sem fonte primária".
4. **Conferência no PDF (independente da escrita).**
   - O servidor baixa o PDF de cada `source_ref`. Ele só aceita https, domínio permitido (inclusive depois de redirecionamentos), um arquivo que comece com `%PDF` e até 20 MB.
   - Uma segunda chamada lê o PDF e cita o trecho e a página onde a marcação aparece.
   - O PHP confere mecanicamente que o trecho contém o código e a peça.

   Candidato não confirmado sai da página. Substituto sem `source_ref` https também sai.
5. **Publicação.** O PHP aplica as mesmas regras do `scripts/check-data.mjs`: pelo menos um candidato de confiança alta, `source_ref` em todos e resumo com conteúdo. Com tudo certo e o modo "publicar se a verificação passar", a página vai ao ar e o Bing é avisado (IndexNow). Caso contrário, fica como **rascunho** para revisão no painel (prévia, publicar, rejeitar).

## Onde a página aparece

- `/codigo-smd/{slug}/`: o `.htaccess` manda para `api/pagina.php` quando não existe página estática.
  - A marcação e o CSS são os mesmos da página do build (`api/_render.php`). O cabeçalho e o rodapé vêm de `api/data/casca.json`, extraído pelo `scripts/postbuild.mjs`.
  - A página traz JSON-LD (FAQPage, BreadcrumbList, WebPage com speakable), canonical, analytics e o clique em "onde comprar".
- Busca do site: quando a base do build não tem o código, `/buscar/` consulta `api/codigos.php?q=`.
- Sitemap: `/sitemap-codigos.xml` (`api/sitemap-codigos.php`), listado no `robots.txt`.

## Custos e limites

- `conteudo_limite_mensal_usd` em `api/config.php` (padrão US$ 40) é o limite só do conteúdo, para sobrar verba às identificações dos técnicos.
- O teto geral `ia_limite_mensal_usd` soma identificações e conteúdo (`ia_gasto_mes()` em `api/_ia.php`).
- Cada etapa fica registrada em `execucao` (custo, tempo, mensagem) e aparece no histórico do painel.

## Ativar (uma vez)

```
npm run build && npm run deploy   # publica o código
npm run ativar                     # grava a chave da IA (ia-chave.local.txt) e instala o cron no cPanel
```

`npm run cron:instalar` instala só o cron. Ele é idempotente: não duplica a linha.

## Tabelas (SQLite, `api/_db.php`)

- `pauta(code, origem, prioridade, status fila|gerando|rascunho|publicada|sem_fonte|falhou, tentativas, erro)`. Uma pauta que fica em "gerando" por mais de 30 min volta para a fila, e são até 3 tentativas.
- `pagina(slug, code, json, status publicada|rascunho|rejeitada, verificado, verificacao, custo_usd)`.
- `execucao(code, etapa gerar|verificar|indexnow, status, custo_usd, ms, msg)`.
- `ajuste(chave, valor)`: ativo, modo, por_dia, hora_inicio, hora_fim, gerar_agora, cron_ultimo.

## Teste local (sem gastar)

`ia_base_url` aponta para uma API simulada, e `ca_bundle` (só no Windows) indica a lista de certificados para baixar o PDF. Com o `out/` servido por `php -S`, `php api/cron.php` roda uma rodada. O IndexNow não é chamado quando `ia_base_url` está definido.

## Guardas

- `_conteudo.php` e `_render.php` respondem 404 na web e estão no deny do `api/.htaccess`.
- Na web, `cron.php` só responde ao painel, com o cabeçalho `X-Cron-Token`.
- Não se copia texto de concorrentes. O prompt proíbe smdcode, s-manuals, alltransistors e alldatasheet, e a busca já é limitada aos domínios permitidos.
- Para migrar uma página dinâmica para o build estático, copie o `json` da tabela `pagina` para `data/codigos/{slug}.json`. Daí em diante vale a página estática.
