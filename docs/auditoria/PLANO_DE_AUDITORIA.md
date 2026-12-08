# Plano de auditoria do GDS

Plano usado na auditoria de 2026-12-02 e procedimento padrão para as próximas.
Skills: `security-audit`, `api-audit`, `multi-tenant-audit`, `qa-testing` e `regression-testing`.

## Escopo
- **Incluído:**
  - código `gds/` (painéis, site público, APIs, includes, migrações);
  - banco Supabase (só metadados: RLS, permissões, alertas, logs);
  - produção (só GET de leitura em URLs públicas);
  - dependências do `whatsapp-conector`.
- **Excluído** (sem autorização ou sem credenciais):
  - ataques contra terceiros;
  - testes destrutivos em produção;
  - leitura de dados pessoais de produção;
  - pagamentos reais no Mercado Pago, envio real de WhatsApp, chamadas reais às IAs.

## Etapas (ordem seguida)
1. Inspecionar o repositório inteiro → `INVENTARIO_TECNICO.md`.
2. Mapear arquitetura, APIs, banco e integrações.
3. Identificar riscos, por prioridade:
   - isolamento entre empresas;
   - autenticação e sessão;
   - exposição do banco;
   - mesma origem entre os sites e o painel;
   - webhooks;
   - uploads;
   - credenciais.
4. Regras permanentes (`CLAUDE.md` e `.claude/rules/*`) e skills.
5. Infraestrutura de testes (`tests/`).
6. Auditoria de segurança, estática e dinâmica.
7. Testes funcionais e multi-tenant.
8. Correções (as que alteram produção só com autorização).
9. Rodar tudo de novo, do zero.
10. Relatórios.

## Procedimento por vulnerabilidade (Fase 8)
1. Registrar o problema (ID V-NN) em `RELATORIO_DE_VULNERABILIDADES.md`.
2. Arquivo e linha.
3. Causa raiz.
4. Risco (CRÍTICO, ALTO, MÉDIO ou BAIXO).
5. Impacto.
6. Solução proposta.
7. Implementação.
8. Teste de reprodução em `tests/` que **reprova no código antigo**: cópia em `git worktree` servida na porta 8091 (veja a skill `regression-testing`).
9. Rodar o teste: tem que passar no código novo.
10. Regressão completa: `seguranca.cjs` + `funcional.cjs`, a partir de um banco limpo.
11. Efeitos colaterais: prévia, Estúdio, sites, formulários e responsividade.
12. Registrar em `HISTORICO_DE_CORRECOES.md`. O que não foi corrigido vai para `PENDENCIAS.md`.

## Ferramentas e por que foram escolhidas
- **Playwright e Node** (já instalados no ambiente e usados pelo `qa-site.cjs`): testes HTTP e navegador real (XSS, CSP, sandbox, postMessage).
- **PHP CLI e Postgres local:** ambiente descartável idêntico ao de produção no esquema (`schema_postgres.sql` mais as 49 migrações).
- **`npm audit`:** dependências do conector.
- **Conector do Supabase:** alertas de segurança e metadados (`get_advisors`, `pg_class`, `has_table_privilege`, logs).
- **Não instalado:**
  - PHPUnit e Composer: o projeto proíbe Composer sem aprovação, e o Playwright cobre os fluxos;
  - OWASP ZAP: precisaria de alvo autorizado, e a varredura automática contra produção não foi autorizada. Pode ser rodado contra `127.0.0.1:8090` numa próxima rodada;
  - linter de PHP: não existe no projeto, e o `php -l` foi usado em todo arquivo alterado.

## Critério de saída
Zero reprovação nas duas suítes, duas rodadas seguidas. Toda vulnerabilidade corrigida ou registrada como pendência com motivo. Nada declarado "100% seguro".
