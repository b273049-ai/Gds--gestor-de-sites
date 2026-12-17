# Regras de testes do GDS

Ferramentas: Node + Playwright (já instalados) + PHP CLI + Postgres local. Não há PHPUnit nem Composer (decisão: não trocar a tecnologia).

```bash
tests/ambiente/subir.sh          # banco gds_teste recriado do zero + PHP em 127.0.0.1:8090 + dados fictícios
node tests/seguranca.cjs         # auth, CSRF, multi-tenant, XSS, isolamento, cabeçalhos, força bruta
node tests/funcional.cjs         # todas as telas sem erro de PHP, fluxos públicos, admin, Estúdio, responsivo
node .claude/skills/padrao-gds/qa-site.cjs "http://127.0.0.1:8090/empresa-a-teste"   # qualidade do site
```

- Os testes **só** rodam contra `127.0.0.1` (`lib.cjs` recusa outro endereço) e contra o banco `gds_teste` (`semear.php` recusa outro).
- Dados fictícios: Empresa A (agendamento), Empresa B (delivery, registros marcados `SEGREDO_B`), admin, funcionário da A e um lead com XSS.
- **Nunca** desative, pule ou afrouxe um teste para passar. Teste instável se investiga: a varredura multi-tenant já teve um falso alarme, causado pelo método de comparação e não pelo app, que foi documentado e corrigido no teste.
- Correção de falha de segurança precisa de um teste que **reprove no código antigo e passe no novo** (procedimento em `docs/auditoria/PLANO_DE_AUDITORIA.md`).
- No relatório final da tarefa, diga quais suítes rodaram e o resumo real (aprovado/reprovado/bloqueado). Os resultados JSON ficam em `tests/resultados/` (fora do Git).
