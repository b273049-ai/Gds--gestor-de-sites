<?php
// Missão mestra, ciclo 2 — imposto, lucro conhecido, comissão só com recebimento confirmado e rentabilidade por canal.
require_once $RAIZ . '/includes/migracoes.php';
gds_garantir_schema();
require_once $RAIZ . '/includes/financeiro_conciliacao.php';
require_once $RAIZ . '/includes/financeiro_rentabilidade.php';
require_once $RAIZ . '/includes/jarvis_dinheiro.php';
global $pdo;
$sfx = substr((string)(getmypid() . time()), -6);
$GLOBALS['rt_emp'] = (int)$pdo->query("INSERT INTO empresas (nome, slug, email, status, vencimento) VALUES ('Rentab', 'rent-$sfx', 'rent$sfx@teste.local', 'pendente', CURRENT_DATE) RETURNING id")->fetchColumn();
$GLOBALS['rt_vend'] = (int)$pdo->query("SELECT id FROM usuarios WHERE role='vendedor' ORDER BY id LIMIT 1")->fetchColumn();
$GLOBALS['rt_aliq'] = get_config('fin_aliquota_imposto', '');

teste('funil do dinheiro: despesa do mês entra na margem (antes saía 0 por erro de parâmetro engolido)', function () use ($pdo) {
    $pdo->exec("INSERT INTO jarvis_despesas (descricao, valor, categoria, data, fixa) VALUES ('rt-desp', 37.5, 'outros', CURRENT_DATE, false)");
    $f = jd_funil(); $r = jd_resumo();
    $pdo->exec("DELETE FROM jarvis_despesas WHERE descricao='rt-desp'");
    return (abs($f['despesas'] - $r['despesa_mes']) < 0.01 && $f['despesas'] >= 37.5) ?: "funil {$f['despesas']} × resumo {$r['despesa_mes']}";
});
teste('funil do dinheiro: mês com texto estranho (quebra de linha, aspas) cai no mês atual', function () {
    return (jd_funil("2026-12\n")['mes'] === date('Y-m') && jd_funil("2026-12'--")['mes'] === date('Y-m')) ?: 'aceitou mês inválido';
});
teste('imposto: alíquota inválida é recusada; válida fica registrada com quem mudou (risco médio)', function () use ($pdo) {
    $r = [fin_definir_aliquota('abc', 'Dono')['ok'], fin_definir_aliquota('55', 'Dono')['ok'], fin_definir_aliquota('-1', 'Dono')['ok']];
    $ok = fin_definir_aliquota('6,5%', 'Dono Teste');
    $m = $pdo->query("SELECT risco, decidido_por FROM cerebro_mudancas WHERE tipo='config_imposto' ORDER BY id DESC LIMIT 1")->fetch();
    return ($r === [false, false, false] && $ok['ok'] && fin_aliquota() === 6.5 && $m['risco'] === 'medio' && $m['decidido_por'] === 'Dono Teste') ?: json_encode([$r, $ok, fin_aliquota(), $m]);
});
teste('lucro: sem alíquota ou sem despesas aparece "dados insuficientes" e diz o que falta', function () use ($pdo) {
    set_config('fin_aliquota_imposto', '');
    $n = (int)$pdo->query("SELECT COUNT(*) FROM jarvis_despesas")->fetchColumn();
    $l = fin_lucro_mes();
    return ($l['lucro'] === null && $l['imposto'] === null && count($l['falta']) === ($n ? 1 : 2)) ?: json_encode($l);
});
teste('lucro: com alíquota e despesas = recebido − imposto − comissões − despesas', function () use ($pdo) {
    set_config('fin_aliquota_imposto', '10');
    $pdo->exec("INSERT INTO jarvis_despesas (descricao, valor, categoria, data, fixa) VALUES ('rt-desp2', 20, 'outros', CURRENT_DATE, false)");
    $l = fin_lucro_mes();
    $pdo->exec("DELETE FROM jarvis_despesas WHERE descricao='rt-desp2'");
    $esperado = round($l['recebido'] - $l['recebido'] * 0.10 - $l['comissoes'] - $l['despesas'], 2);
    return ($l['lucro'] !== null && abs($l['lucro'] - $esperado) < 0.01 && $l['despesas'] >= 20 && !$l['falta']) ?: json_encode($l);
});
teste('comissão: não libera sem pagamento confirmado; a baixa do cliente libera sozinha; estorno devolve para "aguardando"', function () use ($pdo) {
    $emp = $GLOBALS['rt_emp'];
    if (!$GLOBALS['rt_vend']) return 'sem vendedor de teste';
    $vid = (int)$pdo->query("INSERT INTO vendas_vendedor (vendedor_id, empresa_id, cliente_nome, valor_criacao, comissao_pct, comissao) VALUES ({$GLOBALS['rt_vend']}, $emp, 'Rentab', 1000, 10, 100) RETURNING id")->fetchColumn();
    $st = fn() => $pdo->query("SELECT status FROM vendas_vendedor WHERE id=$vid")->fetchColumn();
    $r0 = fin_venda_mudar($vid, null, 'pago'); $s0 = $st();
    $pg = (int)$pdo->query("INSERT INTO pagamentos_assinaturas (empresa_id, valor, vencimento, status) VALUES ($emp, 1000, CURRENT_DATE, 'pendente') RETURNING id")->fetchColumn();
    $b = fin_baixa_manual($pg, 'pix', false, 'teste'); $s1 = $st();
    $pdo->exec("UPDATE pagamentos_assinaturas SET estornado_em=NOW() WHERE id=$pg");
    $v = fin_comissao_apos_estorno($emp); $s2 = $st();
    $r3 = fin_venda_mudar($vid, null, 'pago'); $s3 = $st();
    return (!$r0['ok'] && $s0 === 'aguardando' && $b['ok'] && $s1 === 'pago' && $v === 1 && $s2 === 'aguardando' && !$r3['ok'] && $s3 === 'aguardando')
        ?: json_encode([$r0, $s0, $b, $s1, $v, $s2, $r3, $s3]);
});
teste('comissão: comissão já paga ao vendedor NÃO é desfeita sozinha no estorno (só avisa)', function () use ($pdo) {
    $emp = $GLOBALS['rt_emp'];
    $pdo->exec("UPDATE vendas_vendedor SET status='comissao_paga', comissao_paga_em=NOW() WHERE empresa_id=$emp");
    $v = fin_comissao_apos_estorno($emp);
    $s = $pdo->query("SELECT status FROM vendas_vendedor WHERE empresa_id=$emp")->fetchColumn();
    return ($v === 0 && $s === 'comissao_paga') ?: "$v $s";
});
teste('canal: indicação > vendedor > prospecção > direto; recebido só conta pagamento confirmado sem estorno', function () use ($pdo) {
    $emp = $GLOBALS['rt_emp'];
    $canal = fn() => $pdo->query("SELECT " . fin_sql_canal() . " FROM empresas e WHERE e.id=$emp")->fetchColumn();
    $c1 = $canal();   // tem venda de vendedor
    $pdo->exec("DELETE FROM vendas_vendedor WHERE empresa_id=$emp");
    $c2 = $canal();   // sem lead nem venda
    $outro = (int)$pdo->query("SELECT id FROM empresas WHERE id <> $emp ORDER BY id LIMIT 1")->fetchColumn();
    $pid = (int)$pdo->query("INSERT INTO prospects (nome, whatsapp, status, origem_id, empresa_id, indicado_por) VALUES ('Lead RT', '11977770000', 'fechado', 'rt:$emp', $emp, $outro) RETURNING id")->fetchColumn();
    $c3 = $canal();
    $antes = fin_rentabilidade_canais(12)['canais']['indicacao']['recebido'];
    $pg = (int)$pdo->query("INSERT INTO pagamentos_assinaturas (empresa_id, valor, vencimento, status, pago_em) VALUES ($emp, 149.90, CURRENT_DATE, 'pago', NOW()) RETURNING id")->fetchColumn();
    $depois = fin_rentabilidade_canais(12)['canais']['indicacao']['recebido'];
    $pdo->exec("UPDATE pagamentos_assinaturas SET estornado_em=NOW() WHERE id=$pg");
    $estornado = fin_rentabilidade_canais(12)['canais']['indicacao']['recebido'];
    $pdo->exec("DELETE FROM prospects WHERE id=$pid");
    return ($c1 === 'vendedor' && $c2 === 'direto' && $c3 === 'indicacao' && abs($depois - $antes - 149.90) < 0.01 && abs($estornado - $antes) < 0.01)
        ?: json_encode([$c1, $c2, $c3, $antes, $depois, $estornado]);
});
teste('vendedores: rentabilidade lista cada vendedor com recebido, comissões e líquido', function () {
    $v = fin_rentabilidade_vendedores(12);
    $ok = $v && isset($v[0]['recebido'], $v[0]['comissao_a_pagar'], $v[0]['liquido']);
    // limpeza das linhas deste arquivo
    global $pdo; $emp = $GLOBALS['rt_emp'];
    $pdo->exec("DELETE FROM pagamentos_eventos WHERE empresa_id=$emp"); $pdo->exec("DELETE FROM pagamentos_assinaturas WHERE empresa_id=$emp");
    $pdo->exec("UPDATE empresas SET status='cancelado' WHERE id=$emp");
    set_config('fin_aliquota_imposto', $GLOBALS['rt_aliq']);
    return $ok ?: json_encode($v);
});
