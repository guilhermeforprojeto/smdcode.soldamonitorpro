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
- **Usuários**: quem tem acesso, situação (convite enviado, ativo, desativado), último acesso e computadores confiáveis; convidar, reenviar convite, desativar e desconectar aparelhos.
- **IA e custos**: se a IA está ligada, o gasto do mês, o custo real por foto e por página (depois dos primeiros usos), o que funciona sem IA, a tabela de custos estimados, as travas de gasto, o passo a passo para ligar e como gastar menos.

## Acesso e segurança
- **Verificação em 2 etapas pelo app autenticador** (Google Authenticator, Microsoft Authenticator etc., TOTP de 6 dígitos a cada 30 s). Depois de entrar, quem ainda não configurou vai para **2 etapas** (`/admin/?v=seguranca`): instala o app, lê o QR code (gerado no navegador por `/admin/qrcode.js`; o segredo não passa por terceiros) ou digita a chave, confirma com um código e guarda os **8 códigos de recuperação** (cada um vale uma vez; só o hash fica no banco). Dá para adiar só naquela sessão. Com o app ativo, o login pede o código do app e **não manda e-mail**; "Receber código por e-mail" continua como reserva. Perdeu o celular: código de recuperação, ou outro administrador usa **reiniciar app** na aba Usuários.
- **Usuários próprios**, convidados por e-mail. Cada um entra com e-mail, senha (mín. 10 caracteres, hash bcrypt no SQLite) e um **código de 6 dígitos** que chega por e-mail (vale 10 min, 5 tentativas, no máximo 5 códigos a cada 15 min).
- **"Confiar neste computador"** no passo do código: o navegador fica 14 dias sem pedir código e a sessão dura os mesmos 14 dias. Sem marcar, o cookie some ao fechar o navegador e a sessão expira em **12 horas** no servidor.
- **Esqueci a senha:** link por e-mail que vale 1 hora (no máximo 3 a cada 15 min). A resposta é a mesma para e-mail cadastrado ou não. Trocar a senha encerra todas as sessões e os computadores confiáveis daquele usuário.
- **Convite:** link que vale 7 dias e só funciona uma vez. Pela aba **Usuários** (convidar, reenviar convite, desativar, reativar, desconectar aparelhos) ou pela linha de comando: `npm run admin:convidar -- email@exemplo.com "Nome"` (usa o `admin_token` de `admin-token.local.txt`).
- **Senha única antiga** (`admin_password_hash` em `api/config.php`): só vale enquanto ninguém criou a senha pelo convite; depois disso o login é só por usuário.
- Sessões, códigos, convites e computadores confiáveis ficam no SQLite só como hash (sha256); os cookies (`smdadm_s`, `smdadm_d`, `smdadm_2fa`) são `HttpOnly`, `Secure`, `SameSite=Lax` e valem só em `/admin/`. Não depende da coleta de sessões do PHP.
- 8 erros (senha ou código) em 15 minutos bloqueiam o login por 15 minutos. O bloqueio é global: não guardamos IP.
- E-mails saem por **SMTP** (a hospedagem desativa o `mail()` do PHP) pela conta `nao-responda@<domínio do site>`, criada e gravada em `api/config.php` (`smtp`, `mail_from`) por `npm run email:configurar` (senha aleatória, só no servidor). Em teste local, `mail_log` no config grava os e-mails num arquivo em vez de enviar.
- O painel envia CSP, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer` e `Cache-Control: no-store`.
- O relatório antigo por token (`/api/relatorio.php?token=…`) continua funcionando para automações.

## Arquivos
- `public/admin/index.php`: o painel inteiro (telas de entrada, abas, CSV).
- **Trocar segredos** (`npm run segredos:trocar -- /home/USUARIO/pasta1 ...`, com `MSYS_NO_PATHCONV=1` no Git Bash): gera `admin_token` e senha do SMTP novos, grava em `api/config.php` de cada pasta e o token em `admin-token.local.txt`. Depois, `POST /admin/?api=reiniciar_acessos` (com o token novo) tira o app autenticador de todos e derruba sessões e "confiar neste computador": cada um entra de novo e configura o app. Senhas continuam.
- `scripts/reportes.mjs` (`npm run reportes`): triagem dos reportes em texto curto: listar (`--todos` inclui fechados), `print ID` (baixa para `reportes-prints.local/`), `analise|resolver|descartar ID "nota"`, e `ocr [dias]` (acerto da leitura grátis da foto). Usa a API do painel com `X-Admin-Token`: `/admin/?api=reportes|reporte|print|ocr|buscas|fila|avisar|convidar` (`avisar` = POST `{para[], assunto, linhas[]}`, e-mail operacional pelo SMTP do site, até 5 destinatários e 20 avisos por dia, tabela `aviso_log`; `buscas` = o que foi buscado, sem resultado primeiro; `fila` = peças buscadas sem resultado, com o PDF achado nos fabricantes, para o painel local da coleta); sem token válido responde 404.
- `public/api/_auth.php`: usuários, sessões, código por e-mail, convites, computadores confiáveis.
- `public/api/_mail.php`: envio de e-mail e modelo HTML.
- `scripts/email-configurar.mjs`: cria a conta de envio no cPanel e grava o SMTP no servidor.
- `scripts/admin-convidar.mjs`: convite pela linha de comando. `scripts/admin-senha.mjs`: senha única antiga (legado).
- `scripts/postbuild.mjs`: `DirectoryIndex index.html index.php` e o 301 de `/admin` para `/admin/`.

## Próximos passos (fora desta versão)
- Editor de códigos (formulário que gera o JSON de `data/codigos/`). Como o site é estático, precisa de build e deploy a cada mudança, por exemplo pelo GitHub Actions.
- Mais de um usuário, cada um com a própria senha.
