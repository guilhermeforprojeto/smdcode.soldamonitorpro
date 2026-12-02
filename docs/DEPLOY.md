# Deploy no cPanel

> **Endereço desde 25/11/2026:** https://consultcibr.arbeltec.com.br (subdomínio da Arbeltec no mesmo cPanel). O antigo smdcode.soldamonitorpro.com.br vira redirecionamento 301.

- Painel: https://cpanel.soldamonitorpro.com.br/
- Site: https://consultcibr.arbeltec.com.br
- Raiz: `/home/soldamonitorproc/consultcibr.arbeltec.com.br` · PHP ea-php83 · banco e fotos continuam em `/home/soldamonitorproc/smdcode-data` (o mesmo `data_dir`).
- **DNS:** a zona de arbeltec.com.br fica na DNSPro (ns1/ns2.dnspro.com.br), não no cPanel. Registro `consultcibr  A  186.209.113.107` no ar desde 25/11/2026, com SSL válido.
- **Endereço antigo:** a pasta `/home/soldamonitorproc/smdcode.soldamonitorpro.com.br` tem só um `.htaccess` com 301 para o endereço novo (mesmo caminho e parâmetros). **Não publique mais nessa pasta**: o deploy sobrescreveria o `.htaccess` e desfaria o redirecionamento.
- **Google Search Console (feito em 01/12/2026):** propriedade `https://consultcibr.arbeltec.com.br/` verificada por arquivo HTML (`public/google142b74ddacd88fdd.html`, não apagar), sitemap enviado e "Mudança de endereço" confirmada a partir da propriedade antiga.
- E-mail: encaminhador `contato@consultcibr.arbeltec.com.br` → equipe. O painel envia por `nao-responda@consultcibr.arbeltec.com.br` (SMTP, desde 25/11/2026); SPF e DKIM do subdomínio já estão na DNSPro. A conta antiga `nao-responda@smdcode...` pode ser apagada depois.
- **Git Bash no Windows:** ao passar caminhos do servidor por variável (`CPANEL_DIR=/home/...`), use `MSYS_NO_PATHCONV=1`, senão o Git Bash troca por `C:/Program Files/Git/home/...` e o envio vai para a pasta errada (aconteceu em 25/11/2026).

## Estado verificado em 02/12/2026

A instalação em produção usa a pasta irmã `consultcibr.arbeltec.com.br.private` para o config. O procedimento, os arquivos da versão publicada e a recuperação estão em [HANDOFF.md](HANDOFF.md). Os comandos de configuração procuram a pasta privada antes do caminho legado.

## Primeira vez (no cPanel)

1. **Domínios → Criar domínio** (ou "Subdomínios"): `consultcibr.arbeltec.com.br`. Confira a raiz do documento indicada pelo cPanel.
2. **SSL/TLS Status → Run AutoSSL** para emitir o certificado do subdomínio.
3. **Token de API** (ver abaixo). O FTP da hospedagem não tem TLS, por isso não é usado no deploy.
4. **MultiPHP Manager**: PHP **8.1 ou superior** para o subdomínio. Confirme a extensão `pdo_sqlite` em "Select PHP Version → Extensions".
5. Prepare o diretório privado e o config completo a partir de `api/config.example.php`, com um `admin_token` forte, antes de ativá-lo por renomeação conforme [SEGURANCA.md](SEGURANCA.md). Recomendado: `data_dir` fora do `public_html` (ex.: `/home/USUARIO/smdcode-data`).
6. Senha do painel `/admin/`: `npm run admin:senha` (ver [PAINEL.md](PAINEL.md)).

## Credenciais locais

O FTP desta hospedagem **não tem TLS** (`AUTH TLS` responde "500 not implemented"), então o deploy usa a **API do cPanel por HTTPS** (porta 2083) com um token.

1. cPanel → **Segurança → Gerenciar tokens de API → Criar**. Nome `deploy-smdcode`; se oferecer, defina validade.
2. Crie `deploy.config.json` na raiz do repositório (está no `.gitignore`):

```json
{
  "cpanel": {
    "host": "cpanel.soldamonitorpro.com.br",
    "user": "USUARIO_DO_CPANEL",
    "token": "********",
    "dir": "/home/USUARIO_DO_CPANEL/consultcibr.arbeltec.com.br"
  }
}
```

Também aceita as variáveis `CPANEL_HOST`, `CPANEL_USER`, `CPANEL_TOKEN` e `CPANEL_DIR`.

Como funciona: empacota `out/` em `.tar.gz`, confere o domínio e o handler MultiPHP, envia para a pasta privada acima da raiz do site com `Fileman/upload_files`, extrai na raiz do site (`Fileman::fileop extract`) e apaga o pacote. Arquivos que não estão no pacote (`api/config.php`, banco SQLite) ficam intactos.

**PHP do subdomínio:** o MultiPHP Manager grava a versão do PHP como um bloco `AddHandler` no `.htaccess` da raiz. O deploy lê o `.htaccess` do servidor e mantém esse bloco no novo. Se ele sumir, o subdomínio cai no PHP 7.4 da conta e a API falha em silêncio (erro `must be an instance of mixed` em `api/error_log`); basta reaplicar o PHP 8.3 no MultiPHP Manager.

**Atenção:** o token dá acesso à conta cPanel inteira. Nunca commitar; revogar no cPanel se vazar.

A publicação requer a API HTTPS do cPanel para confirmar o domínio e o diretório efetivo.

## Publicar

```
npm run build     # valida dados, gera out/ e out/.htaccess
node scripts/deploy.mjs --conferir  # confere domínio, diretório e MultiPHP sem publicar
npm run deploy    # envia out/ pela API do cPanel (HTTPS); não apaga arquivos do servidor
```

O deploy **não apaga** nada no servidor, para preservar `api/config.php` e o banco. Páginas removidas da base continuam no servidor até serem apagadas à mão.

## Histórico do servidor em 23/11/2026
- Raiz: `/home/soldamonitorproc/smdcode.soldamonitorpro.com.br` · PHP ea-php83 · AutoSSL ativo.
- `api/config.php` criado com `admin_token` aleatório e `data_dir` = `/home/soldamonitorproc/smdcode-data` (fora da pasta pública). O token do relatório está em `admin-token.local.txt` (fora do git).
- Contas FTP `deploy@` e `publicar@` excluídas em 23/11/2026 (FTP sem TLS; deploy é pela API).
- E-mail: encaminhador `contato@smdcode.soldamonitorpro.com.br` → equipe (cPanel → Encaminhadores). Sem registro MX próprio; a entrega usa o registro A do subdomínio (mesmo servidor).

## Ativar a IA e o conteúdo automático
`npm run ativar` (depois do deploy): grava a chave de `ia-chave.local.txt` em `api/config.php` e instala o cron `*/5` do `api/cron.php` pela API do cPanel. Opcional em `api/config.php`: `conteudo_limite_mensal_usd` (padrão 40). Ver [CONTEUDO.md](CONTEUDO.md).

## Conferir depois do deploy
- `https://smdcode.soldamonitorpro.com.br/` responde 200 e `http://` redireciona para `https://`.
- `/codigo-smd/J3Y` redireciona (301) para `/codigo-smd/j3y/`.
- `/sitemap.xml` e `/robots.txt` abrem.
- `/api/data/` e `/api/config.php` respondem 403/404.
- Enviar um e-mail de teste na `/pro/` e baixar `/api/relatorio.php?token=…&tipo=espera`.
- `npm run deploy` já avisa o Bing/Yandex pelo IndexNow (`scripts/indexnow.mjs`; chave pública em `public/<chave>.txt`). Esperado: `IndexNow: 200` ou `202`.

## Buscadores
- **Google Search Console:** propriedade `https://smdcode.soldamonitorpro.com.br/` (prefixo de URL), verificada automaticamente pelo DNS do domínio principal; sitemap enviado em 23/11/2026. Na migração: nova propriedade + "Mudança de endereço".
- **Bing/Yandex:** IndexNow a cada deploy. O Bing Webmaster Tools (painel com relatórios) é opcional: entrar com conta Microsoft e importar do Search Console.

## Variáveis de build

| Variável | Padrão | Uso |
|---|---|---|
| `NEXT_PUBLIC_SITE_URL` | `https://smdcode.soldamonitorpro.com.br` | URL canônica, sitemap, robots, JSON-LD |
| `NEXT_PUBLIC_CONTACT_EMAIL` | `contato@smdcode.soldamonitorpro.com.br` | Contato nas páginas Sobre e Privacidade. É um encaminhador do cPanel para a equipe; recriar no novo domínio na migração |
| `NEXT_PUBLIC_ML_AFFILIATE`, `NEXT_PUBLIC_SHOPEE_AFFILIATE` | vazio | Parâmetros de afiliado |

## Migração para domínio próprio

1. Registrar o domínio e apontá-lo para a hospedagem (ou adicioná-lo no cPanel).
2. Build com `NEXT_PUBLIC_SITE_URL=https://NOVO-DOMINIO npm run build` e deploy na raiz do novo domínio. Copiar `api/config.php` e o SQLite (`data_dir`).
3. No subdomínio antigo, trocar o `.htaccess` por um redirecionamento 301 de tudo:
   ```
   RewriteEngine On
   RewriteRule ^(.*)$ https://NOVO-DOMINIO/$1 [R=301,L]
   ```
4. Search Console: feito em 01/12/2026 (ver o topo deste arquivo).
5. Manter o redirecionamento ativo por pelo menos 12 meses.
