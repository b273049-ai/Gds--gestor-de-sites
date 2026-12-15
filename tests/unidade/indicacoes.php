<?php
// Indicações entre clientes do GDS (Sessão 10 decisão 19 · Sessão 11 cartão 23): antifraude e prêmio só no 1º pagamento.
require_once $RAIZ . '/includes/migracoes.php';
gds_garantir_schema();
require_once $RAIZ . '/includes/prospeccao_vendedor.php';
require_once $RAIZ . '/includes/mp_assinaturas.php';
global $pdo;
$suf = substr((string)(getmypid() . time()), -6);
$nova = fn($nome, $wa, $st = 'ativo') => (int)$pdo->query("INSERT INTO empresas (nome, slug, email, status, whatsapp, vencimento) VALUES ('$nome', 'ind-" . strtolower(str_replace(' ', '', $nome)) . "-$suf', 'ind$suf" . rand(1000, 9999) . "@teste.local', '$st', '$wa', CURRENT_DATE + 10) RETURNING id")->fetchColumn();
$quem = $nova('Indicadora', "55119888$suf");
$cliente = $nova('JaCliente', "55119777$suf");
$pdo->exec("INSERT INTO prospects (nome, whatsapp, cidade, status, contatado_em) VALUES ('Ja Prospect', '55119666$suf', 'Teste', 'contatado', NOW())");
$venc = fn($id) => $pdo->query("SELECT vencimento FROM empresas WHERE id=$id")->fetchColumn();

teste('indicação: autoindicação, já cliente e já prospect contatado são barrados; número novo vale', function () use ($quem, $suf) {
    $r = [prosp_indica_validar($quem, "119888$suf"), prosp_indica_validar($quem, "55119777$suf"), prosp_indica_validar($quem, "(11) 9666-$suf"), prosp_indica_validar($quem, "55119555$suf")];
    return $r === ['autoindicacao', 'ja_cliente', 'ja_prospect', 'valida'] ?: json_encode($r);
});

// Indicado válido que vira cliente
$indicado = $nova('Indicado', "55119555$suf", 'pendente');
$pdo->exec("INSERT INTO prospects (nome, whatsapp, cidade, status, fonte, indicado_por, indica_validacao, empresa_id) VALUES ('Indicado', '55119555$suf', 'Teste', 'fechado', 'indicacao', $quem, 'valida', $indicado)");
$cob = (int)$pdo->query("INSERT INTO pagamentos_assinaturas (empresa_id, valor, vencimento, status) VALUES ($indicado, 149.90, CURRENT_DATE, 'pendente') RETURNING id")->fetchColumn();

teste('indicação: virar cliente não premia; o prêmio só sai na baixa do primeiro pagamento', function () use ($quem, $venc, $cob) {
    $antes = $venc($quem);
    $semPagar = prosp_indica_ao_pagar(0);        // nada a premiar
    mp_baixar_assinatura($cob, 'pix');
    $depois = $venc($quem);
    return (!$semPagar && strtotime($depois) - strtotime($antes) === 30 * 86400) ?: "antes $antes depois $depois";
});
teste('indicação: prêmio é único (segunda baixa ou nova chamada não dá outro mês)', function () use ($quem, $venc, $indicado, $pdo) {
    $antes = $venc($quem);
    $c2 = (int)$pdo->query("INSERT INTO pagamentos_assinaturas (empresa_id, valor, vencimento, status) VALUES ($indicado, 149.90, CURRENT_DATE + 30, 'pendente') RETURNING id")->fetchColumn();
    mp_baixar_assinatura($c2, 'pix');
    $de_novo = prosp_indica_ao_pagar($indicado);
    return ($venc($quem) === $antes && !$de_novo) ?: 'ganhou de novo';
});
teste('indicação: indicação barrada (autoindicação) nunca premia, mesmo pagando', function () use ($quem, $venc, $pdo, $suf, $nova) {
    $outra = $nova('Auto', "55119444$suf", 'pendente');
    $pdo->exec("INSERT INTO prospects (nome, whatsapp, cidade, status, fonte, indicado_por, indica_validacao, empresa_id) VALUES ('Auto', '55119444$suf', 'Teste', 'fechado', 'indicacao', $quem, 'autoindicacao', $outra)");
    $antes = $venc($quem);
    return (!prosp_indica_ao_pagar($outra) && $venc($quem) === $antes) ?: 'premiou indicação barrada';
});
teste('indicação: quem indicou e foi cancelado não ganha', function () use ($pdo, $suf, $nova, $venc) {
    $q2 = $nova('Cancelada', "55119333$suf", 'cancelado');
    $ind2 = $nova('Indicado2', "55119222$suf", 'pendente');
    $pdo->exec("INSERT INTO prospects (nome, whatsapp, cidade, status, fonte, indicado_por, indica_validacao, empresa_id) VALUES ('Indicado2', '55119222$suf', 'Teste', 'fechado', 'indicacao', $q2, 'valida', $ind2)");
    $antes = $venc($q2);
    return (!prosp_indica_ao_pagar($ind2) && $venc($q2) === $antes) ?: 'cancelada ganhou';
});
$pdo->exec("DELETE FROM prospects WHERE whatsapp LIKE '55119%$suf'");
$pdo->exec("DELETE FROM empresas WHERE slug LIKE 'ind-%-$suf'");
