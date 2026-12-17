#!/usr/bin/env bash
# Sobe o ambiente de TESTES do GDS: Postgres local (banco gds_teste, recriado do zero) + PHP embutido.
# Uso: tests/ambiente/subir.sh            (porta 8090; variáveis em tests/ambiente/env.sh)
# Nunca aponta para produção: as variáveis GDS_DB_* são fixadas aqui para o banco local.
set -euo pipefail
AQUI="$(cd "$(dirname "$0")" && pwd)"; RAIZ="$(cd "$AQUI/../.." && pwd)"
. "$AQUI/env.sh"
PGBIN=$(ls -d /usr/lib/postgresql/*/bin | sort -V | tail -1)
if [ "$(id -u)" = "0" ]; then
  DADOS=/var/lib/postgresql/gds_teste_dados
  if [ ! -d "$DADOS" ]; then mkdir -p "$DADOS" && chown postgres:postgres "$DADOS" && su postgres -c "$PGBIN/initdb -D $DADOS -A trust -U postgres" >/dev/null; fi
  if ! su postgres -c "$PGBIN/pg_ctl -D $DADOS status" >/dev/null 2>&1; then
    rm -f "$DADOS/postmaster.pid"; su postgres -c "$PGBIN/pg_ctl -D $DADOS -l /tmp/gds_teste_pg.log -o '-k /tmp -p $GDS_DB_PORT' start" >/dev/null; sleep 2
  fi
else
  # Sem root (computador do dono, engenheiro agendado): banco de teste na pasta do usuário
  DADOS="${GDS_TESTE_DADOS:-$HOME/.cache/gds-teste/pgdados}"
  if [ ! -d "$DADOS" ]; then mkdir -p "$(dirname "$DADOS")" && "$PGBIN/initdb" -D "$DADOS" -A trust -U postgres >/dev/null; fi
  if ! "$PGBIN/pg_ctl" -D "$DADOS" status >/dev/null 2>&1; then
    rm -f "$DADOS/postmaster.pid"; "$PGBIN/pg_ctl" -D "$DADOS" -l "$(dirname "$DADOS")/pg.log" -o "-k /tmp -p $GDS_DB_PORT" start >/dev/null; sleep 2
  fi
fi
PSQL="psql -h /tmp -p $GDS_DB_PORT -U postgres -v ON_ERROR_STOP=0 -q"
$PSQL -c "DROP DATABASE IF EXISTS $GDS_DB_NAME" >/dev/null; $PSQL -c "CREATE DATABASE $GDS_DB_NAME" >/dev/null
$PSQL -d "$GDS_DB_NAME" -f "$RAIZ/gds/sql/schema_postgres.sql" >/dev/null 2>&1
# adicionais em ordem numérica (o app também aplicaria sozinho; aqui fica determinístico)
for f in $(ls "$RAIZ"/gds/sql/adicional_*.sql | grep -v criacao_site | sort -t_ -k2 -n); do $PSQL -d "$GDS_DB_NAME" -f "$f" >/dev/null 2>&1 || true; done
$PSQL -d "$GDS_DB_NAME" -f "$RAIZ/gds/sql/adicional_criacao_site.sql" >/dev/null 2>&1 || true
pkill -f "php -S 127.0.0.1:$GDS_TESTE_PORTA" 2>/dev/null || true
pkill -f "mock_fontes.cjs" 2>/dev/null || true
( exec setsid node "$AQUI/mock_fontes.cjs" ) > /tmp/gds_teste_mock.log 2>&1 < /dev/null &
( cd "$RAIZ/gds" && PHP_CLI_SERVER_WORKERS=4 exec setsid php -S 127.0.0.1:$GDS_TESTE_PORTA "$AQUI/router.php" ) > /tmp/gds_teste_php.log 2>&1 < /dev/null &
sleep 1
php "$AQUI/semear.php"
echo "Ambiente de testes no ar: http://127.0.0.1:$GDS_TESTE_PORTA (log: /tmp/gds_teste_php.log)"
