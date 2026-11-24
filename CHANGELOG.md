# Changelog

## Em andamento
- **Conteúdo automático** (aba "Conteúdo" do painel): fila de pautas alimentada sozinha (demanda medida, buscas sem resultado, identificações), cron do cPanel a cada 5 min com janela de horário e meta diária, pesquisa só em datasheets de fabricantes/distribuidores, conferência no PDF real (o servidor baixa e uma segunda chamada cita o trecho), publicação automática só com candidato de confiança alta confirmado (senão rascunho), página servida por `api/pagina.php` com a casca do build, busca e sitemap (`/sitemap-codigos.xml`) com as páginas novas, IndexNow, limite mensal próprio. `npm run ativar` grava a chave e instala o cron. Ver docs/CONTEUDO.md.
- IA: SDK PHP instalado (v1.13) com Guzzle; chamada com limite de 150 s, pensamento adaptativo e opção `ia_base_url` para teste com API simulada; `identificar.php` testado de ponta a ponta. `tsconfig` ignora `server/`.
- Testes ponta a ponta (APIs, painel, identificação com respostas simuladas, varredura de 29 páginas em 390 e 1440 px): "Outras possibilidades" não repete a peça identificada; cartões da tabela no celular não quebram fabricante e confiança em linhas soltas; selo de confiança não estica; mensagem clara quando o servidor demora (502/504); emoji 📄 e 📷 trocados por texto/SVG (site e painel); painel com barra de proporção legível nas tabelas, "1 foto guardada" no singular e campo de usuário oculto para o gerenciador de senhas; menu do celular com área de toque ≥ 24 px; blocos dentro de card com canto concêntrico.
- **Regras de design** (claude-web-designer + cantos-apple) registradas no CLAUDE.md e aplicadas: cantos concêntricos com tokens (`--radius`, `--pad`, `--radius-in`, `--radius-ctl`) e squircle onde há suporte; blocos de resposta e aviso sem barra lateral (borda inteira + tinta); placeholder com contraste AA; foco visível, seleção e cursor nas cores da marca; números tabulares; títulos equilibrados e medida de leitura de ~75 caracteres; menu do celular numa linha com área de toque maior; ícone de câmera em SVG no lugar do emoji. Detector do Impeccable: de 17 para 1 alerta (célula de tabela).
- Testes de uso real: a busca sem resultado (ex.: 3845, IRF540) agora leva à identificação com IA com o texto preenchido (`/identificar/?q=`); a página de código oferece "identifique pela foto"; calculadora de resistor aceita notação K (2K2, 1k0) e letra de tolerância (103J); a de capacitor aceita 2p2/4n7 e tolerância (104K, 104M, 104Z), com testes.
- **Identificação por foto e texto com IA** (`/identificar/`): tratamento da foto no aparelho (recorte com zoom, realce, Laser com contraste local, nitidez, cinza, inverter, giro); `api/identificar.php` com Claude (`claude-opus-5-5`, SDK PHP oficial em `server/`), busca de datasheet restrita a fabricantes e distribuidores, perguntas guiadas quando a leitura é incerta e explicação (função, aplicações, pinagem, parâmetros, substitutos, cuidados). Teto de gasto mensal e limite por minuto; foto guardada só com consentimento; aba "Identificações" no painel com custo e fotos autorizadas. `npm run ia:chave` grava a chave no servidor. Destaque na home e no menu; política de privacidade atualizada. Ver docs/IA.md.
- Painel de gestão em `/admin/` (PHP): login por senha (bcrypt) com limite de tentativas; visão geral com metas (visitas, CTR de afiliado, conversão Pro), gráfico diário, buscas sem resultado, páginas, origens, cliques e aparelho; lista de espera com busca, CSV e exclusão (LGPD). `npm run admin:senha` define a senha no servidor. Ver docs/PAINEL.md.
- Analytics próprio, sem cookie nem IP: tabela `pageview` (página, domínio de origem, utm_source, aparelho, visita nova), evento `visita` em `evento.php`, robôs descartados; relatórios CSV `visitas`, `paginas` e `origens`. Política de privacidade atualizada.
- Deploy nunca envia um `api/config.php` local (evita sobrescrever o token do servidor).
- Prefetch do Next deixa de dar 404: o postbuild copia os segmentos `__next.*` com nome achatado (navegação interna sem recarregar a página).
- Favicon (`app/icon.svg`).
- Rodapé profissional: colunas Ferramentas, Componentes e Institucional, e-mail de contato, aviso, © e créditos (Arbeltec, Solda Monitor Pro, ExpertLP, SystemBee) em `SITE.credits`.
- Página `/termos/` (termos de uso); `/privacidade/` e `/termos/` no sitemap.
- `fputcsv` com `escape` explícito (aviso de depreciação no PHP 8.4).

## 0.1.0 · 2026-11-23
- Produto separado do Solda Monitor Pro: removidas as menções no site e no JSON-LD; URL e e-mail de contato configuráveis (`NEXT_PUBLIC_SITE_URL`, `NEXT_PUBLIC_CONTACT_EMAIL`) para a futura migração de domínio.
- Site estático em Next.js 16 (export) para cPanel: home com busca, páginas `/codigo-smd/{codigo}`, índice, hubs de diodo e transistor.
- Busca com normalização, remoção de código de data e confusões de leitura (O/0, I/1, S/5, Z/2, B/8).
- Calculadoras de resistor SMD (3 e 4 dígitos, EIA-96, notação R/M) e de capacitor SMD (pF e letra de tensão de tântalo).
- Bloco "onde comprar" com links de busca no Mercado Livre e Shopee (afiliado configurável).
- Lista de espera do Pro, log de buscas e de cliques em PHP + SQLite, sem dado pessoal além do e-mail; relatório CSV por token.
- `.htaccess` gerado no build: HTTPS, 404, cache, cabeçalhos de segurança e 301 das variações de código.
- Base inicial com 15 códigos (M7, J3Y, 1AM, 2TY, SS14, SS34, A7, SS24, 2L, Y1, 2A, T4, LNK306, G1, BC817), 24 candidatos verificados em datasheet; dúvidas abertas em data/CURADORIA.md.
- Campo opcional `seo_title`; tabelas de candidatos e substitutos viram cartões no celular.
- Deploy pela API do cPanel por HTTPS (token), porque o FTP da hospedagem não tem TLS; FTP fica como alternativa (`DEPLOY_FTP=1`).
- Primeira publicação em https://smdcode.soldamonitorpro.com.br. O deploy preserva o handler de PHP do MultiPHP no `.htaccess` (sem ele a API rodava em PHP 7.4).
- Skill `seo-geo-aeo` adaptada em `.claude/skills/`.
- Curadoria, 2ª rodada: todos os substitutos conferidos em datasheet (campo opcional `source_ref` em `substitutes[]`, validado no `npm run check`); S1M vira troca direta do M7; notas corrigidas no MMBTA42 (G1) e MMBTA92 (2L); Nexperia BC817 (6A/6B/6C/6D) e 1N4148WS (T4 em SOD-323) entram como candidatos; candidatos JSCJ passam a citar o PDF oficial do fabricante; marcação S4 da Vishay confirmada. Pendências em data/CURADORIA.md.
