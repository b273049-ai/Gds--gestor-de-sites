---
name: qa-testing
description: Testes funcionais do GDS ponta a ponta (painel admin, painel da empresa, site público, formulários, Estúdio, responsividade). Use antes de dar uma tarefa por concluída, depois de qualquer mudança de comportamento, ou quando o dono pedir "testa tudo".
---

# QA funcional do GDS

1. `tests/ambiente/subir.sh`: banco do zero, dados fictícios, PHP em `127.0.0.1:8090`.
2. `node tests/funcional.cjs`:
   - todas as telas (admin, empresa de agendamento, empresa de delivery) sem erro ou warning de PHP;
   - site público, contato, anti-spam, horários, sitemap e robots;
   - suspensão e reativação, edição de empresa, seletor do Estúdio, rolagem lateral em 390px e 1366px.
3. Para a funcionalidade que você mexeu, verifique os 9 pontos: interface → dados enviados → validação → requisição → resposta → **persistência no banco** (`sql()` em `lib.cjs`) → permissões → tratamento de erro → resultado final. Acrescente um `teste('...')` em `tests/funcional.cjs`.
4. Página pública mexida: `node .claude/skills/padrao-gds/qa-site.cjs <url>` (sem ❌).
5. Funcionalidade que depende de serviço externo (pagamento real, envio de WhatsApp, IA real): registre como **bloqueada** com o motivo. Nunca como aprovada.
6. Relate o resumo real (aprovado/reprovado/bloqueado) e os arquivos de `tests/resultados/`.
