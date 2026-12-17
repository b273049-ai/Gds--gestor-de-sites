<?php
// Fases F e H — fila do ciclo comercial e funil financeiro (só leitura; dados criados e apagados aqui).
require_once $RAIZ . '/includes/migracoes.php';
gds_garantir_schema();
require_once $RAIZ . '/includes/inteligencia.php';
require_once $RAIZ . '/includes/jarvis.php';
require_once $RAIZ . '/includes/jarvis_dinheiro.php';
require_once $RAIZ . '/includes/cerebro_vendas.php';
global $pdo;
$sufixo = getmypid() . '-' . time();
$lead = (int)$pdo->query("INSERT INTO prospects (nome, whatsapp, cidade, status, ia_intencao, ultima_resposta_em) VALUES ('Ciclo Lead Interessado', '5511977770001', 'Teste', 'contatado', 'preco', NOW()) RETURNING id")->fetchColumn();
$lead2 = (int)$pdo->query("INSERT INTO prospects (nome, whatsapp, cidade, status, ia_intencao, ultima_resposta_em) VALUES ('Ciclo Lead Proposta', '5511977770002', 'Teste', 'negociando', 'interessado', NOW()) RETURNING id")->fetchColumn();
$prop = (int)$pdo->query("INSERT INTO comercial_propostas (prospect_id, token, titulo, conteudo, valor, criado_em) VALUES ($lead2, 'tok$sufixo', 'Proposta ciclo', '{}', 1000, NOW() - INTERVAL '3 days') RETURNING id")->fetchColumn();
$emp = (int)$pdo->query("INSERT INTO empresas (nome, slug, email, status) VALUES ('Ciclo Empresa', 'ciclo-$sufixo', 'ciclo$sufixo@teste.local', 'pendente') RETURNING id")->fetchColumn();
$cob = (int)$pdo->query("INSERT INTO pagamentos_assinaturas (empresa_id, valor, vencimento, status, criado_em) VALUES ($emp, 1000, CURRENT_DATE - 1, 'pendente', NOW() - INTERVAL '4 days') RETURNING id")->fetchColumn();
$nomes = fn($f, $k) => array_column($f[$k] ?? [], 'nome');

teste('ciclo: interessado sem proposta, proposta parada, cobrança aberta e implantação aparecem na etapa certa', function () use ($nomes) {
    $f = cerebro_ciclo_fila(50);
    $ok = in_array('Ciclo Lead Interessado', $nomes($f, 'sem_proposta'), true) && !in_array('Ciclo Lead Proposta', $nomes($f, 'sem_proposta'), true)
        && in_array('Ciclo Lead Proposta', $nomes($f, 'proposta_parada'), true) && in_array('Ciclo Empresa', $nomes($f, 'cobranca_aberta'), true)
        && in_array('Ciclo Empresa', $nomes($f, 'implantacao'), true);
    return $ok ?: json_encode(array_map(fn($x) => array_column($x, 'nome'), $f));
});
teste('ciclo: proposta aceita sem cobrança vai para "aceitaram e não foram cobrados"', function () use ($pdo, $prop, $nomes) {
    $pdo->exec("UPDATE comercial_propostas SET aceita_em = NOW() WHERE id=$prop");
    $f = cerebro_ciclo_fila(50);
    return (in_array('Ciclo Lead Proposta', $nomes($f, 'aceita_sem_cobranca'), true) && !in_array('Ciclo Lead Proposta', $nomes($f, 'proposta_parada'), true)) ?: json_encode($f['aceita_sem_cobranca']);
});
teste('funil: cobrança emitida conta em "cobrado" e não em "recebido"; estorno sai do recebido', function () use ($pdo, $cob, $emp) {
    $a = jd_funil();
    $pdo->exec("UPDATE pagamentos_assinaturas SET status='pago', pago_em=NOW(), valor_pago=1000 WHERE id=$cob");
    $b = jd_funil();
    $pdo->exec("UPDATE pagamentos_assinaturas SET estornado_em=NOW() WHERE id=$cob");
    $c = jd_funil();
    $ok = round($b["recebido"]["valor"] - $a["recebido"]["valor"], 2) == 1000 && round($c["recebido"]["valor"] - $a["recebido"]["valor"], 2) == 0
        && $c['estornado']['valor'] >= 1000 && $a['cobertura']['cobrado'] !== null;
    return $ok ?: json_encode([$a['recebido'], $b['recebido'], $c['recebido'], $c['estornado']]);
});
teste('funil: CAC só aparece com dado suficiente', function () {
    $f = jd_funil();
    return ($f['cac'] === null && $f['cac_motivo'] !== '') ?: json_encode([$f['cac'], $f['cac_motivo']]);
});
teste('funil: resumo do caixa (jd_resumo) não conta pagamento estornado', function () use ($pdo, $cob) {
    $r = jd_resumo();
    $pdo->exec("UPDATE pagamentos_assinaturas SET estornado_em=NULL WHERE id=$cob");
    $r2 = jd_resumo();
    $pdo->exec("UPDATE pagamentos_assinaturas SET estornado_em=NOW() WHERE id=$cob");
    return (round($r2["mes"] - $r["mes"], 2) == 1000) ?: json_encode([$r['mes'], $r2['mes']]);
});

// ---------- Régua de cobrança (D-3, D0, D+3, D+7, negociação) — só sugere; quem envia é o dono ----------
teste('régua: degraus D-3, D0, D+3, D+7 e negociação; D+1 e D+2 não incomodam', function () {
    $e = fn($d) => jd_regua_etapa($d, 15);
    $r = [$e(-3), $e(-1), $e(0), $e(1), $e(2), $e(3), $e(7), $e(15), $e(-4), $e(80)];
    return $r === ['antes', 'antes', 'dia', null, null, 'd3', 'd7', 'negociar', null, null] ?: json_encode($r);
});
teste('régua: mensalidade vencida há 3 dias vira 1 sugestão de cobrança (sem duplicar) e paga/estornada não', function () use ($pdo, $sufixo) {
    require_once $GLOBALS['RAIZ'] . '/includes/jarvis_acoes.php';
    $empR = (int)$pdo->query("INSERT INTO empresas (nome, slug, email, status, whatsapp) VALUES ('Régua Empresa', 'regua-$sufixo', 'regua$sufixo@teste.local', 'ativo', '5511977770099') RETURNING id")->fetchColumn();
    $ins = $pdo->prepare("INSERT INTO pagamentos_assinaturas (empresa_id, valor, vencimento, status) VALUES (?, 149.90, CURRENT_DATE - 3, ?) RETURNING id");
    $ins->execute([$empR, 'pendente']); $aberta = (int)$ins->fetchColumn();
    $ins->execute([$empR, 'pago']); $paga = (int)$ins->fetchColumn();
    jd_regua_gerar(); jd_regua_gerar();
    $n = fn($id) => (int)$pdo->query("SELECT COUNT(*) FROM jarvis_acoes WHERE chave LIKE 'cobranca:$id:%'")->fetchColumn();
    $st = (string)$pdo->query("SELECT status FROM jarvis_acoes WHERE chave = 'cobranca:$aberta:d3'")->fetchColumn();
    $r = [$n($aberta), $n($paga), $st];
    $pdo->exec("DELETE FROM jarvis_acoes WHERE chave LIKE 'cobranca:$aberta:%' OR chave LIKE 'cobranca:$paga:%'");
    $pdo->exec("DELETE FROM pagamentos_assinaturas WHERE empresa_id=$empR");
    $pdo->exec("DELETE FROM empresas WHERE id=$empR");
    // 'aguardando' = espera a aprovação do dono (nada é enviado sozinho)
    return ($r[0] === 1 && $r[1] === 0 && $r[2] === 'aguardando') ?: json_encode($r);
});

$pdo->exec("DELETE FROM pagamentos_assinaturas WHERE id=$cob");
$pdo->exec("DELETE FROM comercial_propostas WHERE id=$prop");
$pdo->exec("DELETE FROM empresas WHERE id=$emp");
$pdo->exec("DELETE FROM prospects WHERE id IN ($lead, $lead2)");
