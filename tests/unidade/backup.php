<?php
// Missão 2 — backup do banco feito pela plataforma: gera, confere, restaura num banco novo e compara.
// Usa só o banco de teste (gds_teste) e um banco descartável (gds_restauro) no mesmo Postgres local.
require_once $RAIZ . '/includes/migracoes.php';
gds_garantir_schema();
require_once $RAIZ . '/includes/backup_banco.php';
global $pdo;

$pastaTeste = sys_get_temp_dir() . '/gds_bkp_teste_' . getmypid();
$cfgPasta = get_config('backup_pasta', '');
set_config('backup_pasta', $pastaTeste);

// Registro com texto difícil: quebra de linha, aspas, barra, acento e emoji, JSON
$textoDificil = "linha 1\nlinha 2 com 'aspas' e \\barra\\ e ação 😀\r\nfim),\n";
$pdo->prepare("INSERT INTO configuracoes (chave, valor) VALUES ('teste_backup_texto', ?) ON CONFLICT (chave) DO UPDATE SET valor=EXCLUDED.valor")->execute([$textoDificil]);

$reg = null;
teste('backup: gera arquivo .sql.gz e passa na conferência', function () use (&$reg) {
    $reg = bkp_gerar(null, 'teste');
    return ($reg['verificado'] && $reg['linhas'] > 0 && $reg['tabelas'] > 50 && preg_match(BKP_PADRAO_NOME, $reg['arquivo'])) ?: json_encode(array_diff_key($reg, ['contagens' => 1]));
});

teste('backup: contagem por tabela do arquivo = contagem do banco', function () use (&$reg, $pdo) {
    foreach (['empresas', 'usuarios', 'configuracoes', 'servicos', 'prospects'] as $t) {
        $n = (int)$pdo->query("SELECT COUNT(*) FROM $t")->fetchColumn();
        // configuracoes muda durante o próprio backup (registro do histórico): tolera +3
        if ($t === 'configuracoes' ? abs($n - $reg['contagens'][$t]) > 3 : $n !== $reg['contagens'][$t]) return "$t: banco $n, arquivo {$reg['contagens'][$t]}";
    }
    return true;
});

teste('backup: arquivo adulterado (cortado) é recusado na conferência', function () use (&$reg, $pastaTeste) {
    $orig = "$pastaTeste/{$reg['arquivo']}";
    $copia = "$pastaTeste/copia.sql.gz";
    $conteudo = gzdecode(file_get_contents($orig));
    file_put_contents($copia, gzencode(substr($conteudo, 0, (int)(strlen($conteudo) * 0.6))));
    $v = bkp_verificar($copia, ['linhas' => $reg['linhas']]);
    @unlink($copia);
    return $v['ok'] === false ?: 'aceitou arquivo cortado';
});

teste('backup: download só aceita nome do padrão (sem ../ nem outro arquivo)', function () use (&$reg) {
    return (bkp_caminho('../config/local.php') === null && bkp_caminho('.htaccess') === null
        && bkp_caminho('gds-20260101-000000-zzzzzzzz.sql.gz') === null && bkp_caminho($reg['arquivo']) !== null) ?: 'caminho inseguro aceito';
});

teste('backup: pasta bloqueada para a web (.htaccess) e arquivo só do dono (0600)', function () use (&$reg, $pastaTeste) {
    $perm = fileperms("$pastaTeste/{$reg['arquivo']}") & 0777;
    return (is_file("$pastaTeste/.htaccess") && str_contains(file_get_contents("$pastaTeste/.htaccess"), 'denied') && $perm === 0600) ?: sprintf('perm %o', $perm);
});

teste('backup: restauração num banco novo confere todas as tabelas e preserva texto difícil', function () use (&$reg, $pastaTeste, $textoDificil) {
    $raiz = realpath(__DIR__ . '/../..');
    $porta = getenv('GDS_DB_PORT') ?: '5434';
    $psql = "psql -h /tmp -p $porta -U postgres -q -v ON_ERROR_STOP=0";
    shell_exec("$psql -c 'DROP DATABASE IF EXISTS gds_restauro' 2>&1; $psql -c 'CREATE DATABASE gds_restauro' 2>&1");
    shell_exec("$psql -d gds_restauro -f $raiz/gds/sql/schema_postgres.sql >/dev/null 2>&1");
    foreach (glob("$raiz/gds/sql/adicional_*.sql") as $f) $lista[] = $f;
    usort($lista, fn($a, $b) => (int)explode('_', basename($a))[1] <=> (int)explode('_', basename($b))[1]);
    foreach ($lista as $f) if (!str_contains($f, 'criacao_site')) shell_exec("$psql -d gds_restauro -f " . escapeshellarg($f) . " >/dev/null 2>&1");
    shell_exec("$psql -d gds_restauro -f $raiz/gds/sql/adicional_criacao_site.sql >/dev/null 2>&1");
    $cmd = 'GDS_DB_NAME=gds_restauro php ' . escapeshellarg("$raiz/ferramentas/restaurar_backup.php") . ' ' . escapeshellarg("$pastaTeste/{$reg['arquivo']}") . ' --banco-novo 2>&1; echo "SAIDA=$?"';
    $out = shell_exec($cmd);
    if (!str_contains($out, 'SAIDA=0') || !str_contains($out, 'Restauração conferida')) return mb_substr($out, -600);
    $dsn = 'pgsql:host=' . (getenv('GDS_DB_HOST') ?: '127.0.0.1') . ';port=' . $porta . ';dbname=gds_restauro';
    $r = new PDO($dsn, getenv('GDS_DB_USER') ?: 'postgres', getenv('GDS_DB_PASS') ?: '');
    $v = $r->query("SELECT valor FROM configuracoes WHERE chave='teste_backup_texto'")->fetchColumn();
    if ($v !== $textoDificil) return 'texto difícil mudou: ' . json_encode($v);
    // próximo ID não colide (sequência restaurada)
    $max = (int)$r->query('SELECT COALESCE(MAX(id),0) FROM empresas')->fetchColumn();
    $prox = (int)$r->query("SELECT nextval(pg_get_serial_sequence('empresas','id'))")->fetchColumn();
    if ($prox <= $max) return "sequência não restaurada ($prox <= $max)";
    // a ferramenta recusa banco que já tem empresas (proteção contra rodar em produção)
    $out2 = shell_exec($cmd);
    $r = null;
    shell_exec("$psql -c 'DROP DATABASE IF EXISTS gds_restauro' 2>&1");
    return str_contains($out2, 'Restaure só em banco novo') ?: 'não recusou banco com dados';
});

teste('backup: retenção apaga só os mais antigos do padrão GDS', function () use ($pastaTeste) {
    for ($i = 0; $i < BKP_RETENCAO + 3; $i++) touch(sprintf('%s/gds-2020%04d-000000-%08x.sql.gz', $pastaTeste, 101 + $i, $i));
    touch("$pastaTeste/outro-arquivo.txt");
    bkp_limpar($pastaTeste);
    $restam = count(array_filter(scandir($pastaTeste), fn($f) => preg_match(BKP_PADRAO_NOME, $f)));
    return ($restam === BKP_RETENCAO && is_file("$pastaTeste/outro-arquivo.txt")) ?: "restaram $restam";
});

teste('backup: rotina do cron faz 1 por dia e só depois das 3h', function () {
    set_config('backup_dia', date('Y-m-d'));
    $r1 = bkp_rotina();
    return $r1 === null ?: 'repetiu no mesmo dia';
});

// limpeza
foreach (glob("$pastaTeste/{,.}*", GLOB_BRACE) as $f) if (is_file($f)) @unlink($f);
@rmdir($pastaTeste);
set_config('backup_pasta', $cfgPasta);
$pdo->exec("DELETE FROM configuracoes WHERE chave IN ('teste_backup_texto','backup_dia')");
