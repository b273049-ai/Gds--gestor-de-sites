# Regras de publicação (Hostinger) do GDS

- Fluxo normal (regra 11 do CLAUDE.md): testes aprovados → commit e push → comparar o tamanho ao vivo com a versão anterior no Git → `.claude/scripts/publicar-hostinger.sh` → verificar no ar.
- **Se o tamanho ao vivo for diferente do Git, pare e avise.** Alguém mexeu no servidor (aconteceu com a migração 47). Junte as versões, nunca sobrescreva.
- Nunca envie `config/`, `uploads/`, `.env` nem backups. Ordem: `sql/` e `assets/` antes dos PHP que dependem deles.
- Mudou cabeçalho de segurança? Depois de publicar, confira com `curl -sI` que o cabeçalho chegou: o CDN `hcdn` da Hostinger acrescenta o próprio CSP (`upgrade-insecure-requests`) e é preciso confirmar que não descarta o do PHP.
- Tarefa de auditoria ou de segurança em que o dono pediu "não publicar": não publique. Deixe no Git e pergunte no fim.
- O push no branch de trabalho dispara `.github/workflows/hostinger.yml`, que atualiza o branch `hostinger`. Não altere o workflow sem avisar.
- **A Hostinger não puxa o branch `hostinger` sozinha** (sem deploy por Git, conferido em 2026-12-15): o que vai ao ar é só o que foi enviado pelo `publicar-hostinger.sh`.
- Banco de produção: migração aditiva vai junto com o código. Mudança de dados exige autorização. Depois de publicar mudança de banco, confira `get_advisors security`.
