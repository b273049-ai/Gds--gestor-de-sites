<?php
// Ciclo de vida do cliente do GDS: estágio de cada empresa, LTV e cancelamento (só leitura; dados criados e apagados aqui).
require_once $RAIZ . '/includes/migracoes.php';
gds_garantir_schema();
require_once $RAIZ . '/includes/inteligencia.php';
global $pdo;
$suf = getmypid() . '-' . time();
$novo = (int)$pdo->query("INSERT INTO empresas (nome, slug, email, status) VALUES ('CV Nova', 'cv-nova-$suf', 'cvn$suf@teste.local', 'ativo') RETURNING id")->fetchColumn();
$deve = (int)$pdo->query("INSERT INTO empresas (nome, slug, email, status, criado_em) VALUES ('CV Devedora', 'cv-deve-$suf', 'cvd$suf@teste.local', 'ativo', NOW() - INTERVAL '200 days') RETURNING id")->fetchColumn();
$canc = (int)$pdo->query("INSERT INTO empresas (nome, slug, email, status) VALUES ('CV Cancelada', 'cv-canc-$suf', 'cvc$suf@teste.local', 'cancelado') RETURNING id")->fetchColumn();
$pdo->exec("INSERT INTO pagamentos_assinaturas (empresa_id, valor, vencimento, status, pago_em) VALUES ($deve, 149.90, CURRENT_DATE - 60, 'pago', NOW() - INTERVAL '60 days'), ($deve, 149.90, CURRENT_DATE - 30, 'pago', NOW() - INTERVAL '30 days'), ($deve, 149.90, CURRENT_DATE - 5, 'pendente', NULL), ($deve, 999, CURRENT_DATE - 90, 'pago', NOW() - INTERVAL '90 days')");
$pdo->exec("UPDATE pagamentos_assinaturas SET estornado_em = NOW() WHERE empresa_id = $deve AND valor = 999");
$onde = function ($c, $nome) { foreach ($c['estagios'] as $k => $l) foreach ($l as $x) if ($x['nome'] === $nome) return [$k, $x]; return [null, null]; };

teste('ciclo de vida: cliente novo sem site vai para implantação com os passos que faltam', function () use ($onde) {
    [$k, $x] = $onde(intel_ciclo_vida(), 'CV Nova');
    return ($k === 'implantacao' && in_array('Site publicado', $x['faltam'], true) && in_array('Primeiro acesso ao painel', $x['faltam'], true)) ?: json_encode([$k, $x]);
});
teste('ciclo de vida: cobrança vencida há mais de 3 dias = inadimplente; LTV soma só o pago sem estorno', function () use ($onde) {
    [$k, $x] = $onde(intel_ciclo_vida(), 'CV Devedora');
    return ($k === 'inadimplente' && abs($x['pago'] - 299.80) < 0.01 && $x['pagamentos'] === 2) ?: json_encode([$k, $x]);
});
teste('ciclo de vida: cancelada fica fora dos estágios e entra na taxa de cancelamento', function () use ($onde) {
    $c = intel_ciclo_vida();
    [$k] = $onde($c, 'CV Cancelada');
    return ($k === null && $c['cancelados'] >= 1 && $c['taxa_cancelamento'] > 0 && $c['ltv_medio'] > 0) ?: json_encode([$k, $c['cancelados'], $c['taxa_cancelamento'], $c['ltv_medio']]);
});
$pdo->exec("DELETE FROM empresas WHERE id IN ($novo, $deve, $canc)");
