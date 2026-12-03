---
name: api-audit
description: Auditoria de uma API, webhook, ponte ou ação JSON do GDS (OWASP API Top 10). Use ao criar ou alterar endpoint em gds/api/, ações JSON de telas do painel, cron.php ou páginas públicas com token.
---

# Auditoria de API do GDS

Leia `.claude/rules/api-security.md`. Para o endpoint alvo, responda com evidência:

| Verificação | Como comprovar |
|---|---|
| Autenticação (sessão, chave ou assinatura) | requisição sem credencial → 302/401/403 |
| Autorização por papel | sessão `empresa` em API do admin → 403 |
| BOLA/IDOR | sessão da Empresa A com ID da Empresa B → nada muda (impressão digital por tabela) e nada vaza (`SEGREDO_B`) |
| Método HTTP | GET em ação de escrita → recusado |
| CSRF (painel) | POST sem `csrf_token` → 419/redirect, sem gravar |
| Validação de entrada | tipo, tamanho e lista de permitidos no servidor; valores extremos não quebram (sem warning) |
| Mass assignment | campos extras (`role`, `empresa_id`, `plano_id`, `status`) ignorados |
| Dados sensíveis na resposta | resposta sem hash, token ou chave |
| Webhook | assinatura com `hash_equals`; operação reconferida na fonte; idempotente |
| SSRF (se busca URL) | `127.0.0.1`, `10.x`, `169.254.169.254` e redirecionamento para interno são recusados |
| Limite de uso | formulário público passa por `site_eh_spam()`; login por e-mail e por IP |

Acrescente os casos em `tests/seguranca.cjs` (siga o formato `teste('api', ...)`), rode e anote o resultado.
