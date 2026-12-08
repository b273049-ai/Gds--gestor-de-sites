---
name: multi-tenant-audit
description: Verifica o isolamento entre empresas do GDS (Empresa A não vê, não edita e não apaga nada da Empresa B). Use ao criar ou alterar tela, ação ou consulta do painel da empresa, ou quando o dono perguntar se uma empresa consegue ver dados de outra.
---

# Auditoria multi-tenant do GDS

Leia `.claude/rules/multi-tenant.md`. O isolamento é **só na aplicação** (o PHP conecta como `postgres`).

1. **Leitura do código alterado:** cada consulta com `id` vindo do navegador tem `AND empresa_id = ?` com `empresa_id_atual()`? Inserções usam o `empresa_id` da sessão? Itens e JSON são conferidos contra o catálogo da empresa?
2. **Cenários obrigatórios** (já automatizados em `tests/seguranca.cjs`, seção Multi-tenant):
   - administrador; Empresa A; Empresa B; sem sessão; usuário limitado (funcionário da A) e usuário desativado;
   - A tenta, por URL direta e por POST manipulado: consultar, editar, excluir, ver agendamentos, ver configurações da B, mudar o próprio papel ou plano, abrir o admin;
   - usuário desativado ou empresa suspensa → sessão encerrada.
3. **Tela ou parâmetro novo:** acrescente o nome do parâmetro em `idsB` e a ação em `corpos` na varredura. Se a tela tiver URL de detalhe, acrescente-a em "URLs diretas com IDs da B".
4. **Rode** `tests/ambiente/subir.sh && node tests/seguranca.cjs`. A varredura compara a impressão digital **por tabela** de todos os registros da B antes e depois.
5. Falha → corrija **a origem** (a consulta sem filtro), não a tela. Registre em `HISTORICO_DE_CORRECOES.md`.
