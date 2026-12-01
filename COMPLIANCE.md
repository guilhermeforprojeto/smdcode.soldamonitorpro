# COMPLIANCE.md — Arquitetura de Conformidade Legal, Segurança Jurídica e LGPD

Este documento define como os requisitos fiscais, civis, trabalhistas, do Marco Civil da Internet e da LGPD são implementados no código, no banco de dados multi-tenant e na infraestrutura do SaaS.

> **Trava Operacional de Clonagem:** Os ambientes originais analisados permanecem estritamente em **Modo Somente Leitura**. Nenhuma requisição de escrita (`POST`, `PUT`, `PATCH`, `DELETE`), submissão de formulário ou disparo externo é executada nos sistemas de origem.

---

## 1. Matriz de Retenção Legal e Imutabilidade

Todo arquivo armazenado em Object Storage (MinIO local / S3 ou Cloudflare R2 em produção) e seus metadados em banco seguem políticas parametrizáveis por categoria, isoladas por `tenant_id`:

| Categoria (`retention_category`) | Prazo Mínimo Padrão | Base Legal | Regra Técnica no Sistema |
| :--- | :--- | :--- | :--- |
| `FISCAL_XML` (NFS-e, NF-e, CT-e, eventos, cancelamentos, recibos SPED/EFD-Reinf) | **6 anos** (5 anos a partir de 1º de janeiro do ano seguinte + ano corrente) | CTN, arts. 173 e 174 | Armazenamento obrigatório do **XML original assinado digitalmente** (nunca apenas PDF/DANFE). Bloqueio de `hard delete` e suporte a *Object Lock (WORM)*. |
| `DIGITAL_PROTOCOL` (Protocolos, trilhas de entrega e recibos) | **10 anos** | Código Civil, art. 205 | Tabelas `append-only` (bloqueio de `UPDATE`/`DELETE` via trigger) + preservação do hash SHA-256 original. |
| `GED_DP_SST` (Folha, holerites, PPP, LTCAT, ASO, atestados) | **20+ anos / Indeterminado** | Legislação Trabalhista e Previdenciária | Flag `auto_purge_disabled = true` por padrão; acesso restrito via RBAC setorial com log de leitura. |
| `GED_GERAL` (Contábil, Societário, Financeiro) | **10 anos** (parametrizável por pasta) | Código Civil / Societário | Exclusão lógica (`soft delete`) apenas por administrador do tenant, respeitando travas de litígio (`legal_hold`). |
| `ACCESS_LOGS` (Autenticação, sessão, impersonate) | **13 meses** | Marco Civil da Internet, art. 15 (mín. 6 meses + margem judicial) | Gravação segregada de logs de debug, contendo IP, porta lógica de origem, UTC timestamp e User-Agent. |

---

## 2. Protocolo Digital com Força Probatória

Implementado em conformidade com a MP 2.200-2/2001, Lei 14.063/2020 e art. 422 do CPC para comprovação pericial de entrega de guias e obrigações:

1. **Imutabilidade em Banco (`append-only`):** A tabela `protocol_events` possui trigger nativa impedindo `UPDATE` e `DELETE` mesmo pela aplicação.
2. **Integridade Matemática:** Cálculo do `sha256_hash` do binário exato no upload e nova verificação no momento do download pelo destinatário.
3. **Individualização em CGNAT:** Captura obrigatória de `remote_ip` e `remote_port` (porta lógica TCP de origem repassada pelo proxy reverso).
4. **Sincronismo Temporal:** Timestamps gravados em UTC (`TIMESTAMPTZ`) com fuso original do evento, exigindo servidor sincronizado via NTP (`pool.ntp.br`).
5. **Rastreio Ponta a Ponta:** Gravação do payload bruto assinado dos webhooks de provedores de e-mail e WhatsApp (`SENT`, `DELIVERED`, `READ`, `DOWNLOADED`, `FAILED`).
6. **Dossiê / Certidão de Protocolo:** Endpoint de exportação em PDF e JSON contendo metadados do documento, hash SHA-256, cadeia cronológica de eventos (IP + porta lógica + User-Agent) e código de verificação.

---

## 3. Cofre de Certificados Digitais A1 (`.pfx` / `.p12`)

- **Criptografia Autenticada:** Certificados e senhas são cifrados via **AES-256-GCM** com IV único de 96 bits e tag de autenticação de 128 bits antes da persistência.
- **Isolamento de Chaves:** Chave mestra (`CERT_VAULT_MASTER_KEY`) carregada exclusivamente via ambiente seguro (local) e interface abstrata `KeyManagementProvider` pronta para AWS KMS / HashiCorp Vault em produção.
- **Processamento Efêmero em RAM:** O buffer descriptografado existe apenas durante o handshake mTLS ou assinatura XMLDSig (Portal Nacional NFS-e, prefeituras, EFD-Reinf) e é sobrescrito (`buffer.fill(0)`) imediatamente no bloco `finally`.
- **Bloqueio Total de Extração:** Não existe rota de API nem botão de interface (nem para Super Admin) que retorne o binário `.pfx` ou a senha em texto claro. Operações permitidas: upload/substituição, leitura de metadados públicos (CNPJ titular, emissor, validade) e revogação/exclusão auditada.

---

## 4. Governança LGPD Multi-Tenant e RBAC Sensível

- **Isolamento Multi-Tenant:** Toda query operacional exige filtro estrito por `tenant_id` (reforçado por Row-Level Security / middleware de escopo).
- **Papéis Legais (LGPD):**
  - **Escritório Contábil Assinante:** Controlador dos dados das empresas-clientes e respectivos colaboradores/sócios.
  - **Plataforma SaaS:** Operadora dos dados operacionais contábeis; Controladora apenas dos dados cadastrais/financeiros do próprio escritório assinante.
- **RBAC Setorial no GED:** Pastas classificadas como `DP_SST` bloqueiam listagem, busca e download por usuários dos perfis `FISCAL`, `CONTABIL`, `SOCIETARIO` ou `FINANCEIRO` sem permissão explícita, gerando evento em `sensitive_data_access_logs` a cada visualização/download.
- **Gestão de Consentimento e Contratos (Super Admin):** Versionamento de Termos de Uso, Política de Privacidade e DPA. Novos logins ficam retidos em tela de aceite quando há versão obrigatória pendente, gravando `sha256_document_hash`, `remote_ip`, `remote_port` e `accepted_at`.
- **Restrição de IA / Terceiros:** Proibido trafegar XMLs, CPFs, folhas ou documentos do GED em APIs externas sem contrato de confidencialidade e política *zero-data-retention / no-training*.

---

## 5. Offboarding Legal, Portabilidade e Expurgo Pós-Cancelamento

Fluxo automatizado para encerramento contratual seguro:

1. **Cancelamento → `EXPORT_QUARANTINE` (Padrão: 60 dias):**
   - Suspende capturas automáticas, novos uploads e disparos.
   - Mantém acesso de leitura e habilita o botão de **Portabilidade Integral (Takeout)** para o Admin do Escritório e Super Admin.
2. **Worker de Portabilidade (`tenant_export_jobs`):**
   - Gera arquivo compactado estruturado contendo: `/xmls/{cnpj}/{ano-mes}/`, `/ged/{empresa}/{departamento}/`, `/protocolos/certidoes/` (PDF + JSON) e `/cadastros/` (JSON/CSV), além de manifesto `checksums.sha256`.
   - Registra log auditável de quem gerou e quem baixou o pacote.
3. **Expurgo Definitivo (`PURGED`):**
   - Executado apenas após o fim da quarentena **e** se `legal_hold = false`.
   - Remove objetos do storage e registros operacionais do `tenant_id`, preservando somente notas fiscais, faturas, contratos e logs legais obrigatórios do próprio SaaS.
   - Emite registro imutável em `tenant_purge_certificates` comprovando data, escopo e hash do lote eliminado.
