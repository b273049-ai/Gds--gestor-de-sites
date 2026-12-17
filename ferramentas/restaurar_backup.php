<?php
// Restaura um backup de dados do GDS (gerado por gds/includes/backup_banco.php) num banco NOVO.
// Nunca rode contra produção. Fica fora de gds/ de propósito: não vai para a hospedagem e não abre pela web.
//
// Passo a passo (detalhes em docs/operacao/BACKUP_E_RECUPERACAO.md):
//   1) crie um banco vazio e aplique a estrutura do Git:
//        psql "$DESTINO" -f gds/sql/schema_postgres.sql
//        for f in $(ls gds/sql/adicional_*.sql | grep -v criacao_site | sort -t_ -k2 -n); do psql "$DESTINO" -f "$f"; done
//        psql "$DESTINO" -f gds/sql/adicional_criacao_site.sql
//   2) aponte as variáveis GDS_DB_* para esse banco novo e rode:
//        php ferramentas/restaurar_backup.php caminho/gds-AAAAMMDD-HHMMSS-xxxxxxxx.sql.gz --banco-novo
//   3) confira a saída: cada tabela deve mostrar "ok" (contagem do arquivo = contagem no banco).
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$arq = $argv[1] ?? '';
if (!is_file($arq) || !in_array('--banco-novo', $argv, true)) {
    fwrite(STDERR, "Uso: php ferramentas/restaurar_backup.php ARQUIVO.sql.gz --banco-novo\n(com GDS_DB_* apontando para um banco NOVO)\n");
    exit(2);
}
require __DIR__ . '/../gds/config/db.php';
/** @var PDO $pdo */
$destino = DB_HOST . ':' . DB_PORT . '/' . DB_NAME;
fwrite(STDOUT, "Destino: $destino\n");

// Trava contra engano: banco com empresas cadastradas não é "novo"
$tabs = $pdo->query("SELECT tablename FROM pg_tables WHERE schemaname='public'")->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('empresas', $tabs, true)) { fwrite(STDERR, "O banco de destino não tem a estrutura do GDS (passo 1).\n"); exit(3); }
$ja = (int)$pdo->query('SELECT COUNT(*) FROM empresas')->fetchColumn();
if ($ja > 0) { fwrite(STDERR, "O banco de destino já tem $ja empresa(s). Restaure só em banco novo.\n"); exit(4); }

// Lê o arquivo, conta registros por tabela e confere o marcador de fim antes de mexer no banco
$gz = gzopen($arq, 'rb');
if (!$gz) { fwrite(STDERR, "Arquivo ilegível.\n"); exit(5); }
$esperado = []; $tab = null; $fim = null; $ver = 0;
while (($l = gzgets($gz, 1 << 20)) !== false) {
    if (preg_match('/schema_versao (\d+)/', $l, $m) && !$ver) $ver = (int)$m[1];
    if (str_starts_with($l, '-- tabela ')) { $tab = trim(substr($l, 10)); $esperado[$tab] = 0; continue; }
    if (str_starts_with($l, '-- FIM DO BACKUP GDS')) { $fim = json_decode(trim(substr($l, 20)), true); continue; }
    if ($tab !== null && (str_ends_with($l, "),\n") || str_ends_with($l, ");\n")) && !str_starts_with($l, 'SELECT setval')) $esperado[$tab]++;
}
gzclose($gz);
if (!$fim) { fwrite(STDERR, "Arquivo incompleto (sem o marcador de fim). Use outro backup.\n"); exit(6); }
$versaoDestino = (int)($pdo->query("SELECT valor FROM configuracoes WHERE chave='schema_versao'")->fetchColumn() ?: 0);
fwrite(STDOUT, "Backup: schema $ver, " . count($esperado) . " tabelas, " . array_sum($esperado) . " registros. Destino: schema $versaoDestino.\n");
$faltam = array_diff(array_keys($esperado), $tabs);
if ($faltam) { fwrite(STDERR, "Tabelas do backup que não existem no destino: " . implode(', ', $faltam) . "\nAplique a estrutura completa (passo 1).\n"); exit(7); }

$pdo->beginTransaction();
try {
    // Ignora gatilhos e checagem de chave estrangeira durante a carga (ordem já respeita dependências)
    try { $pdo->exec('SET LOCAL session_replication_role = replica'); } catch (Throwable $e) { fwrite(STDOUT, "Aviso: sem session_replication_role; seguindo na ordem do arquivo.\n"); }
    // A estrutura nova traz linhas-semente (segmentos, planos, configurações): o backup é a fonte da verdade
    $lista = implode(', ', array_map(fn($t) => 'public."' . str_replace('"', '""', $t) . '"', array_keys($esperado)));
    if ($lista) $pdo->exec("TRUNCATE $lista CASCADE");
    $gz = gzopen($arq, 'rb'); $buf = ''; $n = 0;
    while (($l = gzgets($gz, 1 << 20)) !== false) {
        if ($l === "\n" || str_starts_with($l, '--')) continue;
        $buf .= $l;
        if (str_ends_with($l, ";\n")) { $pdo->exec($buf); $buf = ''; $n++; }
    }
    gzclose($gz);
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, "Falhou e nada foi gravado: " . $e->getMessage() . "\n");
    exit(8);
}
$erros = 0;
foreach ($esperado as $t => $qtd) {
    $real = (int)$pdo->query('SELECT COUNT(*) FROM public."' . str_replace('"', '""', $t) . '"')->fetchColumn();
    $ok = $real === $qtd; if (!$ok) $erros++;
    fwrite(STDOUT, sprintf("%-40s %8d %8d %s\n", $t, $qtd, $real, $ok ? 'ok' : 'DIFERENTE'));
}
fwrite(STDOUT, $erros ? "\n$erros tabela(s) com diferença.\n" : "\nRestauração conferida: todas as tabelas batem com o arquivo.\n");
exit($erros ? 9 : 0);
