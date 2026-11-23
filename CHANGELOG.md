# Changelog

## 0.1.0 · 2026-11-23
- Site estático em Next.js 16 (export) para cPanel: home com busca, páginas `/codigo-smd/{codigo}`, índice, hubs de diodo e transistor.
- Busca com normalização, remoção de código de data e confusões de leitura (O/0, I/1, S/5, Z/2, B/8).
- Calculadoras de resistor SMD (3 e 4 dígitos, EIA-96, notação R/M) e de capacitor SMD (pF e letra de tensão de tântalo).
- Bloco "onde comprar" com links de busca no Mercado Livre e Shopee (afiliado configurável).
- Lista de espera do Pro, log de buscas e de cliques em PHP + SQLite, sem dado pessoal além do e-mail; relatório CSV por token.
- `.htaccess` gerado no build: HTTPS, 404, cache, cabeçalhos de segurança e 301 das variações de código.
- Skill `seo-geo-aeo` adaptada em `.claude/skills/`.
