---
name: regression-testing
description: Regressão completa do GDS depois de corrigir bug ou falha de segurança ou de mudar código compartilhado (auth.php, site_render, fragmentos, migrações, CSS do painel). Garante que a correção não quebrou outra coisa e que a falha não volta.
---

# Regressão do GDS

1. **Teste de reprodução:** escreva o teste que expõe o problema e confirme que ele **reprova** no código antigo:
   ```bash
   git worktree add /tmp/gds_antes <commit-anterior>
   sed "s#realpath(__DIR__ . '/../../gds')#'/tmp/gds_antes/gds'#" tests/ambiente/router.php > /tmp/router_antes.php
   (cd /tmp/gds_antes/gds && . ../../tests/ambiente/env.sh 2>/dev/null; php -S 127.0.0.1:8091 /tmp/router_antes.php) &
   GDS_TESTE_URL=http://127.0.0.1:8091 node tests/seguranca.cjs   # precisa reprovar no caso novo
   ```
2. Aplique a correção e rode tudo do zero, de preferência duas vezes (para pegar instabilidade):
   ```bash
   tests/ambiente/subir.sh && node tests/seguranca.cjs
   tests/ambiente/subir.sh && node tests/funcional.cjs
   ```
3. Mudou cabeçalho, CSP ou sandbox? Confira os sites (contato e horários), a prévia no painel e o seletor do Estúdio (`tests/funcional.cjs` já cobre).
4. Mudou CSS ou JS? Suba o `?v=` e confira rolagem lateral em 390px.
5. Teste reprovado = parar. Nunca o desative. Se for falha do próprio teste, prove isso (como no caso da impressão digital agregada) e registre.
6. Limpe: `git worktree remove --force /tmp/gds_antes` e `pkill -f 127.0.0.1:8091`.
7. Anote em `docs/auditoria/HISTORICO_DE_CORRECOES.md`: antes (reprovou) → depois (aprovou).
