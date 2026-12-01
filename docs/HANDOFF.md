# Passagem de bastão (01/12/2026)

Para quem continuar o projeto em outra ferramenta (Codex ou outra IA). Leia junto com `CLAUDE.md`, `CONTEXTO_DESENVOLVIMENTO.md` e `docs/ARQUITETURA.md`. Este arquivo diz **onde parou**; o resto do projeto está nesses documentos.

## Estado em uma frase
O site ConsultCIBR está no ar em `consultcibr.arbeltec.com.br` com busca nos datasheets (34.857 pares marcação→peça e 102.823 datasheets pelo nome). A coleta local está **parada** (nada rodando). A última mudança foi tirar o cache de 34 mil arquivos do git e versionar só um consolidado (commit `f9b9c77`).

## Feito
- **Busca nos datasheets** (`/m/`, `lib/marcacoes.ts`): no ar desde 25/11; ver `docs/ARQUITETURA.md`.
- **Domínio novo** `consultcibr.arbeltec.com.br`: DNS, SSL, 301 do antigo, IndexNow, remetente de e-mail. Falta só o dono pedir "Mudança de endereço" no Search Console.
- **Conteúdo automático** (PHP + SQLite + cron no cPanel): testado ponta a ponta (RS1M e SS310 publicadas). Ver `docs/CONTEUDO.md`.
- **Reorganização das marcações (01/12/2026, `f9b9c77`):** `data/marcacoes/` (34.833 JSON, um por PDF) virou **cache local no `.gitignore`**. `scripts/marcacoes-consolidar.mjs` gera `data/marcacoes-alta/` (34 arquivos, 139.332 pares de confiança alta, ~29 MB), que é o que vai para o git e o que o índice lê. O índice desempata variantes por ordem alfabética (não depende mais da ordem dos arquivos).
  - Conferido: mesmos 34.857 pares e 26.703 marcações no índice; A48 acha 3 peças, BZX84 acha 539 registros.
  - **Build local validado em 01/12:** 42 páginas estáticas, 34.857 pares e 102.823 datasheets pelo nome. As 3.140 partes de `out/m/` coincidem com o manifesto e abriram como JSON. Na função de busca do site, A48 retornou 3 resultados e BZX84 chegou ao limite de exibição de 60. O deploy desta versão segue pendente.
- **Diagnóstico do Defender** (projeto BeeCore, `C:\Users\Guilherme\dev\BeeCore\scripts\capturar-defender.ps1`, já commitado lá): o MsMpEng chegou a ~850–1390% de CPU. No trace de 30 s ele fez 79.425 dos 115.511 eventos de arquivo, 35.383 deles em `data\marcacoes` (17.692 arquivos distintos, 2 aberturas cada). **Ninguém grava lá**: só o MsMpEng aparece no trace. Havia ainda uma varredura completa do Defender iniciada às 11:10 de 01/12 por um processo pai que já não existia. Isso explica a carga, mas é hipótese (a CPU estava em 0% quando medi).

## Em andamento (parado, retomável)
1. **Coleta do catálogo TI + onsemi** (34.697 PDFs, ~37/min, ~16 h). O último arquivo do cache é de 26/11 21:35. Para retomar: `npm run coleta` (painel em http://127.0.0.1:8790, só local) ou
   `RETOMAR=1 SEM_CACHE=1 LIMITE=300 node scripts/marcacoes-extrair.mjs data/fontes-catalogo.json` (repetir até não haver novos).
   Depois: `npm run build` e `npm run deploy` (o painel também publica sozinho ao terminar, ver `docs/PAINEL.md`).
2. **Foto → OCR grátis** (Tesseract.js, recorte e confirmação). Feito no commit `8fc7a95`; o Haiku 5.5 sem busca web é só reserva e está **bloqueado**: o dono não autorizou custo de IA para foto em 25/11 (sem chave, sem teste).
3. **Reporte #1** ("a ferramenta de reconhecer componentes pela imagem não está funcionando", 24/11): foi enviado antes do deploy da leitura grátis. Conferir se ainda acontece; se não, `npm run reportes -- resolver 1 'leitura grátis publicada em 24/11'`.

## Falta fazer
**Do dono (não faça por ele):**
- Pôr `...\smdcode.soldamonitorpro\data\marcacoes` (e, se quiser, `...\out\m`) na exclusão da Segurança do Windows, e **medir a CPU do MsMpEng antes e depois**. Ainda não foi medido. Não excluir `node_modules` nem o projeto inteiro.
- A mudança de endereço no Search Console já consta como concluída em `docs/DEPLOY.md` em 01/12.
- Decidir sobre os ~230 PDFs da Diodes já extraídos: o robots.txt da Diodes proíbe robôs em `/assets/Datasheets/`. Manter ou tirar.
- Autorizar (ou não) custo de IA para a leitura de foto. Sem isso, foto real só é lida pelo OCR grátis.

**De desenvolvimento:**
- Antes do deploy, confirmar o papel do domínio de produção diante da regra de somente leitura dos ambientes de origem. Preparar recuperação do estado publicado e verificar o resultado caso o domínio seja destino autorizado.
- Próxima fonte da base: LCSC (155 sitemaps; datasheet em `lcsc.com/datasheet/C<n>.pdf`; filtrar categoria de semicondutor) para TP4056, DW01, XC6206, MT3608 etc., que hoje não acham.
- Mais fabricantes, fontes por família e confirmação cruzada entre fontes (fila no `data/CURADORIA.md`).
- Reduzir o consolidado (~29 MB): deduplicar por marcação + encapsulamento já em `marcacoes-consolidar.mjs`, em vez de só no índice.
- Revisar e testar o que veio sem revisão (próxima seção).

## Mudanças que entraram sem eu revisar
Estavam na árvore de trabalho, de outra sessão, e foram commitadas junto por pedido do dono. **Não foram testadas nem publicadas.**
- `data/datasheets.json`: +271 mil linhas (saída da coleta; é o que alimenta os 102.823 datasheets do índice).
- `public/admin/index.php`: novo endpoint `?api=pauta_adicionar` (enfileira até 200 códigos em lote e ajusta `por_dia`).
- `public/api/_conteudo.php`: teto de `por_dia` de 24 para 48. O formulário e o salvamento em `public/admin/index.php` foram alinhados ao teto da API. Ambos os arquivos passaram em `php -l`. Falta exercitar o fluxo autenticado em ambiente de teste.

## Documento de conformidade recebido

[`COMPLIANCE.md`](../COMPLIANCE.md) contém o texto fornecido sobre o SaaS contábil, incluindo a trava de somente leitura nos sistemas de origem. As cinco seções foram conferidas com o original. A aplicabilidade jurídica e a implementação desses controles no ConsultCIBR não foram avaliadas.

Para desfazer localmente, reverta o commit que adicionou a documentação e alinhou o teto do formulário. Esta etapa não alterou o estado do servidor.

## Armadilhas
- **Cache x consolidado:** `data/marcacoes/` não vai para o git. Em máquina nova ela começa vazia e o consolidado antigo é mantido. Não commitar de volta essa pasta.
- **Windows:** não há `python` nem `pgrep` no shell. O `pdftotext` vem do xpdf da pasta do Git (ver `scripts/abrir-coleta.cmd`). O git avisa de CRLF; é esperado.
- **Defender:** abrir/varrer a pasta do cache pesa. Se a CPU subir de novo, rode `capturar-defender.ps1` como administrador **durante** o pico (a captura exige elevação; o modo `-Csv` reanalisa um trace antigo sem admin).
- **Regras do projeto** (em `CLAUDE.md`): commits pequenos em português; docs e `CHANGELOG.md` no mesmo commit; nunca publicar página de código sem fonte primária; nunca citar Solda Monitor Pro fora do rodapé; nada de credenciais no git.

## Comandos úteis
```
npm run marcacoes:consolidar   # cache -> data/marcacoes-alta/
node scripts/marcacoes-indice.mjs   # gera out/m/ (precisa do consolidado)
npm run coleta                 # painel local da coleta (127.0.0.1:8790)
npm run build && npm run deploy
npm run check
```
