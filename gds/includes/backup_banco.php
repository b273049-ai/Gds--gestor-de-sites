<?php
// Backup do banco feito pela própria plataforma (o Supabase Free não guarda backup).
// Gera um arquivo .sql.gz só com os DADOS de todas as tabelas do esquema public, em ordem de dependência
// (chaves estrangeiras), mais o ajuste das sequências. A ESTRUTURA vem do Git (schema_postgres.sql + adicionais),
// por isso a restauração é: banco novo com a estrutura → ferramentas/restaurar_backup.php → conferência.
// O arquivo fica FORA da pasta pública (pasta-mãe do site); se não der para gravar lá, numa pasta protegida
// por .htaccess com nome aleatório. Download só pelo admin (admin/backup.php).
require_once __DIR__ . '/../config/db.php';

const BKP_PADRAO_NOME = '/^gds-\d{8}-\d{6}-[a-f0-9]{8}\.sql\.gz$/';
const BKP_RETENCAO = 14;          // arquivos guardados (1 por dia → 2 semanas)
const BKP_HORA = 3;               // backup automático diário às 3h (cron)
const BKP_FIM = '-- FIM DO BACKUP GDS';

function bkp_pasta(): ?string {
    $cands = [];
    $cfg = trim((string)get_config('backup_pasta', ''));
    if ($cfg !== '') $cands[] = $cfg;
    $cands[] = dirname(__DIR__, 2) . '/gds_backups';            // fora da pasta pública
    $seg = get_config('backup_pasta_seg', '');
    if (!preg_match('/^[a-f0-9]{16}$/', $seg)) { $seg = bin2hex(random_bytes(8)); set_config('backup_pasta_seg', $seg); }
    $cands[] = __DIR__ . '/../uploads/.bkp-' . $seg;              // reserva protegida
    foreach ($cands as $p) {
        if (!is_dir($p)) @mkdir($p, 0700, true);
        if (is_dir($p) && is_writable($p)) {
            // Mesmo fora da pasta pública, bloqueia acesso web caso a hospedagem mude
            if (!is_file("$p/.htaccess")) @file_put_contents("$p/.htaccess", "Require all denied\nDeny from all\n");
            if (!is_file("$p/index.html")) @file_put_contents("$p/index.html", '');
            return realpath($p) ?: $p;
        }
    }
    return null;
}

// A pasta escolhida fica dentro da área pública do site? (só para avisar no painel)
function bkp_pasta_publica(string $p): bool {
    $raiz = realpath(__DIR__ . '/..');
    return $raiz && str_starts_with(realpath($p) ?: $p, $raiz);
}

// Tabelas do esquema public em ordem: quem é referenciado vem antes de quem referencia.
function bkp_tabelas(PDO $pdo): array {
    $tabs = $pdo->query("SELECT tablename FROM pg_tables WHERE schemaname='public' ORDER BY tablename")->fetchAll(PDO::FETCH_COLUMN);
    $dep = array_fill_keys($tabs, []);
    $fks = $pdo->query("SELECT c.conrelid::regclass::text AS filha, c.confrelid::regclass::text AS mae
        FROM pg_constraint c JOIN pg_namespace n ON n.oid = c.connamespace
        WHERE c.contype='f' AND n.nspname='public'")->fetchAll();
    foreach ($fks as $f) {
        $fi = preg_replace('/^public\./', '', trim($f['filha'], '"')); $ma = preg_replace('/^public\./', '', trim($f['mae'], '"'));
        if (isset($dep[$fi]) && isset($dep[$ma]) && $fi !== $ma) $dep[$fi][$ma] = true;
    }
    $ordem = []; $feito = [];
    // Kahn simples; ciclos (raros) vão para o fim e a restauração usa session_replication_role=replica
    for ($volta = 0; $volta < count($tabs) + 1 && count($ordem) < count($tabs); $volta++) {
        $avancou = false;
        foreach ($tabs as $t) {
            if (isset($feito[$t])) continue;
            if (!array_diff_key($dep[$t], $feito)) { $ordem[] = $t; $feito[$t] = true; $avancou = true; }
        }
        if (!$avancou) break;
    }
    foreach ($tabs as $t) if (!isset($feito[$t])) $ordem[] = $t;
    return $ordem;
}

function bkp_ident(string $n): string { return '"' . str_replace('"', '""', $n) . '"'; }

function bkp_valor(PDO $pdo, $v): string {
    if ($v === null) return 'NULL';
    if (is_bool($v)) return $v ? 'true' : 'false';
    if (is_int($v)) return (string)$v;
    if (is_float($v)) return is_finite($v) ? sprintf('%.17g', $v) : (is_nan($v) ? "'NaN'" : ($v > 0 ? "'Infinity'" : "'-Infinity'"));
    if (is_resource($v)) { $v = stream_get_contents($v); return "decode('" . bin2hex((string)$v) . "','hex')"; }
    // Uma linha por registro: texto com quebra de linha ou barra vai como E'...' escapado
    $v = (string)$v;
    if (strpbrk($v, "\n\r\\") === false) return "'" . str_replace("'", "''", $v) . "'";
    return "E'" . strtr($v, ['\\' => '\\\\', "'" => "\\'", "\n" => '\\n', "\r" => '\\r']) . "'";
}

// Gera o backup. Devolve o registro (arquivo, bytes, sha256, linhas por tabela) ou lança exceção.
function bkp_gerar(?PDO $pdo = null, string $origem = 'manual'): array {
    $pdo = $pdo ?: $GLOBALS['pdo'];
    $pasta = bkp_pasta();
    if (!$pasta) throw new RuntimeException('Nenhuma pasta gravável para o backup.');
    @set_time_limit(110);
    $ini = microtime(true);
    $nome = 'gds-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.sql.gz';
    $tmp = "$pasta/.$nome.parcial";
    $gz = gzopen($tmp, 'wb6');
    if (!$gz) throw new RuntimeException('Não consegui criar o arquivo de backup.');
    $versao = (int)get_config('schema_versao', '0');
    gzwrite($gz, "-- Backup de dados do GDS\n-- gerado em " . date('c') . " | schema_versao $versao | origem $origem\n"
        . "-- Restaurar só num banco NOVO com a mesma estrutura: php ferramentas/restaurar_backup.php ARQUIVO\n"
        . "SET client_encoding = 'UTF8';\nSET standard_conforming_strings = on;\n");
    $contagens = []; $total = 0;
    $tabelas = bkp_tabelas($pdo);
    try {
        foreach ($tabelas as $t) {
            $cols = $pdo->prepare("SELECT column_name FROM information_schema.columns WHERE table_schema='public' AND table_name=?
                AND is_generated='NEVER' AND (generation_expression IS NULL) ORDER BY ordinal_position");
            $cols->execute([$t]);
            $cols = $cols->fetchAll(PDO::FETCH_COLUMN);
            if (!$cols) continue;
            $lista = implode(', ', array_map('bkp_ident', $cols));
            gzwrite($gz, "\n-- tabela $t\n");
            $n = 0;
            $pdo->beginTransaction();
            $pdo->exec('DECLARE gds_bkp NO SCROLL CURSOR FOR SELECT ' . $lista . ' FROM public.' . bkp_ident($t));
            while (true) {
                $lote = $pdo->query('FETCH 500 FROM gds_bkp')->fetchAll(PDO::FETCH_NUM);
                if (!$lote) break;
                $vals = [];
                foreach ($lote as $l) $vals[] = '(' . implode(', ', array_map(fn($v) => bkp_valor($pdo, $v), $l)) . ')';
                gzwrite($gz, 'INSERT INTO public.' . bkp_ident($t) . " ($lista) VALUES\n" . implode(",\n", $vals) . ";\n");
                $n += count($lote);
            }
            $pdo->exec('CLOSE gds_bkp');
            $pdo->commit();
            $contagens[$t] = $n; $total += $n;
        }
        // Sequências (para os próximos IDs não colidirem)
        gzwrite($gz, "\n-- sequencias\n");
        foreach ($pdo->query("SELECT sequencename, last_value FROM pg_sequences WHERE schemaname='public'")->fetchAll() as $s) {
            if ($s['last_value'] === null) continue;
            gzwrite($gz, "SELECT setval('public." . str_replace("'", "''", bkp_ident($s['sequencename'])) . "', " . (int)$s['last_value'] . ", true);\n");
        }
        gzwrite($gz, "\n" . BKP_FIM . ' ' . json_encode(['tabelas' => count($contagens), 'linhas' => $total]) . "\n");
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        gzclose($gz); @unlink($tmp);
        throw $e;
    }
    gzclose($gz);
    $final = "$pasta/$nome";
    rename($tmp, $final);
    @chmod($final, 0600);
    $reg = ['arquivo' => $nome, 'quando' => time(), 'bytes' => filesize($final), 'sha256' => hash_file('sha256', $final),
            'tabelas' => count($contagens), 'linhas' => $total, 'contagens' => $contagens, 'schema' => $versao,
            'segundos' => round(microtime(true) - $ini, 1), 'origem' => $origem];
    $ver = bkp_verificar($final, $reg);
    $reg['verificado'] = $ver['ok'];
    $reg['verificacao'] = $ver['msg'];
    bkp_registrar($reg);
    bkp_limpar($pasta);
    return $reg;
}

// Confere o arquivo: abre o gzip inteiro, conta as linhas de dados por tabela e exige o marcador de fim.
function bkp_verificar(string $arquivo, array $reg): array {
    if (!is_file($arquivo)) return ['ok' => false, 'msg' => 'arquivo não encontrado'];
    if (!empty($reg['sha256']) && !hash_equals($reg['sha256'], hash_file('sha256', $arquivo))) return ['ok' => false, 'msg' => 'sha256 não confere'];
    $gz = gzopen($arquivo, 'rb');
    if (!$gz) return ['ok' => false, 'msg' => 'gzip ilegível'];
    $tab = null; $cont = []; $fim = false; $emInsert = false;
    while (($l = gzgets($gz, 1 << 20)) !== false) {
        if (str_starts_with($l, '-- tabela ')) { $tab = trim(substr($l, 10)); $cont[$tab] = 0; continue; }
        if (str_starts_with($l, BKP_FIM)) { $fim = true; continue; }
        if (str_starts_with($l, 'INSERT INTO ')) { $emInsert = true; continue; }
        // um registro por linha: termina em "),\n" ou, no último do lote, ");\n"
        if ($emInsert && $tab !== null) {
            if (str_ends_with($l, "),\n")) $cont[$tab]++;
            elseif (str_ends_with($l, ");\n")) { $cont[$tab]++; $emInsert = false; }
            else return ['ok' => false, 'msg' => "linha inesperada na tabela $tab"];
        }
    }
    gzclose($gz);
    if (!$fim) return ['ok' => false, 'msg' => 'arquivo incompleto (sem o marcador de fim)'];
    $esperado = (int)($reg['linhas'] ?? 0);
    $soma = array_sum($cont);
    if ($soma !== $esperado) return ['ok' => false, 'msg' => "linhas não conferem ($soma de $esperado)"];
    foreach (($reg['contagens'] ?? []) as $t => $n) if (($cont[$t] ?? -1) !== (int)$n) return ['ok' => false, 'msg' => "tabela $t não confere"];
    return ['ok' => true, 'msg' => 'gzip íntegro, marcador de fim presente, ' . count($cont) . ' tabelas'];
}

function bkp_historico(): array {
    $h = json_decode((string)get_config('backup_historico', '[]'), true);
    return is_array($h) ? $h : [];
}

function bkp_registrar(array $reg): void {
    $h = bkp_historico();
    $leve = $reg; unset($leve['contagens']);
    array_unshift($h, $leve);
    set_config('backup_historico', json_encode(array_slice($h, 0, 30), JSON_UNESCAPED_UNICODE));
    set_config('backup_ultimo', json_encode($reg, JSON_UNESCAPED_UNICODE));
}

// Guarda só os BKP_RETENCAO mais novos (apenas arquivos com o padrão do GDS, na pasta do backup).
function bkp_limpar(string $pasta): int {
    $arqs = [];
    foreach (scandir($pasta) ?: [] as $f) if (preg_match(BKP_PADRAO_NOME, $f)) $arqs[] = $f;
    rsort($arqs);
    $apagou = 0;
    foreach (array_slice($arqs, BKP_RETENCAO) as $f) if (@unlink("$pasta/$f")) $apagou++;
    // parciais esquecidos (execução que morreu) com mais de 1 dia
    foreach (scandir($pasta) ?: [] as $f) if (str_ends_with($f, '.parcial') && filemtime("$pasta/$f") < time() - 86400) @unlink("$pasta/$f");
    return $apagou;
}

function bkp_arquivos(): array {
    $p = bkp_pasta(); if (!$p) return [];
    $out = [];
    foreach (scandir($p) ?: [] as $f) if (preg_match(BKP_PADRAO_NOME, $f)) $out[] = ['arquivo' => $f, 'bytes' => filesize("$p/$f"), 'quando' => filemtime("$p/$f")];
    usort($out, fn($a, $b) => $b['quando'] <=> $a['quando']);
    return $out;
}

// Caminho seguro de um arquivo pedido pelo painel (só nomes do padrão, só da pasta do backup)
function bkp_caminho(string $nome): ?string {
    if (!preg_match(BKP_PADRAO_NOME, $nome)) return null;
    $p = bkp_pasta(); if (!$p) return null;
    return is_file("$p/$nome") ? "$p/$nome" : null;
}

// Rotina do cron: 1 backup por dia a partir das BKP_HORA h. Devolve true se fez (o cron então encerra a execução).
function bkp_rotina(): ?array {
    if (get_config('backup_auto', '1') !== '1') return null;
    if ((int)date('G') < BKP_HORA) return null;
    if (get_config('backup_dia', '') === date('Y-m-d')) return null;
    // tentativa marcada antes de começar: se morrer, não fica tentando a cada 5 min (tenta de novo amanhã)
    set_config('backup_dia', date('Y-m-d'));
    try {
        $r = bkp_gerar(null, 'cron');
        return ['backup' => $r['verificado'] ? 'ok' : 'gerado sem verificação', 'backup_linhas' => $r['linhas'], 'backup_kb' => (int)($r['bytes'] / 1024)];
    } catch (Throwable $e) {
        error_log('GDS backup: ' . mb_substr(preg_replace('#/[^\s:]+/#', '', $e->getMessage()), 0, 200));
        set_config('backup_erro', json_encode(['quando' => time(), 'erro' => mb_substr($e->getMessage(), 0, 200)], JSON_UNESCAPED_UNICODE));
        return ['backup' => 'erro'];
    }
}

// Saúde do backup para o Cérebro/diagnóstico: idade do último backup verificado
function bkp_saude(): array {
    $u = json_decode((string)get_config('backup_ultimo', ''), true);
    if (!is_array($u) || empty($u['quando'])) return ['ok' => false, 'msg' => 'Nenhum backup feito ainda.'];
    $h = (time() - (int)$u['quando']) / 3600;
    if (empty($u['verificado'])) return ['ok' => false, 'msg' => 'O último backup não passou na verificação.'];
    if ($h > 50) return ['ok' => false, 'msg' => 'Último backup tem ' . (int)$h . ' horas.'];
    return ['ok' => true, 'msg' => 'Último backup ' . ($h < 1 ? 'há menos de 1 hora' : 'há ' . (int)$h . ' h') . ', com ' . number_format((int)$u['linhas'], 0, ',', '.') . ' registros conferidos.'];
}
