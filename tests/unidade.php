<?php
// ============================================================
// Testes de unidade das regras de negócio do GDS (PHP CLI, sem framework).
// Rode depois de tests/ambiente/subir.sh, com as variáveis do ambiente de testes:
//   source tests/ambiente/env.sh && php tests/unidade.php
// Só roda contra o banco descartável gds_teste. Não envia mensagem, não chama API externa.
// Resultado em tests/resultados/unidade.json.
// ============================================================
if (PHP_SAPI !== 'cli') exit(1);
if (getenv('GDS_DB_NAME') !== 'gds_teste') { fwrite(STDERR, "Recusado: rode só contra o banco gds_teste (source tests/ambiente/env.sh).\n"); exit(2); }

$RAIZ = dirname(__DIR__) . '/gds';
$_SERVER['HTTP_HOST'] = '127.0.0.1';
require_once $RAIZ . '/includes/auth.php';

$resultados = [];
function teste($nome, callable $f) {
    global $resultados;
    try {
        $r = $f();
        $ok = $r === true;
        $resultados[] = ['nome' => $nome, 'ok' => $ok, 'detalhe' => $ok ? '' : (is_string($r) ? $r : var_export($r, true))];
    } catch (Throwable $e) {
        $resultados[] = ['nome' => $nome, 'ok' => false, 'detalhe' => get_class($e) . ': ' . $e->getMessage()];
    }
}
// Roda um trecho PHP em processo separado (para testar caminhos que terminam com exit)
function rodar_isolado($codigo) {
    global $RAIZ;
    $arq = tempnam(sys_get_temp_dir(), 'gdsu') . '.php';
    file_put_contents($arq, "<?php\n\$_SERVER['HTTP_HOST']='127.0.0.1';\nrequire_once " . var_export($RAIZ . '/includes/auth.php', true) . ";\n" . $codigo);
    $saida = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($arq) . ' 2>/dev/null; echo "|SAIDA=$?"');
    @unlink($arq);
    return (string)$saida;
}

// ---------------- Fase B: sessão com banco indisponível ----------------
teste('sessao: tolerância aceita validação recente (5 min)', fn() => gds_sessao_tolerancia_ok(time() - 300, time()) === true);
teste('sessao: tolerância recusa validação vencida (11 min)', fn() => gds_sessao_tolerancia_ok(time() - 660, time()) === false);
teste('sessao: tolerância recusa sessão nunca validada', fn() => gds_sessao_tolerancia_ok(0, time()) === false);
teste('sessao: tolerância recusa data no futuro', fn() => gds_sessao_tolerancia_ok(time() + 60, time()) === false);
$stub = 'class BancoFora { function prepare($s) { throw new PDOException("banco fora"); } function query($s) { throw new PDOException("banco fora"); } }
$GLOBALS["pdo"] = new BancoFora(); $_SESSION = ["usuario_id" => 1, "role" => "empresa", "empresa_id" => 1];';
teste('sessao: banco fora + validação vencida = 503 (falha segura)', function () use ($stub) {
    $s = rodar_isolado($stub . '$_SESSION["gds_validada_em"] = time() - 3600; gds_sessao_ainda_valida(); echo "PASSOU";');
    return (str_contains($s, 'indisponível') && !str_contains($s, 'PASSOU')) ?: "saída: $s";
});
teste('sessao: banco fora + validação recente = continua', function () use ($stub) {
    $s = rodar_isolado($stub . '$_SESSION["gds_validada_em"] = time() - 120; gds_sessao_ainda_valida(); echo "PASSOU";');
    return str_contains($s, 'PASSOU') ?: "saída: $s";
});

// Outros blocos de teste são incluídos aqui (um arquivo por assunto)
foreach (glob(__DIR__ . '/unidade/*.php') ?: [] as $arqTeste) require $arqTeste;

// ---------------- Resumo ----------------
$aprov = count(array_filter($resultados, fn($r) => $r['ok']));
$reprov = count($resultados) - $aprov;
foreach ($resultados as $r) echo ($r['ok'] ? '✅ ' : '❌ ') . $r['nome'] . ($r['ok'] ? '' : '  → ' . $r['detalhe']) . "\n";
echo "\nUnidade: $aprov aprovado(s), $reprov reprovado(s)\n";
@mkdir(__DIR__ . '/resultados', 0777, true);
file_put_contents(__DIR__ . '/resultados/unidade.json', json_encode(['aprovado' => $aprov, 'reprovado' => $reprov, 'testes' => $resultados], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
exit($reprov ? 1 : 0);
