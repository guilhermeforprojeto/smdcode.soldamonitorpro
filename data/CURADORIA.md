# Curadoria inicial · 15 códigos de maior volume

Data: 2026-11-23 · Responsável: curadoria inicial (IA), **pendente revisão humana**.

Regra aplicada: cada candidato foi conferido no datasheet do fabricante (PDF oficial ou PDF do fabricante hospedado na LCSC), em que aparece o código de marcação. Nenhum dado veio de sites concorrentes (smdcode, s-manuals, alltransistors etc.). As especificações (Vceo, Ic, Pd, Vrrm, If, Vf) foram copiadas do datasheet citado em `source_ref`.

## Resumo

| Código | Busca/mês | Status | Candidatos | Peça principal | Fontes |
|---|---|---|---|---|---|
| m7 | 830 | published | 1 | Retificador 1 A/1000 V, SMA | MDD (PDF via LCSC C95872) |
| j3y | 340 | published | 1 | S8050 NPN, SOT-23 | JSCJ (PDF oficial jscj-elec.com) |
| 1am | 260 | published | 2 | MMBT3904 NPN, SOT-23 | onsemi MMBT3904LT1/D; JSCJ (PDF oficial) |
| 2ty | 250 | published | 1 | S8550 PNP, SOT-23 | JSCJ (PDF oficial) |
| ss14 | 230 | published | 1 | Schottky 1 A/40 V, SMA | MDD (PDF via LCSC C2480) |
| ss34 | 220 | published | 1 | Schottky 3 A/40 V, SMA | MDD (PDF via LCSC C8678) |
| a7 | 220 | published | 3 | BAV99 (SOT-23) / BAV99W (SC-70) | onsemi BAV99LT1/D e BAV99WT1/D; Nexperia BAV99 (LCSC C2500) |
| ss24 | 210 | published | 2 | Schottky 2 A/40 V, SMA ou SMB | MDD (LCSC C50645); onsemi SS24/D |
| 2l | 200 | published | 2 | MMBT5401 PNP 150 V, SOT-23 | onsemi MMBT5401LT1/D; JSCJ (PDF oficial) |
| y1 | 170 | published | 1 | SS8050 NPN 1,5 A, SOT-23 | JSCJ (PDF oficial) |
| 2a | 160 | published | 2 | MMBT3906 PNP, SOT-23 | onsemi MMBT3906LT1/D; JSCJ (PDF oficial) |
| t4 | 150 | published | 3 | 1N4148W / BAV16W (SOD-123), 1N4148WS (SOD-323) | Diodes Inc. DS30086 e DS30097 |
| lnk306 | 140 | published | 2 | LinkSwitch-TN (PN/GN e DN) | Power Integrations, datasheet LNK302/304-306 (Rev. P) |
| g1 | 120 | published | 2 | MMBT5551 NPN 160 V, SOT-23 | onsemi MMBT5550LT1/D; JSCJ (PDF oficial) |
| bc817 | 120 | published | 2 | BC817 (6D) e BC817-16/-25/-40 (6A/6B/6C) | onsemi BC817-16LT1/D; Nexperia BC817 series Rev. 8 (LCSC C52801) |

Total: 15 páginas `published` e 26 candidatos, todos com confiança **alta**.

## Lote 2 (24/11/2026) · marcações comuns em SOT-23

Fonte única: datasheets oficiais da onsemi (PDF baixado de onsemi.com e conferido no texto: tabela "Ordering Information" ou "Specific Device Code"). Volume de busca ainda não medido para estes códigos (não estavam no Top 15 do Keyword Planner); escolhidos por serem marcações muito comuns em placas e pares de códigos já publicados.

| Código | Status | Peça | Fonte (source_ref) |
|---|---|---|---|
| 1p | published | MMBT2222A NPN 40 V/600 mA | onsemi MMBT2222LT1/D Rev. 13 |
| 2x | published | MMBT4401 NPN 40 V/600 mA | onsemi MMBT4401LT1/D Rev. 13 |
| 2t | published | MMBT4403 PNP 40 V/600 mA | onsemi MMBT4403LT1/D Rev. 15 |
| a6 | published | BAS16 diodo de chaveamento 100 V | onsemi BAS16LT1/D Rev. 16 |
| 1f | published | BC847B NPN 45 V/100 mA | onsemi BC846ALT1/D Rev. 21 |
| 3f | published | BC857B PNP 45 V/100 mA | onsemi BC856ALT1/D Rev. 18 |

Total: 21 páginas published. Pendente revisão humana, como o lote 1.

## Dúvidas para revisão humana

Segunda rodada em 2026-11-23 (curadoria IA, **pendente revisão humana**): substitutos conferidos em datasheet e troca de links da LCSC por PDF oficial quando ele existe.

1. **Links da LCSC.** *Resolvido em parte.* Os 7 candidatos da JSCJ (j3y, 1am, 2ty, 2l, y1, 2a, g1) agora apontam para o PDF oficial em jscj-elec.com, com a mesma marcação e os mesmos números do PDF da LCSC (S8050 Rev. 2.0, S8550 Rev. 2.0, SS8050 Rev. 2.1, MMBT3904 Rev. 2.0, MMBT3906 Rev. 1.0, MMBT5401 Rev. 2.0, MMBT5551 Rev. 2.0). *Continua aberto:* MDD (m7, ss14, ss24, ss34) não publica PDF no próprio site (microdiode.com); os PDFs só existem em distribuidores, então ficam no link `lcsc.com/datasheet/Cxxxx.pdf`. O BAV99 da Nexperia (a7, C2500) e o BC817 da Nexperia (C52801) também ficam na LCSC porque a Nexperia recusa o download (ver item 4). Os links da LCSC abrem um visualizador; o PDF direto (`datasheet.lcsc.com/datasheet/pdf/<hash>.pdf?productCode=...`) funciona, mas o hash pode mudar, por isso mantivemos o link do visualizador.
   - Atenção: a URL oficial do SS8050 Rev. 2.1 tem um espaço não separável no nome do arquivo (`SS8050%C2%A0SOT-23%20V2.1.pdf`). Funciona, mas se quebrar use a Rev. 2.0: `https://www.jscj-elec.com/gallery//file/SS8050%20SOT-23V2.pdf`.
2. **Candidato único em m7, j3y, 2ty, ss14, ss34 e y1.** *Aberto.* O BC817 ganhou o segundo fabricante (Nexperia). Para os demais, falta acrescentar outro fabricante. Já conferido e pronto para virar candidato, se o dono quiser: Vishay S1M (marca **SM**, não M7, então não entra como candidato do M7).
3. **Vishay usa a marcação S4.** *Confirmado.* Nos datasheets da Vishay 88746 (SS12–SS16, SMA), 88748 (SS22–SS26, SMB) e 88751 (SS32–SS36, SMC), a linha "Device marking code" traz S2, S3, S4, S5, S6; logo SS14, SS24 e SS34 são todos marcados **S4**, separados só pelo corpo. As páginas ss14/ss24/ss34 agora citam o número do datasheet. A ficha `s4` segue o padrão das marcações ambíguas e reúne os três candidatos Vishay por encapsulamento.
4. **Nexperia BC817.** *Resolvido.* assets.nexperia.com, assets.nexperia.cn e as páginas de produto continuam respondendo HTTP 403 a downloads automáticos. O datasheet oficial "BC817 series, Rev. 8, 1 July 2022" foi conferido pelo PDF da Nexperia hospedado na LCSC (C52801): tabela 5 traz BC817 = 6D%, BC817-16 = 6A%, BC817-25 = 6B%, BC817-40 = 6C% (% = código da fábrica), pinagem 1 B, 2 E, 3 C. Entrou como segundo candidato do bc817. Para trocar o link pelo da Nexperia, baixe manualmente no navegador e confira que é a mesma revisão.
5. **LNK306.** A fotografia do relatório DER-226 (figura 1, p. 3) permite ler LNK306PN na peça montada. A lista de materiais na p. 9 identifica U1. Os sufixos GN e DN constam da tabela de pedidos do datasheet e aguardam comprovação fotográfica específica. [Relatório da Power Integrations](https://www.power.com/sites/default/files/documents/der226.pdf#page=3)
6. **Códigos curtos (2A, G1, Y1, A7, T4).** *Aberto (permanente).* Achado nesta rodada: a Diodes Inc. marca **T4** também o 1N4148WS (SOD-323, datasheet DS30097), que entrou como terceiro candidato do t4. Outros fabricantes usam códigos diferentes para o 1N4148WS; só a Diodes foi conferida.
7. **Substitutos.** *Resolvido.* Todos os substitutos foram conferidos em datasheet (pinagem, encapsulamento, tensão e corrente) e ganharam o campo opcional `source_ref`. Mudanças:
   - **m7:** S1M passou para `direta` (Vishay 88711: 1 A/1000 V, SMA, 1,1 V a 1 A, surto de 30 A, iguais ao M7 da MDD; marcado SM). 1N4007 conferido na onsemi (1 A/1000 V, axial).
   - **1am:** MMBT4401 (40 V/600 mA, 2X), MMBT2222A (40 V/600 mA, 1P), BC817-25 (45 V/500 mA): pinagem igual, notas com os números da onsemi.
   - **2a:** MMBT4403 (-40 V/-600 mA, 2T), MMBT2907A (-60 V/-600 mA, 2F; a dúvida de pinagem foi resolvida: 1 B, 2 E, 3 C), BC807-25 (-45 V/-500 mA).
   - **2l:** MMBTA92 (-300 V/-500 mA, 2D): nota corrigida, o ganho mínimo é menor (25–40 contra 50–60).
   - **g1:** MMBTA42 (300 V, 1D): nota corrigida, a corrente máxima é **menor** (500 mA contra 600 mA) e o ganho mínimo também (40 contra 80).
   - **2ty:** BC807-25 conferido; SS8550 confirmado como Y2 na JSCJ (-25 V/-1,5 A), nota cita fT menor (100 contra 150 MHz).
   - **j3y / y1:** SS8050 (Y1, 25 V/1,5 A) e S8050 (J3Y, 25 V/500 mA) conferidos na JSCJ; BC817-40 conferido na onsemi e na Nexperia.
   - **bc817:** MMBT2222A com Vceo de 40 V (abaixo dos 45 V do BC817) explicitado; SS8050 conferido.
   - **ss14 / ss24 / ss34:** números da MDD (SS16 0,70 V, SS26 0,70 V, SS36 0,70 V, SS310 0,85 V) e da onsemi (SS16 0,72 V a 1 A em SMA; SS26 0,63 V a 2 A em SMB). SS34 da Vishay é SMC, citado nas notas.
   - **t4:** 1N4148WS tem Vrrm de 75 V (contra 100 V) e 200 mW; 1N4148 conferido na onsemi (DO-35, 100 V).
   - **a7:** BAV99W (onsemi, A7) e 1N4148W (Diodes Inc.) com fonte.
   - Mantidos como `com_ressalva` os demais: diferem em ganho, fT, encapsulamento ou tensão, e a nota diz o quê.
8. **Datas e revisões.** *Aberto (rotina).* PDFs consultados em 2026-11-23: onsemi revisões de 2023 a 2026; Vishay 88746/88748/88751 de 23-Apr-2020 e 88711 de 07-May-2024; Diodes DS30086 Rev. 32-2 e DS30097 Rev. 30-2; Nexperia BC817 Rev. 8 (2022). Revalidar periodicamente.

## Extração automática dos PDFs (piloto de 25/11/2026)

`node scripts/marcacoes-extrair.mjs data/fontes-pdf.json` baixa os datasheets oficiais listados, passa no `pdftotext -layout` e procura, nas páginas que falam de "Marking", linhas que começam pelo part number com a marcação logo depois. Cada par sai com URL, página e a linha original. **Nada disso é publicado sozinho**: é fila de curadoria.

- **confianca "alta"**: linha da tabela de pedido (encapsulamento, rolo ou Pb-Free na mesma linha), ou o mesmo par achado em dois PDFs diferentes.
- **confianca "conferir"**: tabela elétrica ou linha solta. O `pdftotext` desalinha linhas de várias alturas: na tabela do BZX84 da onsemi as marcações saíram duas linhas fora (BZX84C3V3 com Z12, quando o certo é BZX84C2V4 = Z11). Uma checagem pela tensão do nome também falhou (um "10" de outra coluna "confirmou" BZX84C10 = Z7, que é do 8V2). Por isso só humano ou segunda fonte promove.

Resultado da 1ª rodada (28 PDFs): 176 pares, 23 altos, ~285 bytes por par em JSON. Um PDF de peça única rende 1 par confiável; tabelas de família (zener, BC8xx) rendem dezenas, mas caem em "conferir". Projeção: 1.000 PDFs ≈ 1.000 a 3.000 pares altos + vários milhares a conferir, < 2 MB. Próximo passo para as tabelas: ler as coordenadas (`pdftotext -bbox-layout`) e casar linha por posição, em vez do texto corrido.

**2ª rodada (25/11/2026, mesma noite):** o `pdftotext` do xpdf tem o modo `-table`, que mantém as linhas das tabelas alinhadas (BZX84C2V4 = Z11, C8V2 = Z7, C10 = Z9, cada linha com a própria tensão). O extrator lê o PDF nos dois modos (`-table` para tabelas elétricas, `-layout` para as de pedido) e confere sozinho:
- zener B/C pela tensão do nome entre os 3 primeiros números da linha (Min/Nom/Max);
- série 52xx (MMSZ5221B, MMBZ5231B…) pela tensão da numeração JEDEC 1N5221–1N5267;
- se o mesmo PDF já prova a marcação de uma peça, a leitura divergente é descartada.

Resultado: 207 pares, **186 de confiança alta**, 176 marcações distintas, nenhum conflito entre fabricantes (onsemi e Diodes concordam nos Z-codes do BZX84). ~306 bytes por par.

**3ª rodada (25/11/2026): formatos de cada fabricante e busca no site.** O extrator lê cada PDF nos modos `-table` e `-layout` e reconhece:

| Formato | Exemplo | Regra |
|---|---|---|
| Adendo "Orderable" (TI) | `TL431ACDBZR … SOT-23 (DBZ) | 3 … 0 to 70 (TAC3, TACG)` | marcação depois da faixa de temperatura; peça de pedido exata |
| Tabela de pedido com marcação no meio (Diodes) | `AP2112K-3.3TRG1  G3P  3000/Tape & Reel` | peça + código curto + embalagem na mesma linha |
| Vários pares por linha (KEC) | `4.8V KIC77A48T A48 KIC77B48T B48 …` | 2+ pares "peça código" na linha |
| Frase no desenho | onsemi `2A = Specific Device Code`, Diodes `G23 = Product Type Marking Code` | vale só se o PDF inteiro apontar UM código |
| Desenho com código impresso (onsemi) | `702 MG` + legenda `M = Date Code` | até 6 linhas abaixo do título do desenho; um código só no PDF |
| Tabela de pedido com célula mesclada | BSS138LT1G … `J1` | um único código curto na região |
| Tabela elétrica (zener) | `BZX84C3V3LT1G Z14 3.1 3.3 3.5` | tensão do nome entre Min/Nom/Max; série 52xx pela numeração JEDEC |

Fontes em `data/fontes-pdf.json`: TI (`ti.com/lit/ds/symlink/<peça>.pdf`), onsemi (`onsemi.com/download/data-sheet/pdf/<peça>-d.pdf`), Diodes (`diodes.com/assets/Datasheets/<peça>.pdf`) e KEC (página do produto). PDF que volta como HTML é descartado, inclusive do cache. A Nexperia bloqueia robô (403) e fica de fora.

**Cache x consolidado (01/12/2026):** o extrator grava um JSON por PDF em `data/marcacoes/` (cerca de 35 mil arquivos), que é **cache local e fica no `.gitignore`**: milhares de arquivos pequenos pesam no git, no VS Code e no antivírus (o Defender chegou a ~1.300% de CPU varrendo a pasta). O que vai para o git é `data/marcacoes-alta/` (`npm run marcacoes:consolidar`, também no início do `npm run build`). Ao rodar a coleta numa máquina nova, o cache começa vazio e o consolidado antigo é mantido até haver cache. No Windows, vale excluir `datamarcacoes` do antivírus.

**Na busca do site:** `scripts/marcacoes-indice.mjs` (no fim do `npm run build`, lendo `data/marcacoes-alta/`) gera `out/m/<2 letras>.json` (por marcação) e `out/m/p-<2 letras>.json` (por peça) só com pares de confiança alta; variantes de pedido da TI viram uma linha. `lib/marcacoes.ts` busca por marcação exata, marcação com uma letra a mais (A48 → A48A), nome da peça, sem código de data e trocas de leitura (O/0, I/1). Cada resultado tem o link para a página do PDF oficial (`#page=N`).

**4ª rodada (25/11/2026): busca pelo nome da peça e catálogo inteiro.**
- Além dos pares marcação → peça, o extrator grava `data/datasheets.json` (URL do PDF → peças que ele cobre, lidas nas 2 primeiras páginas e filtradas pela família do arquivo). Quem digita BC547, IRF540 ou AMS1117 recebe o PDF oficial, mesmo sem código SMD.
- **robots.txt é respeitado** antes de cada download. A Diodes proíbe robôs em `/assets/Datasheets/`; os PDFs dela já baixados ficaram no cache, mas nenhum novo é baixado (as marcações históricas seguem o mesmo critério de evidência do índice).
- **Catálogo pelos sitemaps oficiais:** `node scripts/catalogo-descobrir.mjs` lê o sitemap de datasheets da TI (21.968 produtos) e os de documentos da onsemi (12.729 datasheets) e grava `data/fontes-catalogo.json`. Processar em lotes, retomando e sem guardar PDF:
  `RETOMAR=1 SEM_CACHE=1 LIMITE=500 node scripts/marcacoes-extrair.mjs data/fontes-catalogo.json`
  (um PDF por vez, meio segundo entre downloads; ~2 a 3 s por PDF).

**Painel local da coleta:** `npm run coleta` abre http://127.0.0.1:8790 (só no próprio computador) com Iniciar, Parar, progresso por fabricante, velocidade, tempo restante, pares e motivos de PDF não aproveitado. Roda o extrator em lotes de 300 sobre `data/fontes-catalogo.json` (`npm run coleta:descobrir` atualiza a lista) e continua de onde parou. Parar no meio é seguro: o extrator grava em `.tmp` e troca o nome. Fechar o terminal do painel também para a coleta. Os dados novos só vão para o site com `npm run build` e o deploy.

**Fila do site (25/11/2026):** peça buscada no site que não está na base é procurada na hora nos fabricantes (`api/datasheet.php`) e entra na `fila_coleta`. O painel local (`npm run coleta`) baixa a fila a cada 5 minutos com o `admin-token.local.txt`, grava `data/fontes-pedidos.json` (fora do git) e lê esses PDFs antes do catálogo. Assim a base cresce primeiro pelo que as pessoas procuram.

**Publicação automática (25/11/2026):** quando o catálogo inteiro termina, o painel roda sozinho `npm run build` e `scripts/deploy.mjs` (até 3 tentativas) e manda um e-mail com o resultado (lidos, pares, tamanho do índice; em caso de falha, o fim da mensagem de erro). Destinatários: guilherme@systembee.com.br e arthur@arbeleletronica.com.br (trocar com `AVISAR="a@x,b@y"`). Só existe esse e-mail, no fim (pedido do dono). Erro no meio (internet, site fora) não avisa: o painel espera 15 min a cada 3 lotes com erro e tenta de novo; depois de 12 lotes seguidos com erro (~3 h) encerra, publica o que já leu e manda o e-mail final dizendo isso. O botão "Publicar agora" publica sem e-mail. Sem IA: o e-mail sai pelo SMTP do site via `/admin/?api=avisar` com o `admin-token.local.txt`. O computador precisa ficar ligado com o painel aberto.

## Verificação local de 2 de dezembro de 2026

### Catálogo e painel de coleta

O critério de retomada do painel considera uma URL processada quando há entrada em `datasheets.json` ou saída do extrator no cache. A contagem local cruza essas entradas com as URLs do catálogo.

| Fabricante | URLs | Com peças | Sem peças e sem erro | Com erro |
|---|---:|---:|---:|---:|
| Texas Instruments | 21.968 | 21.479 | 484 | 5 |
| onsemi | 12.729 | 12.673 | 42 | 14 |

Na TI, houve três respostas 200 sem PDF, uma 500 e uma 404. Na onsemi, treze respostas 200 sem PDF e uma 502. A fila ativa no servidor é independente do catálogo local. Os casos com erro e os PDFs sem identificação continuam disponíveis para triagem individual.

O ensaio do painel usou uma fila HTTP local com um pedido de ATL431AIDBZR e um PDF real da TI servido por HTTP local. O extrator baixou o arquivo, o Xpdf processou as páginas, o consolidador gravou o par e o índice gerou o resultado ZCKS → ATL431AIDBZR, SOT-23, p. 22. O painel acionou uma publicação e um aviso nos transportes de teste. Uma publicação manual posterior acionou zero avisos. O painel impediu reinício e publicação concorrentes durante o aviso. O ensaio também cobriu catálogo inválido. A integração com a fila real, publicação e entrega SMTP dependem do ambiente de destino. [ATL431 da TI](https://www.ti.com/lit/ds/symlink/atl431.pdf#page=22)

### Amostra e rastreabilidade

| Marcação | Peça | Encapsulamento | Página conferida |
|---|---|---|---|
| ZCKS | ATL431AIDBZR | SOT-23 (DBZ), 3 pinos | 22 |
| 704 | 2N7002K | SOT-23 | 1 |
| T4 | 1N4148WT | SOD-523 | 1 |
| AAE | 7WBD3306 | TSSOP8 | 1 |

A conferência cruzou texto extraído e entradas por URL/página. O exemplo ATL431 tem faixa de temperatura diferente entre a linha do cache e o PDF conferido, embora peça, marcação e página coincidam. A faixa deve ser consultada na revisão específica da peça. [TI](https://www.ti.com/lit/ds/symlink/atl431.pdf#page=22) · [onsemi 7WBD3306](https://www.onsemi.com/download/data-sheet/pdf/7wbd3306-d.pdf#page=1)

No 7WBD3306, a extração de uma legenda criava uma peça fictícia chamada TSSOP8. O extrator e o consolidador agora rejeitam nomes completos de pacotes e as grafias truncadas do cache antigo. A limpeza retirou 122 linhas de marcação e 7 referências falsas a OT563 nas listas de peças de PDFs da TI. O cache bruto e as demais fontes permanecem disponíveis para auditoria. O teste `node --test scripts/test-marcacoes-peca.mjs` cobre AAE com a fonte e a página corretas.

Antes da limpeza, 139.332 linhas formavam 34.857 grupos segundo a chave de busca. Em 13.777 desses grupos havia mais de uma URL, somando 108.607 linhas. Uma fusão física dessas entradas perderia referências. O índice de distribuição já apresenta um representante e o consolidado retém URL, página, fabricante e modo de extração para cada evidência. O modo de desenho pode atribuir um único encapsulamento padrão a marcas diferentes em um PDF que apresenta várias opções. Conferir o desenho específico para cada combinação antes de tratá-la como prova de compatibilidade.

### Fontes de componentes

- **LCSC.** Há produtos correspondentes a TP4056 (TPOWER, C382139), DW01-G (Fortune, C14213), XC6206P332MR-G (TOREX, C5446) e MT3608 (Aerosemi, C84817). Fabricante, variante e sufixos importam. Os termos da API restringem coleta em massa e o fornecimento de dados, fotos e PDFs a terceiros. Os links servem para conferência individual. A ingestão automática depende de autorização de uso compatível. [TP4056](https://www.lcsc.com/product-detail/C382139.html) · [DW01-G](https://datasheet.lcsc.com/lcsc/2410121552_Fortune-Semicon-DW01-G_C14213.pdf#page=3) · [XC6206P332MR-G](https://www.lcsc.com/product-detail/C5446.html) · [MT3608](https://www.lcsc.com/pl/product-detail/C84817.html) · [Termos da API LCSC](https://www.lcsc.com/docs/)
- **J3Y e Y1.** As fichas passam a incluir GS8050 da Good-Ark e SS8050 da UMW, respectivamente. Os desenhos e a tabela de pedido dos fabricantes identificam as marcações. [Good-Ark, p. 5](https://goodarksemi.com/docs/datasheets/transistors/GS8050.pdf#page=5) · [UMW, p. 4](https://www.umw-ic.com/static/pdf/c26e8bf3c87029c291fd8847c2f4eba3.pdf#page=4)
- **LNK306PN.** A foto real do lado dos componentes do relatório DER-226 permite ler a inscrição. A autoria é da Power Integrations. A fonte pode ser consultada diretamente e a incorporação da imagem ao site exige confirmar as condições de uso. [Foto da placa, figura 1](https://www.power.com/sites/default/files/documents/der226.pdf#page=3)
- **S4.** Os documentos Vishay confirmam três candidatos a 40 V, distinguidos pela caixa e corrente. SS14 usa SMA e 1 A, SS24 usa SMB e 2 A, SS34 usa SMC e 3 A. As fichas existentes explicam a ambiguidade. A ficha dedicada reúne os três candidatos com fonte e página. As fichas ss14, ss24 e ss34 apontam de volta para s4. [SS14](https://www.vishay.com/docs/88746/ss12.pdf#page=1) · [SS24](https://www.vishay.com/docs/88748/ss22.pdf#page=1) · [SS34](https://www.vishay.com/docs/88751/ss32.pdf#page=1)
- **Diodes.** Há 233 URLs históricas, das quais 120 identificaram peças, três terminaram sem peças e 110 registraram erro. Há 123 PDFs e 123 saídas JSON correspondentes no cache local. A amostra T4 foi conferida no arquivo existente. O consolidado existente contém 899 registros de confiança alta de 63 PDFs, todos com URL e página. Mantém-se o critério dos demais fabricantes para aproveitar marcações verificáveis. Erros e documentos sem identificação permanecem no inventário. O painel mantém a regra de coleta documentada acima.

### Defender no Windows

Com proteção em tempo real ativa, uma janela de 6,247 s de referência acumulou 1,906 s de CPU no processo MsMpEng. Em outra janela, 47.500 leituras repetidas de 500 arquivos JSON do cache em 6,296 s coincidiram com 5,406 s de CPU no mesmo processo. A diferença observada inclui a carga concorrente da máquina. Este ensaio mede atividade do Defender durante a leitura e não permite atribuir um percentual de lentidão da coleta ao antivírus. As configurações e exclusões foram preservadas.

### Recuperação

Reverter em conjunto as mudanças de curadoria, dados e scripts no Git recupera as entradas anteriores. Depois, reconstruir o índice pelo build. O cache de extração histórico ficou intacto. A validação do painel utilizou pasta e transportes temporários. A recuperação do ambiente remoto é responsabilidade da coordenação de publicação.
