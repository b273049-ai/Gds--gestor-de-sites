# Controle de alterações do GDS

1. **Antes de mudar:** `git status` (preserve o que não é seu), leia os arquivos envolvidos e procure dependências e duplicações (`grep -rn`).
2. **Ponto de restauração** antes de mudança estrutural: commit ou branch. Nada de `git push --force` nem rebase em branch alheio.
3. **Nada direto em produção que não esteja no Git** (achado V-05). Se precisar corrigir no servidor com urgência, o mesmo conteúdo entra no Git na mesma tarefa.
4. **Cada correção:** registro do problema, causa raiz, risco, correção, teste que reprova antes e passa depois, regressão (as duas suítes) e anotação em `docs/auditoria/HISTORICO_DE_CORRECOES.md`.
5. O que não deu para corrigir vai para `docs/auditoria/PENDENCIAS.md` com o motivo, nunca fica escondido.
6. Commits em português, descritivos, sem credenciais (confira o `git diff --cached` antes) e sem identificador de modelo.
7. **Relatório final de toda tarefa:** o que mudou, o que foi testado (com o resultado real) e o que ainda precisa de atenção. Nunca diga "funciona" ou "seguro" sem evidência, e nunca diga que o GDS está 100% seguro.
