# Painel de gestão (`/admin/`)

Endereço: `{SITE.url}/admin/` (hoje https://smdcode.soldamonitorpro.com.br/admin/). Não é indexado (`X-Robots-Tag: noindex`) e não tem link no site.

## O que tem
- **Visão geral** (7 dias, 30 dias, 90 dias, 12 meses):
  - Visitas, páginas vistas e % no celular, com a projeção mensal contra a meta de 500 visitas/mês no 6º mês.
  - Buscas, quantas ficaram sem resultado, cliques em "onde comprar" (CTR, meta ≥ 15%) e inscrições no Pro (conversão, meta ≥ 3%). Os cartões ficam verdes quando a meta é atingida.
  - Gráfico de visitas por dia.
  - Tabelas: **buscas sem resultado** (fila de curadoria: os códigos que faltam na base), mais buscados, páginas mais vistas, origens das visitas, cliques por código e loja, aparelho.
  - Cada bloco exporta um CSV (`;`, UTF-8 com BOM, abre direto no Excel).
  - "Não contar minhas visitas neste navegador": grava `localStorage.smd_ignorar = "1"`, que o analytics respeita.
- **Lista de espera:** total e perfis, busca por e-mail, CSV do período ou completo e **exclusão** (pedido LGPD), com confirmação e token CSRF.

- **Conteúdo**: agenda (ligar/pausar, páginas por dia, janela de horário, publicar sozinho ou revisar), "Criar a próxima agora", páginas criadas com prévia/publicar/tirar do ar/rejeitar, fila de pautas (pôr códigos na frente, tentar de novo), histórico e custo do mês. Ver [CONTEUDO.md](CONTEUDO.md).
- **Reportes**: o que os visitantes mandam pelo "Reportar um problema" (rodapé de todas as páginas, link "Viu algo errado?" em cada página de código, e a página `/reportar/` para quem está sem JavaScript). Cada reporte mostra assunto, texto, página, aparelho e tela, e-mail se a pessoa quis resposta e o print, se ela autorizou guardar. Dá para mudar a situação (novo, em análise, resolvido, descartado), anotar e excluir. O número de novos aparece no menu. Os prints são apagados sozinhos depois de 90 dias. Sem IP nem dados do navegador.
- **IA e custos**: se a IA está ligada, o gasto do mês, o custo real por foto e por página (depois dos primeiros usos), o que funciona sem IA, a tabela de custos estimados, as travas de gasto, o passo a passo para ligar e como gastar menos.

## Acesso e segurança
- Login só com senha. O hash bcrypt fica em `api/config.php` (`admin_password_hash`), no servidor e fora do git.
- Sessão em cookie `smdadm`: `HttpOnly`, `Secure`, `SameSite=Strict`, válido só em `/admin/`. Expira após 8 h sem uso.
- 5 senhas erradas em 15 minutos bloqueiam o login por 15 minutos. O bloqueio é global: não guardamos IP.
- O painel envia CSP, `X-Frame-Options: DENY` e `Cache-Control: no-store`.
- O relatório antigo por token (`/api/relatorio.php?token=…`) continua funcionando para automações.

## Definir ou trocar a senha
```
npm run admin:senha                      # gera uma senha aleatória
npm run admin:senha -- "senha escolhida" # mínimo 12 caracteres
```
O script gera o hash com o PHP local, grava em `api/config.php` no servidor pela API do cPanel (as mesmas credenciais do deploy) e salva a senha em `admin-senha.local.txt`, que fica fora do git.

## Arquivos
- `public/admin/index.php`: o painel inteiro (login, visão geral, lista, CSV). Usa `public/api/_db.php`.
- `scripts/admin-senha.mjs`: define a senha.
- `scripts/postbuild.mjs`: `DirectoryIndex index.html index.php` e o 301 de `/admin` para `/admin/`.

## Próximos passos (fora desta versão)
- Editor de códigos (formulário que gera o JSON de `data/codigos/`). Como o site é estático, precisa de build e deploy a cada mudança, por exemplo pelo GitHub Actions.
- Mais de um usuário, cada um com a própria senha.
