---
name: security-audit
description: Auditoria de segurança do GDS (PHP + Supabase + Hostinger). Use ao revisar segurança, antes de publicar mudança em login/autorização/API/upload/isolamento, ou quando o dono pedir "auditoria", "está seguro?", "pentest". Investiga, comprova com teste e documenta em docs/auditoria/.
---

# Auditoria de segurança do GDS

Regra principal: **não presuma, investigue, comprove e documente.** Leia antes `.claude/rules/security.md`, `multi-tenant.md` e `database.md`.

## Passos
1. **Inventário atual:** confira `docs/auditoria/INVENTARIO_TECNICO.md` e atualize-o se houver telas, APIs, tabelas ou integrações novas (`ls gds/admin gds/empresa gds/site gds/api`, `grep -c "CREATE TABLE" gds/sql/*`).
2. **Varreduras estáticas** (rápidas, mostram onde olhar):
   - telas sem papel: `for f in gds/admin/*.php; do grep -q "exigir_login('admin')" $f || echo $f; done` (o mesmo para empresa);
   - SQL interpolado: `grep -rnE "(query|prepare|exec)\(\"[^\"]*\\\$" --include=*.php gds`; cada caso precisa ser `(int)` ou lista fixa;
   - ID sem dono: `grep -nE "WHERE[^\"]*\bid ?= ?\?" gds/empresa/*.php | grep -v empresa_id`, e conferir o contexto;
   - saída sem escape: `grep -rnoE "<\?= ?\\\$[a-zA-Z_]+[^?]*\?>" gds | grep -v "e("`;
   - segredos: `grep -rnE "AIza|sk-|APP_USR-|EAA[A-Za-z0-9]{20}|eyJhbGci" --include=*.{php,js,ts,json} .` e `git log --all -S"<trecho>"`;
   - iframes de prévia sem `sandbox` e `contentDocument`: `grep -rn "<iframe\|contentDocument" gds`.
3. **Banco (Supabase, só metadados):** `get_advisors security` precisa dar 0 `rls_disabled_in_public`. Confira `has_table_privilege('anon', ...)`. Não leia dados pessoais.
4. **Produção (só GET de leitura):** `config/`, `includes/`, `sql/`, `.git`, `.env` e `.md` precisam dar 403. `curl -sI` no login, numa tela do painel e num site para conferir os cabeçalhos (HSTS, `frame-ancestors`, COOP, `connect-src`).
5. **Dinâmico local:** `tests/ambiente/subir.sh && node tests/seguranca.cjs && node tests/funcional.cjs`.
6. **Para cada falha:** siga o procedimento da Fase 8 (`docs/auditoria/PLANO_DE_AUDITORIA.md`). O teste de reprodução precisa reprovar no código antigo (`git worktree add /tmp/antes <commit>` servido na porta 8091) e passar no novo.
7. **Documente:** `RELATORIO_DE_VULNERABILIDADES.md`, `HISTORICO_DE_CORRECOES.md`, `PENDENCIAS.md` e `RELATORIO_DE_TESTES.md`.

## Limites
- Nada destrutivo, nada contra terceiros, nada em produção sem autorização (exceção: leitura de metadados e GET público).
- Não imprima valores de credenciais. Nunca declare o GDS 100% seguro.
