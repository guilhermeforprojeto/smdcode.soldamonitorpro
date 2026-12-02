# Segurança do ConsultCIBR

## Registro histórico de 01/12/2026

Escopo: chave da IA, exposição de arquivos no ar, painel `/admin/`, APIs PHP, segredos no git e no build.

## Chave da API da Anthropic
- Criada em 01/12/2026 no console (nome `consultcibr-servidor`, validade até 01/12/2027, saldo de US$ 100). **Renovar antes do vencimento**, senão a IA para sem aviso.
- Fica só em `api/config.php` no servidor (gravada por `npm run ia:chave`, pela API do cPanel em HTTPS). O arquivo local `ia-chave.local.txt` é esvaziado depois (está no `.gitignore`).
- Verificado: `git grep` e o histórico do git não têm a chave; `out/` (o que é publicado) não tem a chave; `api/config.php` responde 403 no ar.
- O servidor nunca devolve a chave: `identificar.php?status=1` só diz `{"ativa":true}`; erros da API vão para o `error_log`, não para a resposta.
- Teto de gasto: `ia_limite_mensal_usd` = 80 no `config.php` (para a IA ao atingir). Segunda trava no console da Anthropic (feita em 01/12/2026): limite de gastos da organização em US$ 100/mês (era US$ 500), além do saldo pré-pago.

## Exposição no ar (testado)
Respondem 403: `api/config.php`, `config.example.php`, `_ia`, `_db`, `_auth`, `_conteudo`, `data/` (banco SQLite, fotos), `vendor/`, `.htaccess`, `.git`. Respondem 404: `deploy.config.json`, `ia-chave.local.txt`, `package.json`, `scripts/`, `data/`, `docs/`, `CHANGELOG.md`. `api/cron.php` só responde com o cabeçalho `X-Cron-Token`.
A resposta HTTP verificou o bloqueio de leitura direta. A localização efetiva do SQLite foi conferida separadamente em 02/12.

## Painel `/admin/`
- Login por convite, senha própria, código por e-mail, app autenticador (TOTP) e trava de falhas (8 por janela). Cookies `HttpOnly`, `SameSite=Lax`, `Secure`.
- CSRF em todos os formulários (`check_csrf`), consultas SQL com parâmetros, saída com `h()`; `d` e `v` vêm de lista fechada.
- Cabeçalhos: `nosniff`, `X-Frame-Options`, `Referrer-Policy`, HSTS e `Content-Security-Policy` (01/12/2026; `script-src` ainda com `unsafe-inline` porque o export do Next injeta scripts inline; worker em blob e WebAssembly liberados para o OCR). Testado: busca, identificar, worker blob e wasm sem violações.

## APIs
- SQL: parâmetros preparados; as poucas consultas com variável só interpolam datas geradas no servidor.
- Em 01/12 o download completo validava cada redirecionamento, enquanto a sondagem só conferia o destino final. A alteração de 02/12 unificou a validação e o limite de transferência.
- Abuso: `datasheet.php` (150 buscas novas por hora), `avisar.php` (120 pedidos por hora), IA (por minuto e teto mensal), honeypot nos formulários. Nada guarda IP.
- E-mail do aviso (`avisar.php`): exige o aceite; "novidades" é outro aceite, desmarcado. Todo e-mail leva o link de descadastro (`api/descadastrar.php`, assinatura HMAC do id do pedido, sem e-mail na URL; GET só mostra a confirmação, POST apaga todos os pedidos daquele e-mail) e o cabeçalho `List-Unsubscribe` com one-click.

## Achados e correções
- **Cron apontava para a pasta do domínio antigo** (`/home/.../smdcode.soldamonitorpro.com.br/api/cron.php`): o conteúdo automático do site novo nunca rodou. Corrigido em 01/12/2026 (linha nova para `consultcibr.arbeltec.com.br`). A linha antiga continua instalada e inofensiva; removida em 01/12/2026 (restam só o cron do site novo e os dois do outro sistema). `npm run cron:instalar` agora avisa sobre linhas de outra pasta.

## Revisão de 02/12/2026

Escopo autorizado pelo mantenedor: revisão defensiva do código PHP, painel, scripts de configuração, locks de dependências e recuperação. Foram lidos e instalados pelo instalador oficial os pacotes [seguranca-completa](https://github.com/guilhermeforprojeto/seguranca-com-ia/tree/main/skills/seguranca-completa) e [revisao-seguranca](https://github.com/guilhermeforprojeto/revisao-de-seguranca-com-ia/tree/main/skills/revisao-seguranca). O responsável de segurança implementou as correções. O coordenador responde pela revisão independente da versão integrada e pelo registro da publicação em HANDOFF.md.

| Controle | Implementação e evidência | Responsável |
| --- | --- | --- |
| Sessão e autorização | O painel exige sessão ou credencial da API conforme a operação. A nova senha consome o token de recuperação e revoga sessões, dispositivos, tokens irmãos e desafios pendentes numa transação SQLite. O código de segundo fator exige desafio vigente e consumo único. Um código TOTP já aceito não avança uma segunda vez. | Segurança, revisão pelo coordenador |
| Transporte de e-mail | Erros SMTP registram o código da resposta. Destinatário, assunto, comandos AUTH e corpo da mensagem foram retirados do diagnóstico. Falha de entrega invalida o desafio por e-mail. | Segurança |
| Imagens | Os receptores verificam tamanho e tipo real JPEG, PNG ou WebP e exigem aceite para guardar imagens. Um erro de escrita ou inserção aciona limpeza do arquivo parcial. Um erro de remoção de print vencido mantém a referência para nova tentativa. Os endpoints do painel recebem o ID do registro e verificam o formato do caminho. | Segurança |
| PDF externo | Sondagem e download integral validam HTTPS, porta 443, domínio permitido e resolução IPv4 pública a cada salto. A sondagem lê até 1 KiB, o download só aceita transferência completa até 20 MiB. A sondagem aplica as regras de robots dos destinos. Erro temporário ao consultar regras não é gravado como ausência de PDF. | Segurança e coleta |
| Segredos e armazenamento | O carregador PHP e os quatro utilitários operacionais usam a mesma precedência de configuração. No cPanel a listagem da pasta pai confirmou o formato usado pelo seletor de diretório. A configuração observada apontava `data_dir` fora da pasta pública. Fotos e prints usam as subpastas `fotos` e `reportes` desse diretório. | Coordenador e operador do cPanel |
| Dependências | `npm audit --omit=dev` retornou zero avisos. A consulta OSV ao nome e versão dos 15 pacotes do `server/composer.lock` retornou zero avisos. Gitleaks com redação integral encontrou zero segredos em 63 commits e no diff versionado examinado. | Segurança |
| Renovação da chave | O mantenedor deve renovar a chave da Anthropic **antes de 01/12/2027**, atualizar a configuração privada e verificar os consumidores de identificação e geração. Nenhuma renovação foi executada nesta revisão. | Mantenedor |

### Testes e limites da evidência

- `php scripts/test-seguranca.php` usa SQLite e transporte de e-mail em arquivo, num diretório temporário. Conferiu precedência do arquivo privado, gravação do banco no destino configurado, consumo único do desafio, troca única de senha e revogação de sessões, dispositivos e desafios pendentes.
- `node scripts/test-busca-painel.mjs` enviou um PNG com e sem consentimento num servidor PHP local. O painel autenticado devolveu os bytes originais do print autorizado. Sem consentimento ou sem token, a API de download respondeu 404. Duas entradas de imagem inválidas receberam 422.
- O teste do seletor cPanel confirmou config privada, fallback legado e interrupção em caso de erro de listagem. O coordenador confirmou os nomes dos campos na API real em leitura.
- Em Windows, a sondagem real do LM358 da TI recebeu HTTP 206 com 1.024 bytes e assinatura PDF. O download integral leu 4.150.801 bytes. O limite reduzido de 1.024 bytes para o download integral recusou o arquivo grande. O PDF só foi selecionado após conferir o robots.txt. Nenhuma chamada paga de IA foi necessária.
- A escrita real no cPanel, a posição definitiva do config.php e o recebimento de mensagem por destinatário controlado são evidências operacionais da publicação. Consulte o estado integrado em HANDOFF.md.

### Transferência e recuperação da configuração

1. Confirme o document root da aplicação no cPanel e o caminho absoluto efetivo de `data_dir`. Na observação inicial de 02/12 a pasta irmã `<document-root>.private` ainda não existia. A configuração legada ficava em `<document-root>/api/config.php`. Preserve config, permissões e regras de acesso em cópia restrita fora do diretório publicado. Faça o inventário pelos nomes e tamanhos, sem imprimir segredos.
2. Implante o carregador PHP compatível. Os utilitários `admin-senha.mjs`, `ia-chave.mjs`, `email-configurar.mjs` e `segredos-trocar.mjs` usam `scripts/config-diretorio.mjs` para selecionar o mesmo diretório. O deploy de arquivos estáticos exclui `api/config.php` do pacote. Uma falha de listagem interrompe o utilitário antes da gravação.
3. Prepare uma pasta temporária **fora** do document root, no mesmo sistema de arquivos, com acesso exclusivo ao usuário do PHP (por exemplo, 0700 na pasta e 0600 no arquivo se o PHP executar com o mesmo dono). Copie config.php e confirme equivalência e leitura pelo processo PHP. Revise referências relativas `__DIR__` antes da transferência, em especial `data_dir`. Preserve o caminho efetivo do banco, das fotos e dos reportes.
4. Ative por renomeação da pasta temporária completa para `<document-root>.private`. A presença dessa pasta seleciona o config privado. Uma pasta privada incompleta interrompe o carregamento PHP. Confira seleção, permissões, funcionamento do painel, acesso às fotos autorizadas, estado da IA e leitura do cron. A remoção do arquivo público depende da verificação do destino e de uma cópia recuperável da configuração.
5. Para reverter, restaure primeiro o config legado protegido, preservando o `data_dir` efetivo. Renomeie a pasta privada para um nome de recuperação **fora** do document root. Confira painel, registros e acessos às fotos. As mudanças de autenticação só invalidam credenciais temporárias. Após reversão do código, o usuário pode autenticar-se novamente.
6. Se o banco precisar mudar de lugar, suspenda escritas do site e do cron durante a troca. Prepare uma cópia consistente com a SQLite Backup API ou `VACUUM INTO`, faça backup separado das fotos e reportes e confira `PRAGMA integrity_check`, contagens e amostra de anexos em uma restauração isolada. Troque `data_dir` apenas após essa conferência. Para voltar após novas escritas, reconcilie os registros produzidos desde a troca antes de apontar para a cópia anterior. O coordenador registrou em 02/12 uma restauração do SQLite de 454.656 bytes, sem WAL presente.

### Correspondência com COMPLIANCE.md

| Seção do documento | Evidência encontrada no ConsultCIBR |
| --- | --- |
| 1. Retenção e imutabilidade | O projeto usa SQLite e diretório de imagens. O código de reportes limpa até 50 prints com mais de 90 dias quando recebe novo reporte. Impressão, foto e texto têm ciclos diferentes. As tabelas fiscais e as categorias de object storage citadas no documento não aparecem no esquema do ConsultCIBR. |
| 2. Protocolo digital | Os eventos de busca, clique e envio servem ao catálogo. O esquema examinado não contém a tabela de protocolos nem cadeia de entrega de guias. |
| 3. Certificados A1 | As rotas e a configuração examinadas não implementam cofre A1 ou assinatura de XML fiscal. |
| 4. Governança e acesso | Há controle administrativo, consentimento para imagens e pedidos de aviso e descadastro assinado. O catálogo é único. O esquema não define empresas isoladas por tenant ou setores de folha. |
| 5. Offboarding | Há exportação administrativa e descadastro de avisos. Não há no escopo atual cancelamento de empresa, migração de acervo contábil nem cobrança de assinatura. |

O documento de origem conserva sua trava de somente leitura. Esta matriz relaciona afirmações técnicas ao repositório. O mantenedor responde pelas decisões de retenção e de produto que exigirem definição jurídica ou comercial.

### Ativação no destino em 02/12

O PHP de produção confirmou o carregamento de `/home/soldamonitorproc/consultcibr.arbeltec.com.br.private/config.php`. A pasta tem permissão 0700 e o arquivo 0600. A configuração anterior foi arquivada fora da raiz pública após comprovar equivalência. O SQLite e as fotos mantiveram o mesmo diretório externo. O banco passou em quick_check. Painel autenticado e consulta de status da IA funcionaram após a mudança. O caminho do backup e a sequência de recuperação estão em docs/HANDOFF.md.

### Revisão independente da integração em 02/12

A frente de dados revisou em leitura o código integrado de autenticação, anexos e deploy, sob coordenação do mantenedor desta entrega. A revisão encontrou a construção de links de conta com cabeçalhos da requisição, a disputa pela última vaga nos limites operacionais e falhas no empacotamento e na confirmação do deploy.

- Recuperação e convite passaram a usar a origem HTTPS canônica do ConsultCIBR ou a origem HTTPS configurada. Os testes conferiram os links gerados no transporte de correio local.
- A reserva atômica de reportes e avisos foi exercitada em quatro servidores PHP e um SQLite temporário. Oito pedidos pela última vaga resultaram em uma aceitação e sete HTTP 429 em cada rota. Os totais terminaram em 30 reportes/h e 20 avisos/dia.
- O publicador usa a API HTTPS do cPanel, confirma a raiz do domínio e o handler PHP e exige retorno positivo da extração. O pacote fica acima da raiz pública. Configuração local e dados privados são excluídos, com inclusão explícita de api/data/.htaccess e dos artefatos base-codigos.json e casca.json gerados pelo build. A regressão em scripts/test-publicacao.mjs conferiu o conteúdo real do arquivo compactado e respostas simuladas da hospedagem. Em produção, o modo --conferir verificou domínio e MultiPHP por leitura.
