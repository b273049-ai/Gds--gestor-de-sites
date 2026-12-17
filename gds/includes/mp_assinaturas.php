<?php
// ============================================================
// COBRANÇA DAS ASSINATURAS PELO MERCADO PAGO (sem baixa manual)
// • Link de pagamento (Checkout Pro: Pix, cartão e boleto) para cada cobrança.
// • A vendedora IA manda o link quando fecha a venda.
// • Pagou → o webhook (ou a rotina, de reserva) confirma, ativa a empresa,
//   avança o vencimento e avisa você e o cliente no WhatsApp.
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/mercadopago_helper.php';

function mp_plat_token() { return trim(get_config('mercadopago_access_token', '')); }
function mp_url_base() {
    $cfg = rtrim(get_config('plataforma_url', ''), '/');
    if ($cfg !== '') return $cfg;
    $host = preg_replace('/[^a-z0-9.\-:]/i', '', $_SERVER['HTTP_HOST'] ?? '');
    $https = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    return ($https ? 'https://' : 'http://') . $host;
}
function mp_webhook_url() { return mp_url_base() . '/api/mercadopago_webhook.php'; }

// Histórico financeiro e idempotência (migração 65). $chave única: o mesmo aviso nunca é registrado duas vezes.
// Devolve true quando gravou agora, false quando a chave já existia (ou a tabela ainda não existe → null).
function mp_evento($tipo, $pagamentoId, $empresaId, $dados = [], $chave = null) {
    global $pdo;
    try {
        $st = $pdo->prepare("INSERT INTO pagamentos_eventos (pagamento_id, empresa_id, tipo, chave, valor, valor_pago, mp_status, detalhe) VALUES (?,?,?,?,?,?,?,?)
            ON CONFLICT (chave) WHERE chave IS NOT NULL DO NOTHING");
        $st->execute([$pagamentoId ?: null, $empresaId ?: null, mb_substr($tipo, 0, 30), $chave !== null ? mb_substr($chave, 0, 120) : null,
            isset($dados['valor']) ? round((float)$dados['valor'], 2) : null, isset($dados['valor_pago']) ? round((float)$dados['valor_pago'], 2) : null,
            isset($dados['mp_status']) ? mb_substr((string)$dados['mp_status'], 0, 30) : null, isset($dados['detalhe']) ? mb_substr((string)$dados['detalhe'], 0, 300) : null]);
        return $st->rowCount() === 1;
    } catch (Throwable $e) { return null; }
}

// Link de pagamento de uma cobrança (reaproveita o que já foi gerado)
function mp_link_assinatura($pagamentoId) {
    global $pdo;
    $st = $pdo->prepare("SELECT pa.*, e.nome, e.email, e.slug FROM pagamentos_assinaturas pa JOIN empresas e ON e.id=pa.empresa_id WHERE pa.id=?");
    $st->execute([(int)$pagamentoId]);
    $pa = $st->fetch();
    if (!$pa) return ['ok' => false, 'erro' => 'Cobrança não encontrada.'];
    if ($pa['status'] === 'pago') return ['ok' => false, 'erro' => 'Esta cobrança já foi paga.'];
    if (!empty($pa['link_pagamento'])) return ['ok' => true, 'link' => $pa['link_pagamento']];
    if (mp_plat_token() === '') return ['ok' => false, 'erro' => 'Cole o Access Token do Mercado Pago em Configurações → Pagamentos.'];
    $marca = get_config('mkt_marca', '') ?: 'GDS Sites';
    $r = mp_criar_preferencia(mp_plat_token(), [
        'titulo' => "$marca · site da {$pa['nome']}", 'valor' => (float)$pa['valor'], 'referencia' => 'gds-assin-' . (int)$pa['id'],
        'email' => (string)$pa['email'], 'notificacao' => mp_webhook_url(), 'volta' => mp_url_base() . '/' . $pa['slug'], 'fatura' => $marca,
    ]);
    if (!$r['ok']) return $r;
    $pdo->prepare("UPDATE pagamentos_assinaturas SET link_pagamento=?, mp_preferencia=?, metodo=COALESCE(metodo, 'mercadopago') WHERE id=?")->execute([$r['link'], $r['id'], $pa['id']]);
    mp_evento('link_gerado', (int)$pa['id'], (int)$pa['empresa_id'], ['valor' => $pa['valor']], 'link:' . (int)$pa['id']);
    return ['ok' => true, 'link' => $r['link']];
}

// Cria a 1ª cobrança de uma empresa nova (ex.: a vendedora IA fechou) e devolve o link
function mp_cobranca_nova($empresaId, $valor, $planoId = null, $dias = 3) {
    global $pdo;
    if ((float)$valor <= 0 || mp_plat_token() === '') return ['ok' => false, 'erro' => 'Sem valor ou sem Mercado Pago configurado.'];
    $ja = $pdo->prepare("SELECT id FROM pagamentos_assinaturas WHERE empresa_id=? AND status IN ('pendente','atrasado') ORDER BY id DESC LIMIT 1");
    $ja->execute([(int)$empresaId]);
    $id = (int)$ja->fetchColumn();
    if (!$id) {
        $st = $pdo->prepare("INSERT INTO pagamentos_assinaturas (empresa_id, plano_id, valor, vencimento, status) VALUES (?,?,?, CURRENT_DATE + ?::int, 'pendente') RETURNING id");
        $st->execute([(int)$empresaId, $planoId ?: null, round((float)$valor, 2), (int)$dias]);
        $id = (int)$st->fetchColumn();
        mp_evento('cobranca_emitida', $id, (int)$empresaId, ['valor' => $valor], 'emitida:' . $id);
    }
    return mp_link_assinatura($id) + ['pagamento_id' => $id];
}

// Depois de uma baixa confirmada (Mercado Pago ou manual): prêmio da indicação, se houver. Nunca desfaz a baixa.
function mp_depois_da_baixa($empresaId) {
    try { require_once __DIR__ . '/prospeccao_vendedor.php'; prosp_indica_ao_pagar((int)$empresaId); }
    catch (Throwable $e) { error_log('GDS pós-baixa: ' . $e->getMessage()); }
    // Comissão do vendedor só é liberada com recebimento confirmado (o mesmo evento que vale para a indicação)
    try { require_once __DIR__ . '/financeiro_rentabilidade.php'; fin_comissao_ao_pagar((int)$empresaId); }
    catch (Throwable $e) { error_log('GDS pós-baixa (comissão): ' . mb_substr($e->getMessage(), 0, 200)); }
    // Só aqui o lead vira "fechado" e o teste de 7 dias acaba (sistema de fechamento, migração 69)
    try { require_once __DIR__ . '/prospeccao_fechamento.php'; pf_ao_pagar((int)$empresaId); }
    catch (Throwable $e) { error_log('GDS pós-baixa (fechado): ' . mb_substr($e->getMessage(), 0, 200)); }
}

// Dá baixa: pago, empresa ativa, vencimento avança 1 ciclo (mesma regra do Financeiro)
function mp_baixar_assinatura($pagamentoId, $metodo, $refGateway = null, $valorPago = null) {
    global $pdo;
    $pg = $pdo->prepare("SELECT pa.*, p.ciclo FROM pagamentos_assinaturas pa JOIN empresas e ON e.id = pa.empresa_id LEFT JOIN planos p ON p.id = e.plano_id WHERE pa.id=? AND pa.status <> 'pago'");
    $pg->execute([(int)$pagamentoId]);
    if (!($pg = $pg->fetch())) return null;
    $intervalo = ($pg['ciclo'] ?? 'mensal') === 'anual' ? '1 year' : '1 month';
    $pdo->beginTransaction();
    $up = $pdo->prepare("UPDATE pagamentos_assinaturas SET status='pago', pago_em=NOW(), metodo=?, referencia_gateway=COALESCE(?, referencia_gateway) WHERE id=? AND status <> 'pago'");
    $up->execute([mb_substr((string)$metodo, 0, 30), $refGateway, $pg['id']]);
    if ($up->rowCount() !== 1) { $pdo->rollBack(); return null; } // outro processo já deu baixa
    if ($valorPago !== null) {
        try { // id do Mercado Pago único: o mesmo pagamento não quita duas cobranças (migração 65)
            $pdo->exec('SAVEPOINT mp_id');
            $pdo->prepare("UPDATE pagamentos_assinaturas SET mp_payment_id=?, valor_pago=? WHERE id=?")->execute([$refGateway, round((float)$valorPago, 2), $pg['id']]);
            $pdo->exec('RELEASE SAVEPOINT mp_id');
        } catch (PDOException $e) {
            $pdo->exec('ROLLBACK TO SAVEPOINT mp_id');
            if ($e->getCode() === '23505') { $pdo->rollBack(); return null; } // esse pagamento já quitou outra cobrança
        }
    }
    $nv = $pdo->prepare("SELECT (GREATEST(COALESCE(e.vencimento, CURRENT_DATE), CURRENT_DATE) + INTERVAL '$intervalo')::date FROM empresas e WHERE e.id=?");
    $nv->execute([$pg['empresa_id']]); $novoVenc = $nv->fetchColumn();
    $pdo->prepare("UPDATE empresas SET status='ativo', vencimento=? WHERE id=?")->execute([$novoVenc, $pg['empresa_id']]);
    $pdo->prepare("UPDATE usuarios SET ativo=true WHERE empresa_id=?")->execute([$pg['empresa_id']]);
    $pdo->commit();
    mp_depois_da_baixa((int)$pg['empresa_id']);
    return $novoVenc;
}

// Confere um pagamento no Mercado Pago (o webhook só diz "mudou": a verdade vem da API).
// Regras: só pagamento aprovado, em real, com valor ≥ ao cobrado dá baixa; estorno/contestação marca estornado_em
// (não conta como recebido); cada (pagamento, status) é processado uma vez só (pagamentos_eventos.chave).
function mp_processar_pagamento($mpPaymentId) {
    global $pdo;
    $r = mp_api('GET', '/v1/payments/' . rawurlencode((string)$mpPaymentId), mp_plat_token());
    $p = $r['json'];
    if (empty($p['id'])) return ['ok' => false, 'erro' => $r['erro'] ?: 'pagamento não encontrado'];
    if (!preg_match('/^gds-assin-(\d+)$/', (string)($p['external_reference'] ?? ''), $m)) return ['ok' => true, 'ignorado' => 'não é assinatura'];
    $pagId = (int)$m[1];
    $status = (string)($p['status'] ?? '');
    $st = $pdo->prepare("SELECT pa.valor, pa.status AS pa_status, e.id empresa_id, e.nome, e.whatsapp, e.slug FROM pagamentos_assinaturas pa JOIN empresas e ON e.id=pa.empresa_id WHERE pa.id=?");
    $st->execute([$pagId]);
    $info = $st->fetch();
    if (!$info) return ['ok' => false, 'erro' => 'cobrança não existe'];
    $pago = round((float)($p['transaction_amount'] ?? 0), 2);
    $chave = 'mp:' . preg_replace('/\D/', '', (string)$p['id']) . ':' . preg_replace('/[^a-z_]/', '', $status);

    if (in_array($status, ['refunded', 'charged_back', 'cancelled'], true)) {
        if (mp_evento('estorno', $pagId, (int)$info['empresa_id'], ['valor' => $info['valor'], 'valor_pago' => $pago, 'mp_status' => $status], $chave) === false) return ['ok' => true, 'repetido' => true];
        try { $pdo->prepare("UPDATE pagamentos_assinaturas SET estornado_em=COALESCE(estornado_em, NOW()) WHERE id=? AND mp_payment_id=?")->execute([$pagId, (string)$p['id']]); } catch (PDOException $e) {}
        try { require_once __DIR__ . '/financeiro_conciliacao.php'; fin_indicacao_apos_estorno((int)$info['empresa_id']); } catch (Throwable $e) {}
        try { require_once __DIR__ . '/financeiro_rentabilidade.php'; fin_comissao_apos_estorno((int)$info['empresa_id']); } catch (Throwable $e) {}
        if ($info['pa_status'] === 'pago') {
            if (!function_exists('prosp_alertar') && is_file(__DIR__ . '/prospeccao.php')) require_once __DIR__ . '/prospeccao.php';
            if (function_exists('prosp_alertar')) prosp_alertar("⚠ Pagamento de {$info['nome']} voltou no Mercado Pago ($status). Não conta mais como recebido: confira em Admin → Financeiro.");
        }
        return ['ok' => true, 'estorno' => true];
    }
    if ($status !== 'approved') return ['ok' => true, 'status' => $status ?: '?'];
    if (($p['currency_id'] ?? 'BRL') !== 'BRL') {
        mp_evento('moeda_invalida', $pagId, (int)$info['empresa_id'], ['valor' => $info['valor'], 'valor_pago' => $pago, 'mp_status' => $status, 'detalhe' => (string)($p['currency_id'] ?? '')], $chave . ':moeda');
        return ['ok' => false, 'erro' => 'moeda diferente de real'];
    }
    if ($pago + 0.01 < (float)$info['valor']) {
        if (mp_evento('valor_divergente', $pagId, (int)$info['empresa_id'], ['valor' => $info['valor'], 'valor_pago' => $pago, 'mp_status' => $status], $chave . ':valor') && function_exists('prosp_alertar')) {
            prosp_alertar("⚠ {$info['nome']} pagou R$ " . number_format($pago, 2, ',', '.') . ' no Mercado Pago, menos que o cobrado (R$ ' . number_format((float)$info['valor'], 2, ',', '.') . '). Não dei baixa: confira.');
        }
        return ['ok' => false, 'erro' => 'valor pago menor que o cobrado'];
    }
    $venc = mp_baixar_assinatura($pagId, 'mercadopago ' . ($p['payment_type_id'] ?? ''), (string)$p['id'], $pago);
    if ($venc === null) return ['ok' => true, 'ja_pago' => true];
    mp_evento('pagamento_confirmado', $pagId, (int)$info['empresa_id'], ['valor' => $info['valor'], 'valor_pago' => $pago, 'mp_status' => $status], $chave);
    mp_avisar_pago($info, $venc);
    return ['ok' => true, 'pago' => true, 'vencimento' => $venc];
}

function mp_avisar_pago($info, $venc) {
    if (!function_exists('prosp_alertar') && is_file(__DIR__ . '/prospeccao.php')) require_once __DIR__ . '/prospeccao.php';
    if (function_exists('prosp_alertar')) prosp_alertar("💰 Pagamento confirmado: {$info['nome']} pagou R$ " . number_format((float)$info['valor'], 2, ',', '.') . " pelo Mercado Pago.\nEmpresa ativa até " . date('d/m/Y', strtotime($venc)) . '.');
    if (!empty($info['whatsapp']) && function_exists('wa_remetente') && ($rem = wa_remetente(['wa_modo' => 'plataforma']))) {
        try { wa_enviar_agora($rem, wa_numero($info['whatsapp']), "✅ Pagamento confirmado! O site da {$info['nome']} está ativo até " . date('d/m/Y', strtotime($venc)) . ". Obrigado pela confiança! 🙌\n" . mp_url_base() . '/' . $info['slug']); } catch (Throwable $e) {}
    }
}

// Reserva do webhook: procura no Mercado Pago as cobranças com link que ainda estão em aberto
function mp_rotina($limite = 15) {
    global $pdo;
    if (mp_plat_token() === '') return ['mp' => 'sem token'];
    try {
        $abertas = $pdo->query("SELECT id FROM pagamentos_assinaturas WHERE status IN ('pendente','atrasado') AND link_pagamento IS NOT NULL
            AND criado_em > NOW() - INTERVAL '45 days' ORDER BY id DESC LIMIT " . (int)$limite)->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) { return ['mp' => 'sem coluna']; }
    // Cobranças em aberto ainda sem link (ex.: criadas antes de o token ser configurado): gera o link aos poucos
    $links = 0;
    try {
        foreach ($pdo->query("SELECT id FROM pagamentos_assinaturas WHERE status IN ('pendente','atrasado') AND link_pagamento IS NULL AND valor > 0
            ORDER BY vencimento LIMIT 5")->fetchAll(PDO::FETCH_COLUMN) as $semLink) {
            if (!empty(mp_link_assinatura((int)$semLink)['ok'])) $links++;
        }
    } catch (Throwable $e) {}
    $pagos = 0;
    foreach ($abertas as $id) {
        $r = mp_api('GET', '/v1/payments/search?' . http_build_query(['external_reference' => 'gds-assin-' . (int)$id, 'status' => 'approved', 'limit' => 1]), mp_plat_token());
        $pid = $r['json']['results'][0]['id'] ?? null;
        if ($pid && !empty(mp_processar_pagamento($pid)['pago'])) $pagos++;
    }
    return ['mp' => count($abertas) . " cobrança(s) conferida(s), $pagos paga(s)" . ($links ? ", $links link(s) novo(s)" : '')];
}
