# Regras de banco de dados do GDS (Supabase/Postgres)

- **Toda tabela nova precisa de `ALTER TABLE ... ENABLE ROW LEVEL SECURITY;` na mesma migração.**
  - O PHP conecta como `postgres` (dono), que ignora o RLS; sem RLS, a tabela fica aberta para a API REST pública do Supabase com a chave `anon`. Foi o achado CRÍTICO V-01.
  - A migração 49 (`adicional_49_rls_todas.sql`) reaplica sozinha se surgir tabela sem RLS, mas não dependa disso.
- Migração nova: `gds/sql/adicional_NN_nome.sql`, mais a entrada `NN => [arquivo, checagem]` em `gds_migracoes()`, mais o aumento de `GDS_SCHEMA_VERSAO`.
  - Só operações aditivas e idempotentes: `IF NOT EXISTS`, `ADD COLUMN IF NOT EXISTS`.
  - **Nada de `DROP`, `DELETE` ou `TRUNCATE`** sem autorização explícita do dono.
- **A migração entra no Git antes de ir para produção.** Nunca publique SQL só no servidor (achado V-05: instalação nova quebrava).
- Tabela de dado de empresa tem `empresa_id INT NOT NULL REFERENCES empresas(id) ON DELETE CASCADE` e índice em `empresa_id`.
- Dados de produção (UPDATE/DELETE em empresas, clientes, pedidos…) só com autorização. Leitura de metadados para diagnóstico é permitida; leitura de dados pessoais, não.
- Depois de mudar o banco:
  - suba o ambiente do zero (`tests/ambiente/subir.sh`, que precisa chegar à última versão sem erro);
  - rode `tests/seguranca.cjs`, cuja varredura multi-tenant compara a impressão digital por tabela;
  - confira os alertas de segurança do Supabase (`get_advisors security`): **0 `rls_disabled_in_public`**.
