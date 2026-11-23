# Curadoria inicial · 15 códigos de maior volume

Data: 2026-11-23 · Responsável: curadoria inicial (IA), **pendente revisão humana**.

Regra aplicada: cada candidato foi conferido no datasheet do fabricante (PDF oficial ou PDF do fabricante hospedado na LCSC), em que aparece o código de marcação. Nenhum dado veio de sites concorrentes (smdcode, s-manuals, alltransistors etc.). As especificações (Vceo, Ic, Pd, Vrrm, If, Vf) foram copiadas do datasheet citado em `source_ref`.

## Resumo

| Código | Busca/mês | Status | Candidatos | Peça principal | Fontes |
|---|---|---|---|---|---|
| m7 | 830 | published | 1 | Retificador 1 A/1000 V, SMA | MDD (PDF via LCSC C95872) |
| j3y | 340 | published | 1 | S8050 NPN, SOT-23 | JSCJ (PDF via LCSC C2146) |
| 1am | 260 | published | 2 | MMBT3904 NPN, SOT-23 | onsemi MMBT3904LT1/D; JSCJ (LCSC C20526) |
| 2ty | 250 | published | 1 | S8550 PNP, SOT-23 | JSCJ (PDF via LCSC C2147) |
| ss14 | 230 | published | 1 | Schottky 1 A/40 V, SMA | MDD (PDF via LCSC C2480) |
| ss34 | 220 | published | 1 | Schottky 3 A/40 V, SMA | MDD (PDF via LCSC C8678) |
| a7 | 220 | published | 3 | BAV99 (SOT-23) / BAV99W (SC-70) | onsemi BAV99LT1/D e BAV99WT1/D; Nexperia BAV99 (LCSC C2500) |
| ss24 | 210 | published | 2 | Schottky 2 A/40 V, SMA ou SMB | MDD (LCSC C50645); onsemi SS24/D |
| 2l | 200 | published | 2 | MMBT5401 PNP 150 V, SOT-23 | onsemi MMBT5401LT1/D; JSCJ (LCSC C8326) |
| y1 | 170 | published | 1 | SS8050 NPN 1,5 A, SOT-23 | JSCJ (PDF via LCSC C2150) |
| 2a | 160 | published | 2 | MMBT3906 PNP, SOT-23 | onsemi MMBT3906LT1/D; JSCJ (LCSC C2143) |
| t4 | 150 | published | 2 | 1N4148W / BAV16W, SOD-123 | Diodes Inc. DS30086 |
| lnk306 | 140 | published | 2 | LinkSwitch-TN (PN/GN e DN) | Power Integrations, datasheet LNK302/304-306 (Rev. P) |
| g1 | 120 | published | 2 | MMBT5551 NPN 160 V, SOT-23 | onsemi MMBT5550LT1/D; JSCJ (LCSC C2145) |
| bc817 | 120 | published | 1 | BC817-16/-25/-40 (6A/6B/6C) | onsemi BC817-16LT1/D |

Total: 15 páginas `published` e 24 candidatos, todos com confiança **alta**.

## Dúvidas abertas para revisão humana

1. **Links da LCSC.** `source_ref` aponta para `https://www.lcsc.com/datasheet/Cxxxx.pdf`, que abre um visualizador da LCSC e não o PDF direto. Decidir se preferimos esse link estável ou o PDF direto (`datasheet.lcsc.com/datasheet/pdf/<hash>.pdf?productCode=...`), cujo hash pode mudar. O ideal seria trocar pelo PDF no site do fabricante (jscj-elec.com, microdiode.com) quando houver link público estável.
2. **Candidato único em m7, j3y, 2ty, ss14, ss34, y1 e bc817.** Foi verificado um fabricante por código. Vale acrescentar um segundo fabricante (por exemplo onsemi/Vishay/Taiwan Semi para o M7/S1M, Galaxy ou YFW para S8050/S8550) para enriquecer a tabela.
3. **Vishay usa outra marcação.** As séries SS1x, SS2x e SS3x da Vishay vêm marcadas **S4** (e não SS14/SS24/SS34), em SMA, SMB e SMC respectivamente (datasheets 88746, 88748 e 88751). Isso foi citado na desambiguação, mas pode merecer uma página própria para o código `s4`.
4. **Nexperia bloqueou o download direto** (HTTP 403 em assets.nexperia.com). O BAV99 da Nexperia foi conferido pelo PDF hospedado na LCSC (C2500). O BC817 da Nexperia não foi verificado; por isso a página do BC817 cita só a onsemi.
5. **LNK306: marcação de topo.** O datasheet da Power Integrations não traz o desenho da marcação no corpo. A página explica os sufixos PN/GN/DN a partir da tabela de pedidos (p.14) e a pinagem pela Figura 3 (p.3). Ideal: foto de uma peça real para confirmar o texto gravado.
6. **Códigos curtos (2A, G1, Y1, A7, T4).** São marcações de 2 caracteres que podem existir em outras famílias de peças, de outros fabricantes, sem relação com estas. As páginas cobrem o caso dominante em SOT-23/SOD-123; o registro de buscas sem resultado e a contribuição de técnicos devem apontar novos candidatos.
7. **Substitutos.** Os substitutos são peças conhecidas e todos estão como `com_ressalva`, exceto o BAV16W para o T4, que é `direta` porque usa o mesmo datasheet e o mesmo código. Os números dos substitutos (MMBT4401, MMBT2907A, BC807, MMBTA42/A92, S1M) **não** foram conferidos em datasheet nesta rodada; o texto só pede para conferir.
8. **Datas e revisões.** Os PDFs da onsemi baixados nesta data são de revisões de 2022 a 2026. Revalidar quando a página for publicada.
