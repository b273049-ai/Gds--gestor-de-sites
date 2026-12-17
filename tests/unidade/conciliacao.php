<?php
// Missão Mestra (2026-12-15) — conciliação com confirmação humana, estados financeiros e indicação com estorno.
// Nada fala com o Mercado Pago de verdade: sem token, o caminho "Mercado Pago" vira "informação insuficiente".
require_once $RAIZ . '/includes/migracoes.php';
gds_garantir_schema();
require_once $RAIZ . '/includes/financeiro_conciliacao.php';
require_once $RAIZ . '/includes/prospeccao_vendedor.php';
global $pdo;
$sfx = substr((string)(getmypid() . time()), -6);
$emp = (int)$pdo->query("INSERT INTO empresas (nome, slug, email, status, vencimento) VALUES ('Concilia', 'conc-$sfx', 'conc$sfx@teste.local', 'ativo', CURRENT_DATE - 20) RETURNING id")->fetchColumn();
$cobr = fn($dias, $st = 'atrasado') => (int)$pdo->query("INSERT INTO pagamentos_assinaturas (empresa_id, valor, vencimento, status) VALUES ($emp, 149.90, CURRENT_DATE - $dias, '$st') RETURNING id")->fetchColumn();
$status = fn($id) => $pdo->query("SELECT status FROM pagamentos_assinaturas WHERE id=$id")->fetchColumn();
$eventos = fn($id) => (int)$pdo->query("SELECT COUNT(*) FROM pagamentos_eventos WHERE tipo='conciliacao' AND pagamento_id=$id")->fetchColumn();
$tokenAntes = get_config('mercadopago_access_token', '');
set_config('mercadopago_access_token', '');

teste('conciliação: Pix direto SEM confirmar que viu o dinheiro não dá baixa nem registra', function () use ($cobr, $status, $eventos) {
    $id = $cobr(10);
    $r = fin_conciliar($id, 'pix_direto', '', false, '', 'teste');
    return (!$r['ok'] && $status($id) === 'atrasado' && $eventos($id) === 0) ?: json_encode($r);
});
teste('conciliação: Pix direto confirmado dá baixa uma vez (método pix), registra e não repete', function () use ($cobr, $status, $eventos, $pdo) {
    $id = $cobr(10);
    $r1 = fin_conciliar($id, 'pix_direto', 'comprovante no zap', true, '', 'teste');
    $r2 = fin_conciliar($id, 'pix_direto', '', true, '', 'teste');
    $met = $pdo->query("SELECT metodo FROM pagamentos_assinaturas WHERE id=$id")->fetchColumn();
    $baixas = (int)$pdo->query("SELECT COUNT(*) FROM pagamentos_eventos WHERE tipo='baixa_manual' AND pagamento_id=$id")->fetchColumn();
    return ($r1['ok'] && !$r2['ok'] && $status($id) === 'pago' && $met === 'pix' && $eventos($id) === 1 && $baixas === 1) ?: json_encode([$r1, $r2, $met, $baixas]);
});
teste('conciliação: "em aberto", "negociação" e "informação insuficiente" só registram (nada muda)', function () use ($cobr, $status, $eventos, $pdo, $emp) {
    $id = $cobr(10);
    $v = $pdo->query("SELECT vencimento FROM empresas WHERE id=$emp")->fetchColumn();
    foreach (['em_aberto', 'negociacao', 'info_insuficiente'] as $c) if (!fin_conciliar($id, $c, 'x', false, '', 'teste')['ok']) return "falhou $c";
    $cl = fin_classificacoes([$id])[$id]['categoria'] ?? '';
    return ($status($id) === 'atrasado' && $eventos($id) === 3 && $cl === 'info_insuficiente' && $pdo->query("SELECT vencimento FROM empresas WHERE id=$emp")->fetchColumn() === $v) ?: "cl=$cl";
});
teste('conciliação: Mercado Pago sem token não presume pagamento (fica "informação insuficiente")', function () use ($cobr, $status) {
    $id = $cobr(10);
    $semNumero = fin_conciliar($id, 'mercado_pago', '', false, '', 'teste');
    $r = fin_conciliar($id, 'mercado_pago', '', false, '123456789', 'teste');
    return (!$semNumero['ok'] && $r['ok'] && $r['categoria'] === 'info_insuficiente' && isset($r['aviso']) && $status($id) === 'atrasado') ?: json_encode([$semNumero, $r]);
});
teste('conciliação: categoria inventada e cobrança já paga ou cancelada são recusadas', function () use ($cobr) {
    $a = fin_conciliar($cobr(10), 'achei_que_pagou', '', true, '', 'teste');
    $b = fin_conciliar($cobr(10, 'cancelado'), 'em_aberto', '', false, '', 'teste');
    return (!$a['ok'] && !$b['ok']) ?: json_encode([$a, $b]);
});
teste('estados financeiros: cada cobrança cai em um estado só', function () {
    $h = '2026-12-15';
    $r = [fin_estado_cobranca(['status' => 'pago'], null, $h), fin_estado_cobranca(['status' => 'pago', 'estornado_em' => '2026-12-01'], null, $h),
          fin_estado_cobranca(['status' => 'cancelado'], null, $h), fin_estado_cobranca(['status' => 'pendente', 'vencimento' => '2026-12-20'], null, $h),
          fin_estado_cobranca(['status' => 'atrasado', 'vencimento' => '2026-12-13'], null, $h), fin_estado_cobranca(['status' => 'atrasado', 'vencimento' => '2026-12-01'], null, $h),
          fin_estado_cobranca(['status' => 'atrasado', 'vencimento' => '2026-12-01'], 'negociacao', $h), fin_estado_cobranca(['status' => 'atrasado', 'vencimento' => '2026-12-01'], 'em_aberto', $h)];
    return $r === ['recebido', 'estornado', 'cancelado', 'faturado', 'vencido', 'nao_conciliado', 'negociacao', 'vencido'] ?: json_encode($r);
});
teste('estados financeiros: sem proposta registrada mostra "dados insuficientes" (não zero)', function () use ($pdo) {
    $n = (int)$pdo->query("SELECT COUNT(*) FROM comercial_propostas")->fetchColumn();
    $r = fin_estados_resumo();
    return ($n === 0 ? $r['proposto'] === null && $r['contratado'] === null : is_array($r['proposto'])) && isset($r['recebido']['n']) ?: json_encode([$n, $r['proposto']]);
});
teste('indicação: estorno do pagamento que validou marca a indicação e NÃO tira dias de quem indicou', function () use ($pdo, $sfx) {
    $quem = (int)$pdo->query("INSERT INTO empresas (nome, slug, email, status, vencimento) VALUES ('Indica Est', 'ie-$sfx', 'ie$sfx@teste.local', 'ativo', CURRENT_DATE + 10) RETURNING id")->fetchColumn();
    $ind = (int)$pdo->query("INSERT INTO empresas (nome, slug, email, status, vencimento) VALUES ('Indicado Est', 'ide-$sfx', 'ide$sfx@teste.local', 'pendente', CURRENT_DATE) RETURNING id")->fetchColumn();
    $pdo->exec("INSERT INTO prospects (nome, whatsapp, cidade, status, fonte, indicado_por, indica_validacao, empresa_id) VALUES ('Indicado Est', '55119333$sfx', 'Teste', 'fechado', 'indicacao', $quem, 'valida', $ind)");
    $c = (int)$pdo->query("INSERT INTO pagamentos_assinaturas (empresa_id, valor, vencimento, status) VALUES ($ind, 149.90, CURRENT_DATE, 'pendente') RETURNING id")->fetchColumn();
    mp_baixar_assinatura($c, 'pix');
    $vPremio = $pdo->query("SELECT vencimento FROM empresas WHERE id=$quem")->fetchColumn();
    $pdo->exec("UPDATE pagamentos_assinaturas SET estornado_em=NOW() WHERE id=$c");
    $marcou = fin_indicacao_apos_estorno($ind);
    $val = $pdo->query("SELECT indica_validacao FROM prospects WHERE empresa_id=$ind")->fetchColumn();
    $de_novo = fin_indicacao_apos_estorno($ind);
    return ($marcou && $val === 'estornada' && !$de_novo && $pdo->query("SELECT vencimento FROM empresas WHERE id=$quem")->fetchColumn() === $vPremio
        && str_contains(prosp_indica_motivo('estornada'), 'estornado')) ?: json_encode([$marcou, $val, $de_novo]);
});
set_config('mercadopago_access_token', $tokenAntes);
// As cobranças fictícias deste arquivo não podem ficar em aberto: a rotina do MP (mercadopago.php) gera link só para
// as 5 mais antigas sem link, e estas tomariam a vaga da cobrança daquele teste.
$pdo->exec("UPDATE pagamentos_assinaturas SET status='cancelado' WHERE empresa_id=$emp AND status IN ('pendente','atrasado')");
