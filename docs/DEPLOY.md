# Deploy no cPanel

- Painel: https://cpanel.soldamonitorpro.com.br/
- Site: https://smdcode.soldamonitorpro.com.br

## Primeira vez (no cPanel)

1. **Domínios → Criar domínio** (ou "Subdomínios"): `smdcode.soldamonitorpro.com.br`. Anote a raiz do documento (ex.: `/home/USUARIO/smdcode.soldamonitorpro.com.br`).
2. **SSL/TLS Status → Run AutoSSL** para emitir o certificado do subdomínio.
3. **Contas FTP → Criar**: usuário só para este site, com diretório = raiz do documento do subdomínio.
4. **MultiPHP Manager**: PHP **8.1 ou superior** para o subdomínio. Confirme a extensão `pdo_sqlite` em "Select PHP Version → Extensions".
5. Depois do primeiro deploy, crie `api/config.php` no Gerenciador de Arquivos a partir de `api/config.example.php`, com um `admin_token` forte. Recomendado: `data_dir` fora do `public_html` (ex.: `/home/USUARIO/smdcode-data`).

## Credenciais locais

Crie `deploy.config.json` na raiz do repositório (está no `.gitignore`):

```json
{
  "host": "ftp.soldamonitorpro.com.br",
  "user": "deploy@smdcode.soldamonitorpro.com.br",
  "password": "********",
  "dir": "/",
  "secure": true
}
```

`dir` é relativo à pasta inicial da conta FTP. Se a conta FTP aponta para a raiz do subdomínio, use `/`.

## Publicar

```
npm run build     # valida dados, gera out/ e out/.htaccess
npm run deploy    # envia out/ por FTPS (não apaga arquivos do servidor)
```

O deploy **não apaga** nada no servidor, para preservar `api/config.php` e o banco. Páginas removidas da base continuam no servidor até serem apagadas à mão.

## Conferir depois do deploy
- `https://smdcode.soldamonitorpro.com.br/` responde 200 e `http://` redireciona para `https://`.
- `/codigo-smd/J3Y` redireciona (301) para `/codigo-smd/j3y/`.
- `/sitemap.xml` e `/robots.txt` abrem.
- `/api/data/` e `/api/config.php` respondem 403/404.
- Enviar um e-mail de teste na `/pro/` e baixar `/api/relatorio.php?token=…&tipo=espera`.
- Search Console e Bing Webmaster: adicionar a propriedade e enviar o sitemap.
