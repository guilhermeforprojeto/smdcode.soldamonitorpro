# ConsultCIBR · Andamento para retomada em 02/12/2026

**Comece pela busca sem resultado.** A fila está gravando pedidos. O primeiro ajuste é fazer a tela mostrar o que aconteceu de verdade e só confirmar um aviso por e-mail quando existir um processo que possa entregá-lo. A auditoria e o build estão concluídos. As quatro correções descritas abaixo seguem abertas.

## Primeiros passos depois do `/clear`

1. Confirme a raiz do ConsultCIBR com `git rev-parse --show-toplevel`. Confira `git status --short --branch` e `git log -6 --oneline --decorate`. O site é `https://consultcibr.arbeltec.com.br`. O domínio que dá nome à pasta é o endereço antigo.
2. Para começar a correção da tela, abra [SearchResults.tsx](../app/buscar/SearchResults.tsx), [AvisoBusca.tsx](../components/AvisoBusca.tsx) e [avisar.php](../public/api/avisar.php). Reproduza um acerto, uma ausência e uma falha temporária com banco e respostas de teste locais. A seção seguinte indica o resultado esperado.
3. Use este arquivo como registro versionado. O checkpoint em `.codex-dev-memory/checkpoint.md` é local. As referências de produto e operação estão em [CLAUDE.md](../CLAUDE.md), [contexto de desenvolvimento](../CONTEXTO_DESENVOLVIMENTO.md), [arquitetura](ARQUITETURA.md), [painel](PAINEL.md), [conteúdo automático](CONTEUDO.md) e [deploy](DEPLOY.md).

## Fila de trabalho, em ordem

| Ordem | Mudança pendente e arquivos | Critério de conclusão |
| --- | --- | --- |
| 1 | Mostrar o estado real da consulta. Em `SearchResults.tsx`, erro HTTP, limite temporário e falha de rede terminam como ausência de PDF. Em `AvisoBusca.tsx`, `Procurando` alterna frases a cada 2,6 s e continua aparecendo até no resultado vazio. | Testar índice em carregamento, consulta ao fabricante, PDF encontrado, consulta concluída sem PDF, limite e falha de conexão. Encerrar o indicador quando terminar. Uma mensagem sobre criação de página exige confirmação do servidor. Conferir em 390 e 1440 px no navegador. |
| 2 | Alinhar aviso por e-mail e fila. `avisar.php` pode salvar o e-mail para termos de até 24 caracteres. `ct_enfileirar` aceita até 8 para aviso. A tela trata qualquer HTTP de sucesso como promessa de envio e ignora `fila`. | Testar marcação curta e nome longo. Relacionar cada aviso confirmado a uma publicação ou descoberta de PDF que consiga dispará-lo. Se o fluxo não atender aquele termo, informar isso no formulário. Verificar consentimento, repetição do pedido e envio único com transporte de e-mail de teste. |
| 3 | Proteger o trabalho pago. O filtro de robôs de `public/api/evento.php` é aplicado às visitas. A pauta de busca em `public/api/_conteudo.php` considera duas ocorrências sem resultado em 90 dias e aceita termos alfanuméricos curtos. Hoje ocorrências repetidas podem vir da mesma origem. | Exigir evidência de componente ou demanda independente antes de iniciar geração paga. Testar repetições, termos comuns e marcações reais, inclusive as de duas ou três letras de CIs, diodos e transistores. Preservar busca gratuita, limites de gasto e a política de privacidade. |
| 4 | Fechar o ciclo de coleta e medir a resposta final. `SearchResults.tsx` registra o total antes da consulta aos fabricantes. `scripts/coleta-painel.mjs` sincroniza os pedidos com URL. | Acompanhar uma peça nova do pedido ao PDF, à extração e à consulta no índice publicado. Separar nas métricas acerto imediato, acerto no fabricante, ausência e erro temporário. Conferir se o coletor está ativo e o destino de publicação antes de retomar. |

## Evidências da auditoria de 01/12/2026

Dados de produção obtidos por leitura dos relatórios administrativos `buscas`, `fila` e `conteudo`, do sitemap dinâmico e das partes JSON públicas. A auditoria não enviou pedidos, formulários nem e-mails em produção.

| O que foi medido | Resultado e alcance |
| --- | --- |
| Buscas nos 7 dias anteriores à auditoria | 243 eventos, 116 termos distintos, 111 eventos com zero resultado na base inicial. O número 111 não mede quantas pessoas ficaram sem resposta após a consulta aos fabricantes. A autoria humana ou automática desses eventos não foi determinada. |
| Fila do site | 21 termos, 16 com URL de PDF e 5 sem URL. As 16 URLs também foram encontradas no índice público por nome de peça. Essa coincidência confirma disponibilidade dos PDFs. A ordem em que cada PDF chegou à base não foi rastreada. |
| Páginas geradas no sitemap | 17 páginas. A origem registrada era lote para 10, demanda previamente cadastrada para 6 e aviso para 1. A página `1G` estava publicada e verificada com origem aviso. Nenhuma das 17 tinha origem registrada como busca comum. RS1M e SS310 constavam no sitemap. Havia execuções recentes de geração e verificação no servidor. |
| Teste local independente | Em SQLite isolado, dois eventos de busca sem resultado por `Q8K` retornaram HTTP 204. Ao alimentar a fila, apareceu uma pauta de origem `busca`, prioridade 2. Um nome de peça longo com resposta negativa em cache gravou o pedido de coleta e o aviso, mas não criou pauta para esse aviso. Não houve geração paga nem envio real de e-mail nesse teste. |
| Experiência e coleta local | O JavaScript entregue em produção continha a rotação de mensagens e a frase sobre ausência de datasheet. Duas tentativas de conectar ao Chrome pelo MCP expiraram. A inspeção visual ficou pendente. A porta local 8790 recusou conexão na medição de 01/12. Isso é independente do cron de conteúdo no cPanel. |

### Como os dois fluxos alimentam a base

- **Datasheet pelo nome da peça.** Quando a busca local termina vazia e o termo normalizado tem de 4 a 24 caracteres alfanuméricos com pelo menos um dígito, a tela chama `public/api/datasheet.php`. Esse GET pode consultar fabricantes e gravar em SQLite. A resposta é guardada em `datasheet_busca` por 30 dias em caso de acerto ou 7 dias em caso de ausência. O pedido entra em `fila_coleta` com contador. A coleta local importa pedidos com PDF, extrai marcações e o build gera os arquivos em `out/m/`.
- **Página de código.** `public/api/evento.php` grava a busca em `search_log`. A rotina `ct_alimentar_fila` pode promovê-la a `pauta`. Para origem busca, o limite atual é 6 caracteres. Pedidos de aviso têm prioridade própria. O cron do cPanel gera, verifica a fonte e publica conforme janela, orçamento e configuração. A publicação de uma página pode disparar o aviso correspondente em `ct_avisar_interessados`.
- **Proteções existentes.** A consulta de datasheet tem teto global de 150 consultas novas por hora. O formulário de aviso tem campo-armadilha, consentimento e teto global de 120 pedidos por hora. São controles distintos da qualificação de demanda antes do gasto com IA.

## Código entregue e verificações já executadas

| Commit | Conteúdo |
| --- | --- |
| `f9b9c77` | Retirou o cache por PDF do Git. O consolidado por fabricante passou a alimentar o índice com desempate estável. |
| `39b2571` | Adicionou a passagem de bastão inicial. |
| `77b1fa9` | Incorporou os dados da coleta que alimentam os 102.823 datasheets por nome. |
| `1b3e6f3` | Adicionou `?api=pauta_adicionar` e elevou o teto do gerador para 48 páginas por dia. |
| `3fe71f5` | Adicionou [COMPLIANCE.md](../COMPLIANCE.md) conforme o texto fornecido e alinhou o formulário administrativo e o salvamento ao teto de 48. |

- Em 01/12 passaram `npm test`, `npm run build` e `php -l` em `public/admin/index.php` e `public/api/_conteudo.php`. O primeiro build compilou e encontrou `spawn EPERM` ao iniciar o TypeScript no sandbox. A execução completa autorizada em seguida passou.
- O build exportou 42 páginas estáticas. O consolidador leu 34.833 arquivos do cache, sem JSON inválido, e gerou 139.332 pares de confiança alta em 34 arquivos (~29 MB). O índice final continha 34.857 pares, 26.703 marcações distintas e 102.823 datasheets por nome. As 3.140 partes de dados abriram como JSON e coincidiram com o manifesto. A busca do site retornou 3 resultados para A48 e atingiu seu limite de exibição de 60 para BZX84. A contagem anterior de 539 se referia a registros, não ao número exibido.
- Falta testar em ambiente isolado o painel autenticado, o salvamento e a reabertura do ajuste 48, e a inclusão em lote de até 200 códigos. Também falta revisar por amostragem a qualidade e correspondência das fontes dos dados importados. O build confirmou a estrutura e o índice.
- `data/marcacoes/` é cache local ignorado. `scripts/marcacoes-consolidar.mjs` gera o consolidado versionado em `data/marcacoes-alta/`. Num clone sem cache, o build usa esse consolidado. Use `npm run check`, `npm test` e `npm run build` para validar mudanças. No Windows, `npm.cmd` é uma alternativa se o PowerShell bloquear o lançador `.ps1`.

## Publicação e recuperação

- O deploy do build validado nesta retomada continua pendente. O fechamento de 02/12 foi documental e local. Antes de escrever em produção, resolver a pendência registrada sobre o papel de `consultcibr.arbeltec.com.br` frente à trava de somente leitura dos ambientes de origem. A auditoria de 01/12 usou apenas relatórios e arquivos existentes.
- O destino documentado é a raiz do **novo** subdomínio no cPanel. O domínio antigo redireciona por 301. DNS, SSL, remetente, IndexNow e a mudança de endereço no Search Console já constam como concluídos em [DEPLOY.md](DEPLOY.md).
- Para o próximo deploy autorizado, conferir a pasta de destino, registrar a versão em produção e preparar uma cópia recuperável dos arquivos que serão substituídos, incluindo o bloco MultiPHP do `.htaccess`. O banco SQLite, as fotos e a configuração privada têm estado próprio. Registrar recuperação específica se a intervenção os alcançar. Depois do deploy verificar a busca, PDFs, sitemap e o redirecionamento antigo.
- Para desfazer a alteração de código e o documento de conformidade introduzidos juntos em 01/12, o ponto de reversão é `git revert 3fe71f5`. Para desfazer somente este fechamento documental, localizar seu commit em `git log --oneline -- docs/HANDOFF.md` e reverter esse commit. Essas operações afetam o Git local. Uma recuperação do servidor exige a cópia da versão publicada.
- O [documento de conformidade](../COMPLIANCE.md) contém as cinco seções fornecidas para o SaaS contábil. A correspondência do texto foi conferida. A aplicabilidade jurídica e os controles implementados no ConsultCIBR ainda precisam de avaliação própria.

## Pendências posteriores e decisões do dono

- **Catálogo TI e onsemi.** O plano anterior abrangia 34.697 PDFs, com estimativa histórica de ~37 por minuto (~16 h). Último arquivo de cache registrado em 26/11 às 21h35. `npm run coleta` abre o painel em `http://127.0.0.1:8790`. O atalho do Windows usa `scripts/abrir-coleta.cmd` com o xpdf instalado junto ao Git. O painel chama a publicação automática ao concluir o catálogo ou ao encerrar após erros seguidos. Essa operação pode enviar e-mail. Considerar esses efeitos antes de iniciar um lote. Acompanhar o primeiro pedido até sua disponibilidade pública.
- **Outras fontes.** Avaliar a LCSC com filtro de semicondutores para famílias como TP4056, DW01, XC6206 e MT3608. A investigação anterior registrou 155 sitemaps. Confirmar cobertura e condições da fonte antes de importar. Mais fabricantes e confirmação cruzada estão em [CURADORIA.md](../data/CURADORIA.md). Avaliar deduplicação no consolidado preservando evidência e os resultados do índice.
- **Busca por foto.** O OCR gratuito com Tesseract foi entregue em `8fc7a95`. Reproduzir com foto real o relato nº 1 de 24/11, anterior à publicação do OCR. Só marcar o relato como resolvido depois de verificar o fluxo. O custo adicional de IA para foto continua como decisão do dono.
- **Diodes.** A documentação anterior registra restrição em `/assets/Datasheets/`. O dono ainda precisa decidir o tratamento dos cerca de 230 PDFs já extraídos.
- **Desempenho no Windows.** O histórico registrou 35.383 eventos de arquivo do Defender no cache, envolvendo 17.692 arquivos distintos, e picos de CPU. A medição de antes e depois ficou pendente com o dono. O caminho do diagnóstico histórico e os detalhes do trace podem ser consultados na revisão anterior deste arquivo (`git show 3fe71f5:docs/HANDOFF.md`).

Credenciais e arquivos de configuração locais permanecem fora do Git. As verificações visuais devem usar uma aba própria do Chrome em segundo plano, seguindo as instruções de navegador do projeto.
