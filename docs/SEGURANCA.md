# Auditoria de segurança (01/12/2026)

Escopo: chave da IA, exposição de arquivos no ar, painel `/admin/`, APIs PHP, segredos no git e no build.

## Chave da API da Anthropic
- Criada em 01/12/2026 no console (nome `consultcibr-servidor`, validade até 01/12/2027, saldo de US$ 100). **Renovar antes do vencimento**, senão a IA para sem aviso.
- Fica só em `api/config.php` no servidor (gravada por `npm run ia:chave`, pela API do cPanel em HTTPS). O arquivo local `ia-chave.local.txt` é esvaziado depois (está no `.gitignore`).
- Verificado: `git grep` e o histórico do git não têm a chave; `out/` (o que é publicado) não tem a chave; `api/config.php` responde 403 no ar.
- O servidor nunca devolve a chave: `identificar.php?status=1` só diz `{"ativa":true}`; erros da API vão para o `error_log`, não para a resposta.
- Teto de gasto: `ia_limite_mensal_usd` = 80 no `config.php` (para a IA ao atingir). Segunda trava no console da Anthropic (feita em 01/12/2026): limite de gastos da organização em US$ 100/mês (era US$ 500), além do saldo pré-pago.

## Exposição no ar (testado)
Respondem 403: `api/config.php`, `config.example.php`, `_ia`, `_db`, `_auth`, `_conteudo`, `data/` (banco SQLite, fotos), `vendor/`, `.htaccess`, `.git`. Respondem 404: `deploy.config.json`, `ia-chave.local.txt`, `package.json`, `scripts/`, `data/`, `docs/`, `CHANGELOG.md`. `api/cron.php` só responde com o cabeçalho `X-Cron-Token`.
**Pendente:** mover `config.php` e `data/` para fora da pasta pública (hoje protegidos só pelo `.htaccess`, testado 403; mexe em `ia:chave`, deploy e `_db.php`). A proteção depende de `api/.htaccess` (FilesMatch) e `api/data/.htaccess`. **Recomendação:** mover `config.php` e `data/` para fora da pasta pública (`data_dir` já existe; falta o `config.php`).

## Painel `/admin/`
- Login por convite, senha própria, código por e-mail, app autenticador (TOTP) e trava de falhas (8 por janela). Cookies `HttpOnly`, `SameSite=Lax`, `Secure`.
- CSRF em todos os formulários (`check_csrf`), consultas SQL com parâmetros, saída com `h()`; `d` e `v` vêm de lista fechada.
- Cabeçalhos: `nosniff`, `X-Frame-Options`, `Referrer-Policy`, HSTS e `Content-Security-Policy` (01/12/2026; `script-src` ainda com `unsafe-inline` porque o export do Next injeta scripts inline; worker em blob e WebAssembly liberados para o OCR). Testado: busca, identificar, worker blob e wasm sem violações.

## APIs
- SQL: parâmetros preparados; as poucas consultas com variável só interpolam datas geradas no servidor.
- SSRF: `ct_baixar_pdf` segue os redirecionamentos à mão (até 3): cada destino precisa estar na lista de fabricantes, ser HTTPS e resolver para IP público (`ia_host_publico`) antes de ser requisitado; 20 MB no máximo; confere o `%PDF`. `datasheet.php` só lê 1 KB e mantém o redirecionamento automático (o destino final é conferido depois); risco residual muito baixo.
- Abuso: `datasheet.php` (150 buscas novas por hora), `avisar.php` (120 pedidos por hora), IA (por minuto e teto mensal), honeypot nos formulários. Nada guarda IP.
- E-mail do aviso (`avisar.php`): exige o aceite; "novidades" é outro aceite, desmarcado. Todo e-mail leva o link de descadastro (`api/descadastrar.php`, assinatura HMAC do id do pedido, sem e-mail na URL; GET só mostra a confirmação, POST apaga todos os pedidos daquele e-mail) e o cabeçalho `List-Unsubscribe` com one-click.

## Achados e correções
- **Cron apontava para a pasta do domínio antigo** (`/home/.../smdcode.soldamonitorpro.com.br/api/cron.php`): o conteúdo automático do site novo nunca rodou. Corrigido em 01/12/2026 (linha nova para `consultcibr.arbeltec.com.br`). A linha antiga continua instalada e inofensiva; removida em 01/12/2026 (restam só o cron do site novo e os dois do outro sistema). `npm run cron:instalar` agora avisa sobre linhas de outra pasta.
