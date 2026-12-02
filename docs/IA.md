# Identificação por foto e texto (IA)

Página: `/identificar/`. O técnico tira uma foto (ou digita o código, o part number ou uma dúvida como "como funciona o 3845") e recebe:

1. **Qual é a peça**, com a leitura da marcação, a confiança e outros candidatos possíveis.
2. **O datasheet**: links oficiais achados pela busca na web, só em domínios de fabricantes e distribuidores, mais links de busca na Mouser, na Digi-Key e na LCSC.
3. **A explicação**: o que é, como funciona, onde é usada, pinagem com a função de cada pino, parâmetros, substitutos e cuidados na troca.

Quando a foto não permite uma leitura segura, a IA responde com `precisa_info`: mostra o que leu (com `?` nos caracteres incertos), faz de 1 a 3 perguntas com opções clicáveis ("O primeiro caractere é J, I ou 1?") e dá dicas de foto. As respostas voltam na próxima chamada junto com a mesma foto.

## Leitura grátis primeiro (sem IA)
Decisão de 24/11/2026: gastar o mínimo que resolva. A foto passa primeiro pela **leitura grátis no aparelho** (`lib/ocr.ts`, Tesseract.js; ver docs/ARQUITETURA.md): acha o corpo da peça, binariza (Otsu), lê, e a pessoa confirma o texto antes da busca na base. A IA (abaixo) só aparece quando está ativa no servidor e é oferecida quando a leitura não achou o código. Se um dia for ligada, a recomendação é Claude Haiku 5.5 sem busca na web (~US$ 0,001 por foto) com teto mensal, em vez do Opus com busca (~US$ 0,04).

## Fluxo
```
celular: foto → lib/enhance.ts (recorte/zoom, realce, Laser, nitidez, cinza, inverter, giro) → JPEG ≤ 1568 px
      → POST /api/identificar.php {imagem, texto, respostas, leitura_anterior, consentimento_foto}
PHP:  limites (teto mensal em US$ e por minuto) → Claude (ia_modelo, padrão claude-haiku-5-5, effort medium)
      ferramentas: entregar_resultado (strict); web_search só com ia_busca_web = true
      → limpa datasheets (só https de domínio permitido que apareceu na busca) → grava ia_consulta → JSON
```
- **Quando a IA entra:** só se a leitura grátis não for segura (confiança < 75 ou código fora da base), automaticamente, sem botão.
- **Modelo:** `claude-haiku-5-5` (US$ 0,10/M entrada, US$ 0,50/M saída; ~US$ 0,001 por foto), sem busca na web; trocar com `ia_modelo` e `ia_busca_web` em `api/config.php`. O conteúdo automático continua em `claude-opus-5-5` (`IA_MODEL`). Pelo SDK oficial PHP (`anthropic-ai/sdk`, em `server/`). O prompt e o esquema da resposta ficam em `public/api/_ia.php`.
- **Base verificada:** o postbuild gera `api/data/base-codigos.json` a partir dos códigos publicados; ela entra no prompt e, se a leitura bater, a resposta inclui o link para a página do código no site.
- **Tratamento de imagem (no aparelho, nada no servidor):** o realce estica o contraste global entre os percentis 1% e 99%. O **Laser** normaliza o contraste local (média e desvio numa janela) e é o melhor para gravação a laser em CI preto. Nitidez é uma máscara 3x3. O toque na foto centraliza o recorte.

## Custos e limites
- Preço usado no cálculo (em `_ia.php`): US$ 4/M tokens de entrada, US$ 20/M de saída, US$ 0,01 por busca. Estimativa: US$ 0,03 a 0,08 por identificação com foto e busca.
- `ia_limite_mensal_usd` (padrão 100) em `api/config.php`: ao atingir o teto, a identificação para até o mês seguinte.
- `ia_limite_por_minuto` (padrão 20): limite global por minuto, sem IP, contra abuso.
- O painel (`/admin/?v=ia`) mostra quantidade, % identificada, erros, tempo médio, custo do período, custo do mês contra o teto e a lista das consultas.

## Privacidade (LGPD)
- O que fica gravado: data, se teve foto, o texto digitado, a leitura, a peça, a confiança, tokens, custo e tempo. Sem IP nem identificador.
- **Foto só com consentimento** (checkbox desmarcado por padrão): fica em `{data_dir}/fotos/AAAA-MM/<aleatório>.jpg`, fora da pasta pública, e só pode ser vista ou excluída pelo painel. Sem consentimento, a foto não é gravada.
- A política de privacidade cita a Anthropic como processadora.

## Ativar (uma vez)
1. Instalar o Composer e o SDK: `cd server && composer install` (gera `server/vendor`, fora do git; o build copia para `out/api/vendor` com acesso web negado).
2. Criar a chave em console.anthropic.com → API Keys, salvar em `ia-chave.local.txt` (fora do git) e rodar `npm run ia:chave` (teto opcional: `npm run ia:chave -- 50`).
3. `npm run build && npm run deploy`.

Sem a chave ou sem o SDK, a página aparece, mas responde "A identificação ainda não foi ativada" e o painel mostra um aviso.

## Dependências e testes
- `server/composer.json`: `anthropic-ai/sdk` + `guzzlehttp/guzzle` (cliente HTTP PSR-18 que o SDK precisa; o plugin de descoberta fica desligado). `composer.lock` vai para o git; `vendor/` não.
- Sem Composer instalado: baixar o instalador oficial, conferir o SHA-384 de https://composer.github.io/installer.sig e rodar `php composer.phar install --no-dev` dentro de `server/`.
- Chamada: `timeout` 150 s, 1 nova tentativa, `thinking: adaptive`, `effort: medium`.
- **Teste sem gastar:** `ia_base_url` no `api/config.php` aponta o SDK para uma API simulada local (em produção, não defina). Testado: pausa da busca, histórico com raciocínio, filtro de datasheet (barra link inventado e agregador), foto com consentimento, custo gravado.

## Limites conhecidos
- O PHP espera a resposta inteira (até ~170 s): `set_time_limit(170)`. Se o servidor cortar antes, o próximo passo é streaming.
- Os links de datasheet dependem do que a busca acha nos domínios permitidos (lista em `IA_DATASHEET_DOMAINS`).

## Verificação do OCR com fotografia real em 02/12/2026

A foto do lado dos componentes da placa DER-226 tem 870 × 476 pixels. A inscrição central de U1 é `LNK306PN`, entre `K618` e `37456C`. A lista de materiais identifica U1 na página 9. O SHA-256 do JPEG extraído é `5ddd76158e7ea7c71b88e71e9e66c0e5edef7a0cb3436d66621a3102edd49e13`. [Power Integrations, DER-226, figura 1](https://www.power.com/sites/default/files/documents/der226.pdf#page=3)

| Entrada | Primeiro palpite | Confiança do leitor | Aceita pela regra de identificação segura |
| --- | --- | ---: | --- |
| Placa inteira, ajustes iniciais | `4` | 93 | Não |
| Centro de U1, zoom 3,5× e giro de 90° | `456C` | 88 | Não |
| Centro de U1, zoom 6× e giro de 90° | `37` | 96 | Não |
| Somente a linha da marcação, recortada antes da leitura | `LNK306PN` | 85 | Sim |

O ensaio executou `lerMarcacao`, de `lib/ocr.ts`, com o Tesseract.js 7.0.0, o modelo inglês servido pelo projeto e a busca no índice estático. Node e Canvas local forneceram a imagem ao worker. No último caso, recortamos o corpo do JPEG em `(393, 143)`, com 94 × 130 pixels, giramos 90° no sentido horário e selecionamos a área `(22, 39)` de 93 × 19 pixels. A leitura da inscrição funcionou quando a linha do lote ficou fora do quadro. As três vistas mais amplas mostram por que uma confiança alta, sozinha, é insuficiente para identificar a peça.

O reporte nº 1 continua aberto. A listagem autenticada não indica anexo e a consulta ao print retornou HTTP 404. A reprodução no aparelho depende da foto original. A alternativa de IA depende do estado ativo da API e de orçamento autorizado. O ensaio foi inteiramente local, sem chamar o provedor.
