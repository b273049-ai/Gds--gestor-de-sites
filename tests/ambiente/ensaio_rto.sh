#!/usr/bin/env bash
# Ensaio de RTO com volume parecido com o de produção, mas 100% SINTÉTICO (nenhum dado real sai da produção).
# Volumes copiados só dos METADADOS de produção (pg_stat_user_tables, 2026-12-15): ~7,2 mil prospects (15 MB),
# ~2,7 mil tarefas de prospecção, ~1,9 mil mensagens de WhatsApp, ~1,5 mil linhas de conversa, ~1 mil tendências,
# ~0,9 mil eventos do Cérebro, 42 versões de site com HTML grande.
# Mede: (1) gerar o backup pela plataforma, (2) criar o banco novo com a estrutura do Git, (3) restaurar e conferir.
# Uso: source tests/ambiente/env.sh && tests/ambiente/ensaio_rto.sh   (só roda no Postgres local de teste)
set -euo pipefail
AQUI="$(cd "$(dirname "$0")" && pwd)"; RAIZ="$(cd "$AQUI/../.." && pwd)"
PORTA="${GDS_DB_PORT:-5434}"
case "${GDS_DB_HOST:-127.0.0.1}" in 127.0.0.1|localhost|/tmp) ;; *) echo "Recusado: só roda no Postgres local."; exit 1;; esac
PSQL="psql -h /tmp -p $PORTA -U postgres -q -v ON_ERROR_STOP=0"
ORIG=gds_rto_origem; DEST=gds_rto_destino
PASTA="$(mktemp -d)"
agora() { date +%s.%N; }
dur() { awk -v a="$1" -v b="$2" 'BEGIN{printf "%.1f", b-a}'; }

estrutura() {   # aplica a estrutura do Git (mesmos passos da documentação de recuperação)
    $PSQL -c "DROP DATABASE IF EXISTS $1" >/dev/null 2>&1; $PSQL -c "CREATE DATABASE $1" >/dev/null
    $PSQL -d "$1" -f "$RAIZ/gds/sql/schema_postgres.sql" >/dev/null 2>&1
    for f in $(ls "$RAIZ"/gds/sql/adicional_*.sql | grep -v criacao_site | sort -t_ -k2 -n); do $PSQL -d "$1" -f "$f" >/dev/null 2>&1; done
    $PSQL -d "$1" -f "$RAIZ/gds/sql/adicional_criacao_site.sql" >/dev/null 2>&1
}

echo "1) Banco de origem com volume sintético…"
estrutura $ORIG
$PSQL -d $ORIG -v ON_ERROR_STOP=1 >/dev/null <<'SQL'
INSERT INTO empresas (nome, slug, email, status) SELECT 'Empresa Sintética ' || g, 'rto-' || g, 'rto' || g || '@teste.local', 'ativo' FROM generate_series(1, 15) g;
INSERT INTO prospects (nome, cidade, whatsapp, status, observacoes, avaliacoes_texto, ia_leitura, analise_site)
  SELECT 'Negócio sintético ' || g, 'Cidade ' || (g % 40), '55119' || lpad(g::text, 8, '0'), 'novo',
         repeat(md5(g::text), 12), repeat(md5((g+1)::text), 14), repeat(md5((g+2)::text), 8), repeat(md5((g+3)::text), 6)
  FROM generate_series(1, 7300) g;
INSERT INTO prospect_tarefas (segmento_slug, termo, caixa, status) SELECT 'barbearia', 'termo ' || g, 'contato', 'feita' FROM generate_series(1, 2700) g;
INSERT INTO whatsapp_mensagens (telefone, texto, status) SELECT '55119' || lpad(g::text, 8, '0'), 'Mensagem sintética ' || repeat(md5(g::text), 6), 'enviado' FROM generate_series(1, 1900) g;
INSERT INTO prospect_conversa (prospect_id, texto, direcao) SELECT (g % 7300) + 1, 'Conversa sintética ' || repeat(md5(g::text), 4), CASE WHEN g % 2 = 0 THEN 'in' ELSE 'out' END FROM generate_series(1, 1550) g;
INSERT INTO jarvis_trends (fonte, titulo, termo) SELECT 'sintetico', 'Tendência ' || repeat(md5(g::text), 8), 'termo ' || g FROM generate_series(1, 1000) g;
INSERT INTO cerebro_eventos (tipo) SELECT 'sintetico' FROM generate_series(1, 900) g;
INSERT INTO cerebro_tarefas (titulo, tipo) SELECT 'Tarefa sintética ' || g, 'sintetico' FROM generate_series(1, 200) g;
INSERT INTO cerebro_tarefa_log (tarefa_id, para, nota) SELECT (SELECT min(id) FROM cerebro_tarefas) + (g % 200), 'feita', repeat(md5(g::text), 40) FROM generate_series(1, 550) g;
INSERT INTO site_versoes (empresa_id, html) SELECT (SELECT min(id) FROM empresas) + (g % 15), repeat('<section><h2>Sintético</h2><p>' || md5(g::text) || '</p></section>', 300) FROM generate_series(1, 42) g;
SQL
TAM=$($PSQL -Atc "SELECT pg_size_pretty(pg_database_size('$ORIG'))")
LIN=$($PSQL -d $ORIG -Atc "SELECT sum(n_live_tup) FROM pg_stat_user_tables" 2>/dev/null || echo '?')
echo "   origem: $TAM"

echo "2) Backup pela plataforma (bkp_gerar)…"
t0=$(agora)
SAIDA=$(cd "$RAIZ/gds" && GDS_DB_NAME=$ORIG php -r '
require "config/db.php"; require "includes/backup_banco.php";
set_config("backup_pasta", $argv[1]);
$r = bkp_gerar(null, "ensaio_rto");
echo ($r["verificado"] ? "ok" : "falhou") . " " . $r["arquivo"] . " " . $r["linhas"] . " " . $r["bytes"];' "$PASTA")
t1=$(agora)
read -r OK ARQ LINHAS BYTES <<<"$SAIDA"
[ "$OK" = ok ] || { echo "Backup não passou na conferência: $SAIDA"; exit 1; }
echo "   $LINHAS linhas, arquivo de $((BYTES / 1024)) KB, $(dur $t0 $t1) s"

echo "3) Banco novo com a estrutura do Git…"
t2=$(agora); estrutura $DEST; t3=$(agora)
echo "   $(dur $t2 $t3) s"

echo "4) Restauração conferida…"
t4=$(agora)
OUT=$(cd "$RAIZ" && GDS_DB_NAME=$DEST php ferramentas/restaurar_backup.php "$PASTA/$ARQ" --banco-novo 2>&1) || { echo "$OUT" | tail -20; exit 1; }
t5=$(agora)
echo "$OUT" | grep -q 'Restauração conferida' || { echo "$OUT" | tail -20; exit 1; }
echo "   $(dur $t4 $t5) s"
N=$($PSQL -d $DEST -Atc "SELECT count(*) FROM prospects")
echo "   prospects no destino: $N"

echo
echo "RESULTADO: origem $TAM · backup $(dur $t0 $t1) s · estrutura $(dur $t2 $t3) s · restauração $(dur $t4 $t5) s · total técnico $(dur $t0 $t5) s"
$PSQL -c "DROP DATABASE IF EXISTS $ORIG" >/dev/null 2>&1; $PSQL -c "DROP DATABASE IF EXISTS $DEST" >/dev/null 2>&1
rm -rf "$PASTA"
