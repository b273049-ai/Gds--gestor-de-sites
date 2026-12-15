# Backup e recuperação do GDS

Atualizado em 2026-12-15 (missão definitiva, fase J). Fonte: plano lido da organização no Supabase (`free`) e a
documentação oficial <https://supabase.com/docs/guides/platform/backups>.

## Situação real hoje

| Item | Situação | Consequência |
|---|---|---|
| Banco (Supabase, projeto `nmaevrantsvvtjwgvzvn`, sa-east-1, Postgres 17) | Organização no **plano Free** | **Sem backup diário automático e sem PITR.** O Supabase só guarda backups diários a partir do plano Pro (7 dias); PITR é um adicional pago do Pro. |
| Código (`gds/`) | No Git (GitHub) | Recuperável a qualquer momento, desde que tudo esteja no Git (regra V-05). |
| Arquivos enviados (`gds/uploads/`) | Só na Hostinger | Dependem do backup da hospedagem (Hostinger → Arquivos → Backups). |
| Configuração com segredo (`gds/config/local.php`) | Só na Hostinger | Fora do Git de propósito. Guarde uma cópia offline segura. |

**RPO atual do banco: indefinido (sem backup não existe ponto de recuperação).** Este é o maior risco operacional
encontrado na missão. Não depende de código: é decisão de plano/procedimento do dono.

## O que fazer (escolha uma)

1. **Recomendado — Supabase Pro (US$ 25/mês):** backup diário automático com 7 dias de retenção.
   RPO ≤ 24 h. RTO: alguns minutos a 1 h (restauração pelo painel; o projeto fica fora do ar durante a restauração).
   PITR (RPO ≈ 2 min) custa ~US$ 100/mês a mais e exige compute Small — não compensa no volume atual.
2. **Sem custo — dump manual semanal (mínimo aceitável no Free):**
   ```bash
   # no computador do dono, com a senha do banco (Supabase → Project Settings → Database). Nunca cole a senha no chat.
   pg_dump "postgresql://postgres.nmaevrantsvvtjwgvzvn:SENHA@aws-0-sa-east-1.pooler.supabase.com:5432/postgres" \
     --no-owner --no-privileges -Fc -f gds-$(date +%F).dump
   ```
   Guarde o arquivo fora do computador (Drive/HD externo), com pelo menos as 4 últimas semanas.
   RPO ≤ 7 dias; RTO ≈ 1–2 h.

## Como restaurar (sem nunca sobrescrever produção às cegas)

1. Restaure **primeiro num banco novo** (outro projeto Supabase ou um Postgres local):
   `pg_restore --no-owner --no-privileges -d "postgresql://…banco-novo…" gds-AAAA-MM-DD.dump`
2. Confira contagens das tabelas principais (`empresas`, `usuarios`, `pagamentos_assinaturas`, `prospects`) e abra o
   painel apontando para esse banco (`GDS_DB_*`).
3. Só então, com autorização explícita do dono, aponte a produção para o banco restaurado
   (`config/local.php` na Hostinger) ou restaure pelo painel do Supabase.
4. Depois: rode `get_advisors security` (0 `rls_disabled_in_public`) e confira que as migrações chegaram a
   `GDS_SCHEMA_VERSAO`.

## Conferência periódica
- Mensal: testar a restauração do último dump num banco local (`tests/ambiente` mostra como subir um Postgres local).
- Antes de qualquer migração grande: dump manual.
