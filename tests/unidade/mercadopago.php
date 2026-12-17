<?php
// Fase D — ciclo de pagamento com o simulador do Mercado Pago (tests/ambiente/mock_mp.php).
// Nenhuma transação real: a URL da API aponta para 127.0.0.1:8096.
require_once $RAIZ . '/includes/migracoes.php';
gds_garantir_schema();
require_once $RAIZ . '/includes/mp_assinaturas.php';
global $pdo;
// IDs do MP únicos por execução: o banco de teste guarda os da rodada anterior (e a idempotência os recusaria)
if (!defined('MP_BASE')) define('MP_BASE', 900000000 + (time() % 1000000) * 100);

$mockDir = sys_get_temp_dir() . '/gds_mock_mp_' . getmypid();
@mkdir($mockDir, 0700, true);
$mock = proc_open([PHP_BINARY, '-S', '127.0.0.1:8096', dirname(__DIR__) . '/ambiente/mock_mp.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, ['GDS_MOCK_MP_DIR' => $mockDir]);
usleep(400000);
putenv('GDS_MP_BASE_URL=http://127.0.0.1:8096');
$tokenAntes = get_config('mercadopago_access_token', '');
set_config('mercadopago_access_token', 'TEST-token-de-simulador');
$alertasAntes = get_config('prosp_alerta_whats', '');

$empresaA = (int)$pdo->query("SELECT id FROM empresas ORDER BY id LIMIT 1")->fetchColumn();
// Empresa só deste teste (sem cobrança aberta de outras suítes)
$empresaMp = (int)$pdo->query("INSERT INTO empresas (nome, slug, email, status) VALUES ('MP Teste Unidade', 'mp-teste-" . MP_BASE . "', 'mp" . MP_BASE . "@teste.local', 'pendente') RETURNING id")->fetchColumn();
$cobranca = function ($valor) use ($pdo, $empresaA) {
    $st = $pdo->prepare("INSERT INTO pagamentos_assinaturas (empresa_id, valor, vencimento, status) VALUES (?, ?, CURRENT_DATE + 3, 'pendente') RETURNING id");
    $st->execute([$empresaA, $valor]); return (int)$st->fetchColumn();
};
$pagMp = function ($mpId, $cobId, $status, $valor, $moeda = 'BRL') use ($mockDir) {
    file_put_contents("$mockDir/pay_$mpId.json", json_encode(['id' => $mpId, 'external_reference' => 'gds-assin-' . $cobId, 'status' => $status,
        'transaction_amount' => $valor, 'currency_id' => $moeda, 'payment_type_id' => 'pix']));
};
$linha = fn($id) => $pdo->query("SELECT * FROM pagamentos_assinaturas WHERE id=" . (int)$id)->fetch();
$eventos = fn($id, $tipo) => (int)$pdo->query("SELECT COUNT(*) FROM pagamentos_eventos WHERE pagamento_id=" . (int)$id . " AND tipo=" . $pdo->quote($tipo))->fetchColumn();
$cerebroPag = fn() => (int)$pdo->query("SELECT COUNT(*) FROM cerebro_eventos WHERE tipo='pagamento'")->fetchColumn();

teste('mp: cobrança emitida gera link e NÃO conta como recebido', function () use ($cobranca, $linha, $eventos) {
    $r = mp_cobranca_nova($GLOBALS['empresaMp'], 1000);
    if (empty($r['ok'])) return 'sem link: ' . ($r['erro'] ?? '');
    $l = $linha($r['pagamento_id']);
    return ($l['status'] === 'pendente' && $l['pago_em'] === null && $l['link_pagamento'] && $eventos($r['pagamento_id'], 'cobranca_emitida') === 1) ?: json_encode($l);
});
teste('mp: cobrança duplicada para a mesma empresa reaproveita a aberta', function () {
    $a = mp_cobranca_nova($GLOBALS['empresaMp'], 1000); $e = $GLOBALS['empresaMp']; $b = mp_cobranca_nova($e, 1000);
    return ($a['pagamento_id'] === $b['pagamento_id']) ?: "$a[pagamento_id] x $b[pagamento_id]";
});
$c1 = $cobranca(1000);
teste('mp: pagamento aprovado e reconferido dá baixa (pago, valor pago, id do MP, evento no Cérebro)', function () use ($c1, $pagMp, $linha, $cerebroPag) {
    $antes = $cerebroPag();
    $pagMp(MP_BASE+1, $c1, 'approved', 1000);
    $r = mp_processar_pagamento((string)(MP_BASE+1));
    $l = $linha($c1);
    return (!empty($r['pago']) && $l['status'] === 'pago' && (float)$l['valor_pago'] === 1000.0 && $l['mp_payment_id'] === (string)(MP_BASE+1) && $cerebroPag() === $antes + 1) ?: json_encode([$r, $l]);
});
teste('mp: webhook duplicado não processa de novo', function () use ($c1, $linha, $eventos) {
    $venc = $linha($c1)['vencimento'] ?? null;
    $r = mp_processar_pagamento((string)(MP_BASE+1));
    return (!empty($r['ja_pago']) && $eventos($c1, 'pagamento_confirmado') === 1) ?: json_encode($r);
});
$c2 = $cobranca(1000);
teste('mp: valor pago menor que o cobrado não dá baixa', function () use ($c2, $pagMp, $linha, $eventos) {
    $pagMp(MP_BASE+2, $c2, 'approved', 500);
    $r = mp_processar_pagamento((string)(MP_BASE+2));
    return ($r['ok'] === false && $linha($c2)['status'] === 'pendente' && $eventos($c2, 'valor_divergente') === 1) ?: json_encode($r);
});
teste('mp: moeda diferente de real não dá baixa', function () use ($c2, $pagMp, $linha) {
    $pagMp(MP_BASE+3, $c2, 'approved', 1000, 'USD');
    $r = mp_processar_pagamento((string)(MP_BASE+3));
    return ($r['ok'] === false && $linha($c2)['status'] === 'pendente') ?: json_encode($r);
});
teste('mp: pagamento pendente (não aprovado) não dá baixa', function () use ($c2, $pagMp, $linha) {
    $pagMp(MP_BASE+4, $c2, 'pending', 1000);
    mp_processar_pagamento((string)(MP_BASE+4));
    return $linha($c2)['status'] === 'pendente';
});
teste('mp: o mesmo pagamento do MP não quita uma segunda cobrança', function () use ($c2, $pagMp, $linha) {
    $pagMp(MP_BASE+1, $c2, 'approved', 1000); // mesmo id do MP, apontando para outra cobrança
    mp_processar_pagamento((string)(MP_BASE+1));
    return $linha($c2)['status'] === 'pendente';
});
teste('mp: estorno marca estornado_em e sai do total recebido', function () use ($c1, $pagMp, $linha, $pdo) {
    $pagMp(MP_BASE+1, $c1, 'refunded', 1000);
    mp_processar_pagamento((string)(MP_BASE+1));
    $l = $linha($c1);
    $recebido = (float)$pdo->query("SELECT COALESCE(SUM(valor),0) FROM pagamentos_assinaturas WHERE id=$c1 AND status='pago' AND estornado_em IS NULL")->fetchColumn();
    return ($l['estornado_em'] !== null && $recebido === 0.0) ?: json_encode($l);
});
teste('mp: pagamento de outra origem (sem referência gds-assin) é ignorado', function () use ($pagMp, $mockDir) {
    file_put_contents("$mockDir/pay_" . (MP_BASE+9) . ".json", json_encode(['id' => MP_BASE+9, 'external_reference' => 'outra-coisa', 'status' => 'approved', 'transaction_amount' => 5, 'currency_id' => 'BRL']));
    return !empty(mp_processar_pagamento((string)(MP_BASE+9))['ignorado']);
});
teste('mp: rotina gera link para cobrança antiga sem link', function () use ($cobranca, $linha) {
    $c = $cobranca(1000);
    mp_rotina(5);
    return !empty($linha($c)['link_pagamento']) ?: 'sem link';
});
teste('mp: assinatura do webhook válida e inválida', function () {
    $seg = 'segredo-teste'; $ts = '1700000000';
    $v1 = hash_hmac('sha256', "id:123;request-id:abc;ts:$ts;", $seg);
    return (mp_assinatura_valida($seg, "ts=$ts,v1=$v1", 'abc', '123') && !mp_assinatura_valida($seg, "ts=$ts,v1=" . str_repeat('0', 64), 'abc', '123')
        && !mp_assinatura_valida($seg, '', 'abc', '123')) ?: 'falhou';
});
teste('mp: webhook HTTP com assinatura inválida responde 401', function () use ($pdo) {
    set_config('mp_webhook_secret', 'segredo-teste');
    $ch = curl_init('http://127.0.0.1:8090/api/mercadopago_webhook.php?type=payment&data_id=123');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => '{}', CURLOPT_HTTPHEADER => ['x-signature: ts=1,v1=' . str_repeat('a', 64), 'x-request-id: r1']]);
    curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    set_config('mp_webhook_secret', '');
    return $code === 401 ?: "HTTP $code";
});

set_config('mercadopago_access_token', $tokenAntes);
putenv('GDS_MP_BASE_URL=http://127.0.0.1:9');
proc_terminate($mock);
array_map('unlink', glob("$mockDir/*") ?: []); @rmdir($mockDir);
