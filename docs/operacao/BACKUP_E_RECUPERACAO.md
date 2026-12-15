# Backup e recuperação do GDS

Atualizado em 2026-12-15 (missão de conclusão). Fontes: plano da organização no Supabase (`free`), documentação
oficial <https://supabase.com/docs/guides/platform/backups> e o teste automatizado `tests/unidade/backup.php`.

## Situação real

| Item | Como está protegido | Observação |
|---|---|---|
| Banco (Supabase `nmaevrantsvvtjwgvzvn`, Postgres 17, plano **Free**) | **Backup diário feito pela própria plataforma** (`includes/backup_banco.php`), às 3h, pelo `cron.php` | O Supabase Free não tem backup nem PITR. O backup da plataforma cobre os **dados**; a **estrutura** é recriada a partir do Git. |
| Código (`gds/`) | Git (GitHub) | Tudo o que roda em produção precisa estar no Git (regra V-05). |
| Arquivos enviados (`gds/uploads/`) | Backup da Hostinger (Arquivos → Backups) | Não entram no backup do banco. |
| `gds/config/local.php` (segredos) | Só na Hostinger | Guarde uma cópia offline segura. Nunca no Git nem no chat. |

### O backup da plataforma
- **O que contém:** os dados de todas as tabelas do esquema `public`, em ordem de chave estrangeira, mais o ajuste
  das sequências. O arquivo é `gds-AAAAMMDD-HHMMSS-xxxxxxxx.sql.gz`, com um registro por linha.
- **Onde fica:** na pasta-mãe do site, `../gds_backups` (fora de `public_html`). Se ela não aceitar gravação, fica
  numa pasta de nome aleatório em `uploads/`. Nos dois casos a pasta tem `.htaccess` que nega acesso e o arquivo tem
  permissão 0600.
- **Conferência automática** a cada backup:
  - abre o gzip inteiro e confere o sha256;
  - exige o marcador de fim;
  - compara a contagem de registros de cada tabela com a contagem lida do banco.
  Um arquivo cortado ou alterado é recusado (testado).
- **Retenção:** os 14 mais recentes, um por dia. Só arquivos com o nome padrão são apagados.
- **Painel:** Admin → Backup do banco. Lá dá para fazer backup agora, ver as cópias e a conferência de cada uma,
  baixar e ligar/desligar o backup automático. O download é só do admin, só para nomes do padrão (testado contra
  `../`).
- **Saúde:** o aviso fica vermelho se o último backup tiver mais de 50 h ou não tiver passado na conferência.

### RPO e RTO (o que foi comprovado)
- **RPO (quanto se pode perder):** até 24 h, com o backup diário funcionando. Antes da primeira execução em produção
  o RPO não está comprovado. A primeira cópia sai na madrugada seguinte à publicação, ou no botão "Fazer backup
  agora".
- **RTO (quanto tempo para voltar):** **estimado** em 1–2 h (criar o banco novo, aplicar a estrutura, restaurar,
  trocar `config/local.php`). O tempo é quase todo de passos humanos (criar o projeto Supabase, trocar a config).
- **Ensaio com volume de produção (2026-12-15, sintético):** `tests/ambiente/ensaio_rto.sh` monta um banco com
  volume copiado só dos **metadados** de produção (≈ 7,3 mil prospects, 2,7 mil tarefas, 1,9 mil mensagens, 1,5 mil
  conversas, versões de site com HTML grande; 23.789 linhas, 28 MB no Postgres) e mede no Postgres local:
  backup pela plataforma **0,8 s** (arquivo de 701 KB, conferido) · estrutura do Git num banco novo **3,8 s** ·
  restauração conferida tabela a tabela **1,7 s** · parte técnica total **6,3 s**.
  - Limites honestos: os dados sintéticos comprimem mais que os reais; o ensaio é local (sem a rede até o Supabase,
    que deve multiplicar o tempo da restauração por algumas vezes); o ensaio com uma cópia **real** de produção não foi
    feito, porque ler dados pessoais de produção não está autorizado. Ele fica para o dono, com a cópia baixada pelo
    painel e o mesmo roteiro (conferência mensal, abaixo).
- **Risco que continua:** os backups ficam na mesma hospedagem do site. Se a conta da Hostinger for perdida, eles vão
  junto. Por isso, **baixe uma cópia por semana** para fora (Drive ou HD externo) e guarde no mínimo 4 semanas.
  Alternativa paga, não contratada: Supabase Pro, US$ 25/mês, com backup diário do próprio Supabase guardado por 7 dias.

### Dump completo pelo `pg_dump` (opcional, com a senha do banco)
Copia estrutura e dados de uma vez. Rode no computador do dono e nunca cole a senha no chat:
```bash
pg_dump "postgresql://postgres.nmaevrantsvvtjwgvzvn:SENHA@aws-0-sa-east-1.pooler.supabase.com:5432/postgres" \
  --no-owner --no-privileges -Fc -f gds-$(date +%F).dump
```

## Como restaurar (nunca por cima da produção)
Responsável: o dono (ou quem ele autorizar), com a ajuda de uma sessão do Claude Code.

1. **Banco novo**: crie um projeto Supabase novo, ou um Postgres local para ensaio, e aplique a estrutura do Git
   na mesma versão do backup. A versão aparece na 2ª linha do arquivo como `schema_versao`.
   ```bash
   psql "$DESTINO" -f gds/sql/schema_postgres.sql
   for f in $(ls gds/sql/adicional_*.sql | grep -v criacao_site | sort -t_ -k2 -n); do psql "$DESTINO" -f "$f"; done
   psql "$DESTINO" -f gds/sql/adicional_criacao_site.sql
   ```
2. **Dados**: com as variáveis `GDS_DB_*` apontando para o banco novo:
   ```bash
   php ferramentas/restaurar_backup.php gds-AAAAMMDD-HHMMSS-xxxxxxxx.sql.gz --banco-novo
   ```
   - A ferramenta **recusa** banco que já tenha empresas, para não sobrescrever a produção.
   - Ela confere o arquivo antes de gravar e carrega tudo numa transação: se algo falhar, nada fica gravado.
   - No fim, compara a contagem de cada tabela com a do arquivo.
3. **Conferência**:
   - todas as tabelas precisam aparecer como `ok`;
   - abra o painel apontando para o banco novo;
   - rode `get_advisors security` e confira 0 `rls_disabled_in_public`.
4. **Troca**: só com autorização explícita do dono, aponte `config/local.php` da Hostinger para o banco novo.
5. **WhatsApp**: o conector guarda a sessão no próprio aparelho e não precisa de restauração. Basta abrir o app do
   conector. Mensagens antigas da fila não são disparadas em massa: a higiene da fila expira as atrasadas
   (`prosp_fila_higiene`).

Ensaio automatizado (local): `php tests/unidade.php`, bloco `backup`. Ele gera, adultera, restaura num banco
`gds_restauro`, confere contagens, texto com quebra de linha, aspas, barra e emoji, e as sequências, e confere que a
ferramenta recusa banco com dados.

## Conferência periódica
- **Semanal:** baixar a cópia mais recente pelo painel e guardar fora da hospedagem.
- **Mensal:** restaurar uma cópia baixada num Postgres local, com os passos acima, e anotar o tempo gasto (mede o RTO).
  Para medir só a parte técnica com volume sintético: `source tests/ambiente/env.sh && tests/ambiente/ensaio_rto.sh`.
- **Antes de migração grande:** "Fazer backup agora" no painel.

## Monitoramento externo (2026-12-15)
O backup roda pelo cron. Se o cron parar, o backup também para. Para saber disso sem depender de abrir o painel,
cadastre `https://sitegestor.com/api/saude.php` num monitor grátis (ex.: UptimeRobot, a cada 5 min): ele responde
**503** quando o cron está há mais de 20 min sem rodar ou o banco não responde. A resposta não traz nenhum dado.
