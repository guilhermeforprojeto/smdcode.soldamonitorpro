# ConsultCIBR · Andamento para retomada em 02/12/2026

## Homologação e publicação de 02/12/2026

A versão de código homologada é `221b9c7`. No Chrome aberto da tarefa, consultas desconhecidas como ZZQ10001 e ZZQ10004 inicialmente mostravam ADS1000 e CC1000 como PDFs da mesma série. A correção restringe essas associações aos documentos e modelos confirmados. O teste do índice completo passou em 19 casos, inclusive 7805, 78L05 e a marcação AA.

A exportação de 43 páginas passou no Chrome em 390 × 844 e 1440 × 900. Nas duas larguras foram verificados carregamento da base e do fabricante, PDF encontrado, ausência, HTTP 429, HTTP 503, perda de conexão e formulário com consentimento obrigatório e novidades desmarcadas. Os estados adversos usaram respostas controladas em servidor local. A regressão PHP/SQLite conferiu que o envio dirigido atende somente à inscrição escolhida e que a segunda chamada não reenvia.

A cópia pré-deploy está em `/home/soldamonitorproc/consultcibr-recuperacao-20261202170531` (permissão 0700). O arquivo de 13.924.037 bytes foi extraído em `ensaio`. Conferidos os arquivos essenciais e o SQLite de 606.208 bytes, sem WAL na cópia e com quick_check aprovado. O envio HTTPS do arquivo inteiro foi interrompido antes da extração. A página S4 ainda respondia 404 e o PHP do site ainda era o anterior. A recuperação de transferência dividiu o pacote em 33 partes privadas. A versão contém 9.326 entradas, incluindo as fichas e os artefatos gerados, com exclusão do config e dos dados privados.

A hospedagem conferiu cada parte e o SHA-256 integral `a39fccc3c7dcf107637f28f5bb3e67dcacd0f6b893d7d05c9785497f9bade14d`, depois confirmou a extração. Outros 15 hashes calculados no servidor conferiram os 13 arquivos PHP alterados e os dois JSON de suporte. O Chrome acessou a busca S4 no domínio público em ambas as larguras e abriu a ficha com três PDFs da Vishay. Passaram a comparação dos scripts da busca, PDF de A48 no fabricante, índice público ZCKS → ATL431AIDBZR na p. 22, sitemap, 301 com a consulta preservada, painel autenticado e status da IA. O IndexNow aceitou 36 URLs (HTTP 200).

A configuração ativa foi movida para a pasta irmã privada (0700, arquivo 0600). O PHP confirmou o caminho, o mesmo diretório externo para banco e fotos e a integridade do SQLite. O config anterior está na pasta de recuperação em `config-anterior.php`. O painel e o índice foram verificados de novo após a retirada do arquivo da área pública. Para recuperar a versão anterior, repor primeiro o config legado no diretório api, restaurar o código e o .htaccess do backup e guardar a configuração privada fora da raiz. Preservar o banco e as fotos em uso para não perder gravações posteriores. O pacote privado `pacote/release.tar.gz` permite recuperar a nova versão. Todos os crons temporários foram retirados. Os três agendamentos anteriores permaneceram idênticos.

O pedido de S4 para a caixa controlada foi reservado diretamente no banco antes do deploy, com novidades desmarcadas e sem acionar IA. Depois da publicação, a API de cadastro retornou o link da ficha existente. O emissor selecionou apenas aquela inscrição, recebeu aceite SMTP, gravou a notificação e, na segunda chamada, enviou zero mensagens. O cPanel registrou um único evento do remetente correto para o destinatário autorizado. Entrega local Dovecot com estado success às 14h25min09s de Brasília em 02/12. A leitura pessoal da mensagem não foi medida.

## Histórico da coordenação das 16 pendências antes da publicação

Quatro vagas simultâneas. A coordenação integrou as mudanças e assumiu ambiente, recuperação, inspeção no Chrome, revisão final e decisão de publicação. Três agentes dividiram busca/painel, segurança e dados/coleta. A segunda onda reaproveitou o agente de busca para OCR e produto. A base anterior à integração é `3aebd5c`. As nove modificações que já estavam na árvore foram revisadas junto com as alterações relacionadas.

| Pendência e papéis | Responsável | Evidência e condição de conclusão |
| --- | --- | --- |
| 1. Busca em 390 e 1440 px (02–03) | Coordenação | Componentes exercitados em respostas controladas, inclusive carregamento, PDF, ausência, HTTP 429, rede e formulário. O Chrome da sessão retornou 403 ao conectar e a tentativa seguinte expirou. Os dois tamanhos exigem inspeção visual. |
| 2. Qualificação da demanda (04–05) | Busca | O agendador reavalia a pauta antes do gasto. Repetição anônima exige prova documental da marcação, demanda medida independentemente ou aprovação editorial. Regressão com marcações de duas e três letras, sem custo de IA. |
| 3. Desfechos (06) | Busca | Base, fabricante, ausência e erro temporário persistidos em SQLite. Registros antigos ficam identificados como históricos. Conferido na API e nos relatórios locais. |
| 4. Catálogo e ciclo de coleta (07–10) | Dados | TI 21.968/21.968 e onsemi 12.729/12.729 processados, com 5 e 14 erros respectivamente. ATL431AIDBZR → ZCKS, SOT-23-3, página 22. PDF real, extração e índice locais. A publicação e o transporte de e-mail do teste foram simulados. Falta acompanhar um pedido novo até a versão publicada. |
| 5. Parâmetros do painel (11–12) | Busca | Servidor PHP e SQLite isolados, login e CSRF. Valor de 48 persistiu após reabrir. Lote de 201 incluiu 200. Teto diário também verificado na execução manual. |
| 6. Avisos longos (13) | Busca e coordenação | Inventário autenticado agregado por código, conservação dos registros e bloqueio de disparos indevidos, testados em fixture. No backup de produção restaurado em 02/12 havia zero registros com mais de oito caracteres. Nenhum aviso de produção foi alterado ou reenviado. |
| 7–8. Skills e revisão (14–16, 19) | Segurança e coordenação | Ambas instaladas e lidas. Controles locais, evidências e limites em docs/SEGURANCA.md. Para reversão, reverter o commit de código antes de qualquer mudança externa de localização da configuração. |
| 9. Configuração e armazenamento (17–18) | Segurança e coordenação | PHP e mutadores cPanel preparados para configuração privada. Em produção, config.php ainda está em api/ e aponta para smdcode-data, fora da raiz pública. Registrar renovação da chave Anthropic antes de 01/12/2027. A ativação da configuração privada exige preservar a cópia válida durante a transição. |
| 10. Conformidade (20) | Segurança | Controles confrontados com COMPLIANCE.md e evidências registradas em docs/SEGURANCA.md. A avaliação técnica é específica do produto. |
| 11. Publicação e recuperação (21–23) | Coordenação | DomainInfo confirmou a raiz do subdomínio novo. A trava de COMPLIANCE.md se aplica aos sistemas de origem analisados na clonagem. O pedido autoriza o destino próprio no cPanel e o domínio antigo serve exclusivamente o 301. Publicar após a verificação visual e testar o destinatário controlado. |
| 12–13. Amostra, cobertura e direitos (24–28) | Dados | Ver data/CURADORIA.md. Evidências por PDF e página, avaliação da LCSC, ampliação de J3Y e Y1, remoção de 122 pares falsos que usavam um encapsulamento como peça, preservação do candidato real AAE → 7WBD3306 e fonte de fotografia do LNK306. A ficha S4 segue o padrão existente para marcações ambíguas, com três candidatos Vishay. O consolidado histórico da Diodes já tem 899 registros de confiança alta com URL e página em 63 PDFs. A referência fotográfica do LNK306PN permanece atribuída ao relatório DER-226. |
| 14. Reporte nº 1 e OCR (29) | Busca | Painel confirma reporte aberto em celular. A listagem não indica anexo e a API do print devolveu 404. A reprodução exata exige a fotografia original. Na foto oficial DER-226, o Tesseract local acertou LNK306PN com confiança 85 quando o recorte isolou a inscrição. Na placa e em dois enquadramentos do corpo, os resultados foram rejeitados pelo índice. Os quatro ensaios estão em docs/IA.md. |
| 15. Desempenho (30) | Dados | Defender ativo. Em janelas próximas de 6,3 s, o processo do Defender acumulou 1,91 s de CPU no período de referência e 5,41 s durante 47.500 leituras. É uma observação da máquina, sem isolamento de outras cargas. Não foram criadas exclusões. |
| 16. Produto (31–32) | Busca | Filtros, editor, afiliados e Pro avaliados como propostas. Os 37 candidatos dos 24 códigos têm encapsulamento e pinos. Para filtrar, é preciso normalizar valores compostos e levar os campos ao índice. Falta uma fonte estruturada para aparelho. Para o editor, definir quem altera, revisa e publica. Afiliados dependem de parceria. Pro exibe R$ 19,90/mês como previsão, com lista de espera. Histórico de placas, lista de compras e pagamentos seguem como propostas. |

### Atualização da curadoria em 02/12

Seguir o formato já usado no catálogo quando a marcação tem múltiplas peças documentadas. S4 foi incluída com três candidatos e referência à página 1 de cada datasheet. A exportação local passou a ter 25 fichas de código e 43 páginas. Conferidos a busca por S4, o sitemap, os três PDFs na ficha e os links de volta a partir de SS14, SS24 e SS34. Aguardando a mesma homologação de produção da versão candidata. Para desfazer, reverter o commit da ficha S4 e regenerar a exportação.

### Recuperação e homologação

O cPanel extraiu o arquivo privado `/home/soldamonitorproc/consultcibr-recuperacao-20261202092247/antes.tar.gz` na subpasta `ensaio`. Foram conferidos a raiz do site, a pasta dos dados, o index.html, a configuração original, a API de aviso e o .htaccess com o MultiPHP. A raiz de recuperação tem permissão 0700. O arquivo compactado mede 13.442.284 bytes. O SQLite extraído mede 454.656 bytes e passou em PRAGMA quick_check. A verificação encontrou zero avisos longos e zero inscrições na lista Pro. O cron temporário foi removido e os outros três agendamentos permaneceram idênticos. Para voltar a versão do site, usar os arquivos da raiz restaurada do subdomínio e o .htaccess correspondente. Antes de restaurar dados ou configuração, preservar gravações posteriores ao backup. O rollback de código pode conviver com as tabelas auxiliares de métricas.

`node scripts/verificar-publicacao.mjs --referencia` passou antes do deploy para busca, PDF de A48 na KEC, sitemap e 301 com o termo preservado. Depois do deploy, usar `node scripts/verificar-publicacao.mjs` para comparar também os scripts da busca com a exportação local, conferir os dois tamanhos de tela e o aviso com um único destinatário controlado.

### Verificações da versão candidata

- Build integrado com 42 páginas, 34.813 pares marcação–peça, 102.816 datasheets por nome e 26.685 marcações.
- `npm test`, `npm run check`, `php scripts/test-seguranca.php`, `node scripts/test-busca-painel.mjs`, `node --test scripts/test-marcacoes-peca.mjs` e `node --test scripts/test-publicacao.mjs`. As integrações de coleta e de transporte de e-mail usaram serviços isolados. O teste de OCR usou a rotina e o índice locais.
- A revisão independente identificou o caminho FTP sem conferência do destino, o resultado vazio de extração e a possibilidade de empacotar anexos locais. O publicador agora exige API HTTPS, valida domínio, raiz e handler PHP, guarda o pacote fora da raiz pública e inclui em api/data a proteção .htaccess e os dois JSON gerados pelo build (base-codigos e casca), usados pelas páginas PHP. A correção dos links de autenticação usa origem HTTPS confiável. Em quatro servidores PHP com o mesmo SQLite e oito requisições concorrentes, a última vaga aceitou uma requisição e recusou sete em ambos os limites, de 30 reportes/h e 20 avisos/dia. O teste simulado confirmou a recusa de destino divergente, PHP antigo e resposta de extração vazia. `node scripts/deploy.mjs --conferir` confirmou a configuração real sem publicar.
- A versão em produção permanece anterior. Antes da ativação, repetir a checagem do Chrome em aba própria e o backup se tiver havido novas escritas. Usar uma caixa controlada para confirmar uma única entrega. A migração da configuração segue o procedimento em docs/SEGURANCA.md.

## Primeiros passos depois do `/clear`

1. Confirme a raiz do ConsultCIBR com `git rev-parse --show-toplevel`. Confira `git status --short --branch` e `git log -6 --oneline --decorate`. O site é `https://consultcibr.arbeltec.com.br`. O domínio que dá nome à pasta é o endereço antigo.
2. A busca, o aviso e a publicação já foram homologados. Para o reporte nº 1, o próximo insumo é a foto original do celular. Para uma nova alteração, partir do Git atual e repetir a validação correspondente.
3. Use este arquivo como registro versionado. O checkpoint em `.codex-dev-memory/checkpoint.md` é local. As referências de produto e operação estão em [CLAUDE.md](../CLAUDE.md), [contexto de desenvolvimento](../CONTEXTO_DESENVOLVIMENTO.md), [arquitetura](ARQUITETURA.md), [painel](PAINEL.md), [conteúdo automático](CONTEUDO.md) e [deploy](DEPLOY.md).

## Fila registrada antes da integração

| Ordem | Mudança pendente e arquivos | Critério de conclusão |
| --- | --- | --- |
| 1 | Estados reais da consulta implementados em `SearchResults.tsx`, `AvisoBusca.tsx`, `lib/marcacoes.ts` e na API de datasheets. | Carregamento da base, consulta ao fabricante, PDF, ausência, limite, falha de rede e falha de resposta verificados com dados controlados. Falta conferir em 390 e 1440 px no Chrome. |
| 2 | Aviso por e-mail vinculado a uma pauta ativa ou a uma página em revisão. Para nomes acima de 8 caracteres, a tela informa o limite e a API recusa o cadastro. Para uma página já publicada, a API devolve o link. | SQLite isolado confirmou consentimento, pedido curto, recusa de nome longo, duplicidade, automação pausada, publicação e envio único com transporte de teste. |
| 3 | Proteger o trabalho pago. O filtro de robôs de `public/api/evento.php` é aplicado às visitas. A pauta de busca em `public/api/_conteudo.php` considera duas ocorrências sem resultado em 90 dias e aceita termos alfanuméricos curtos. Hoje ocorrências repetidas podem vir da mesma origem. | Exigir evidência de componente ou demanda independente antes de iniciar geração paga. Testar repetições, termos comuns e marcações reais, inclusive as de duas ou três letras de CIs, diodos e transistores. Preservar busca gratuita, limites de gasto e a política de privacidade. |
| 4 | Fechar o ciclo de coleta e medir a resposta final. `SearchResults.tsx` registra o total antes da consulta aos fabricantes. `scripts/coleta-painel.mjs` sincroniza os pedidos com URL. | Acompanhar uma peça nova do pedido ao PDF, à extração e à consulta no índice publicado. Separar nas métricas acerto imediato, acerto no fabricante, ausência e erro temporário. Conferir se o coletor está ativo e o destino de publicação antes de retomar. |

## Histórico da primeira correção local de 02/12/2026

- O indicador termina com a consulta. Ausência confirmada e falha temporária têm mensagens próprias. A API retorna `503` quando as consultas aos fabricantes são inconclusivas e evita criar uma entrada negativa no cache nessa situação. As respostas negativas anteriores ainda seguem a expiração normal do cache.
- O aviso é condicionado à publicação da página do código. O cadastro grava aviso e pauta em uma transação e preserva a data de eventual envio anterior. O painel e o cron compartilham uma trava de envio. Avisos históricos para nomes longos exigem tratamento próprio.
- Passaram `npm test`, `npm run check`, TypeScript, lint dos quatro arquivos PHP e o build de 42 páginas. Os testes dos componentes usaram respostas controladas. A API real devolveu `503` diante de uma falha simulada na conexão com os fabricantes. No teste de publicação, dois processos concorreram pelo mesmo aviso e o transporte em arquivo registrou um único envio para aquele código. O Chrome expirou duas vezes durante a conexão, antes de abrir a aba. A validação visual segue pendente.
- A alteração está no workspace. Para revertê-la, use o diff desta retomada com base em `3aebd5c`, limitado aos arquivos de busca, de aviso, de datasheet e aos documentos de handoff e arquitetura. O ambiente de teste usou banco e correio isolados. O plano de recuperação de produção segue na seção de publicação.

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

## Histórico de publicação anterior à autorização de 02/12

- O deploy do build validado nesta retomada continua pendente. O fechamento de 02/12 foi documental e local. Antes de escrever em produção, resolver a pendência registrada sobre o papel de `consultcibr.arbeltec.com.br` frente à trava de somente leitura dos ambientes de origem. A auditoria de 01/12 usou apenas relatórios e arquivos existentes.
- O destino documentado é a raiz do **novo** subdomínio no cPanel. O domínio antigo redireciona por 301. DNS, SSL, remetente, IndexNow e a mudança de endereço no Search Console já constam como concluídos em [DEPLOY.md](DEPLOY.md).
- Para o próximo deploy autorizado, conferir a pasta de destino, registrar a versão em produção e preparar uma cópia recuperável dos arquivos que serão substituídos, incluindo o bloco MultiPHP do `.htaccess`. O banco SQLite, as fotos e a configuração privada têm estado próprio. Registrar recuperação específica se a intervenção os alcançar. Depois do deploy verificar a busca, PDFs, sitemap e o redirecionamento antigo.
- Para desfazer a alteração de código e o documento de conformidade introduzidos juntos em 01/12, o ponto de reversão é `git revert 3fe71f5`. Para desfazer somente este fechamento documental, localizar seu commit em `git log --oneline -- docs/HANDOFF.md` e reverter esse commit. Essas operações afetam o Git local. Uma recuperação do servidor exige a cópia da versão publicada.
- O [documento de conformidade](../COMPLIANCE.md) contém as cinco seções fornecidas para o SaaS contábil. A correspondência do texto foi conferida. A aplicabilidade jurídica e os controles implementados no ConsultCIBR ainda precisam de avaliação própria.

## Fila histórica anterior à rodada de 02/12

- **Catálogo TI e onsemi.** O plano anterior abrangia 34.697 PDFs, com estimativa histórica de ~37 por minuto (~16 h). Último arquivo de cache registrado em 26/11 às 21h35. `npm run coleta` abre o painel em `http://127.0.0.1:8790`. O atalho do Windows usa `scripts/abrir-coleta.cmd` com o xpdf instalado junto ao Git. O painel chama a publicação automática ao concluir o catálogo ou ao encerrar após erros seguidos. Essa operação pode enviar e-mail. Considerar esses efeitos antes de iniciar um lote. Acompanhar o primeiro pedido até sua disponibilidade pública.
- **Outras fontes.** Avaliar a LCSC com filtro de semicondutores para famílias como TP4056, DW01, XC6206 e MT3608. A investigação anterior registrou 155 sitemaps. Confirmar cobertura e condições da fonte antes de importar. Mais fabricantes e confirmação cruzada estão em [CURADORIA.md](../data/CURADORIA.md). Avaliar deduplicação no consolidado preservando evidência e os resultados do índice.
- **Busca por foto.** O OCR gratuito com Tesseract foi entregue em `8fc7a95`. Reproduzir com foto real o relato nº 1 de 24/11, anterior à publicação do OCR. Só marcar o relato como resolvido depois de verificar o fluxo. O custo adicional de IA para foto continua como decisão do dono.
- **Diodes.** A documentação anterior registra restrição em `/assets/Datasheets/`. O levantamento posterior contou 233 endereços, 123 PDFs locais e 63 PDFs com marcações no consolidado. O aproveitamento segue a regra de curadoria registrada acima.
- **Desempenho no Windows.** O histórico registrou 35.383 eventos de arquivo do Defender no cache, envolvendo 17.692 arquivos distintos, e picos de CPU. A medição de antes e depois ficou pendente com o dono. O caminho do diagnóstico histórico e os detalhes do trace podem ser consultados na revisão anterior deste arquivo (`git show 3fe71f5:docs/HANDOFF.md`).

Credenciais e arquivos de configuração locais permanecem fora do Git. As verificações visuais devem usar uma aba própria do Chrome em segundo plano, seguindo as instruções de navegador do projeto.
