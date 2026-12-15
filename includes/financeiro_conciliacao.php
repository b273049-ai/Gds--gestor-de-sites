<?php
// ============================================================
// CONCILIAÇÃO E ESTADOS FINANCEIROS (Missão Mestra, 2026-12-15)
// Regra de ouro: o GDS não presume pagamento. Toda cobrança vencida é classificada por uma pessoa:
//   pix_direto / transferencia → o dono confirma que VIU o dinheiro na conta; só então dá baixa (método registrado)
//   mercado_pago               → só dá baixa depois de reconferir o pagamento na API do Mercado Pago (valor e status)
//   em_aberto / negociacao / info_insuficiente → só registra; nada muda na cobrança nem na empresa
// Cada classificação vira um evento em pagamentos_eventos (tipo 'conciliacao'), com quem fez e a nota: é o histórico.
// Sem tabela nova: a última classificação de cada cobrança é o evento mais recente dela.
// ============================================================

const FIN_CATEGORIAS = [
    'pix_direto'        => ['Recebi por Pix direto', 'baixa'],
    'transferencia'     => ['Recebi por transferência', 'baixa'],
    'mercado_pago'      => ['Foi pago pelo Mercado Pago', 'mp'],
    'em_aberto'         => ['Continua em aberto (cliente ainda deve)', 'registro'],
    'negociacao'        => ['Em negociação com o cliente', 'registro'],
    'info_insuficiente' => ['Informação insuficiente para decidir', 'registro'],
];

// Baixa manual de uma cobrança: ativa a empresa, empurra o vencimento um ciclo e (opcional) cria a próxima.
// Idempotente: só quem muda de "não pago" para "pago" segue. Devolve ['ok'=>bool, 'erro'|'vencimento'].
function fin_baixa_manual($pagamentoId, $metodo, $gerarProxima, $quem, $origem = 'Financeiro') {
    global $pdo;
    $metodo = in_array($metodo, ['pix', 'dinheiro', 'cartao', 'boleto', 'transferencia', 'manual'], true) ? $metodo : 'manual';
    $pg = $pdo->prepare("SELECT pa.*, p.ciclo, p.valor AS valor_plano, e.plano_id AS plano_atual FROM pagamentos_assinaturas pa
        JOIN empresas e ON e.id = pa.empresa_id LEFT JOIN planos p ON p.id = e.plano_id WHERE pa.id=? AND pa.status <> 'pago'");
    $pg->execute([(int)$pagamentoId]);
    if (!($pg = $pg->fetch())) return ['ok' => false, 'erro' => 'Essa cobrança já estava paga (ou não existe). Nada foi alterado.'];
    $intervalo = ($pg['ciclo'] ?? 'mensal') === 'anual' ? '1 year' : '1 month';
    try {
        $pdo->beginTransaction();
        $up = $pdo->prepare("UPDATE pagamentos_assinaturas SET status='pago', pago_em=NOW(), metodo=COALESCE(metodo, ?) WHERE id=? AND status <> 'pago'");
        $up->execute([$metodo, $pg['id']]);
        if ($up->rowCount() !== 1) { $pdo->rollBack(); return ['ok' => false, 'erro' => 'Essa cobrança já estava paga. Nada foi alterado.']; }
        $nv = $pdo->prepare("SELECT (GREATEST(?::date, CURRENT_DATE) + INTERVAL '$intervalo')::date AS d");
        $nv->execute([$pg['vencimento']]); $novoVenc = $nv->fetch()['d'];
        $pdo->prepare("UPDATE empresas SET status='ativo', vencimento=? WHERE id=?")->execute([$novoVenc, $pg['empresa_id']]);
        $pdo->prepare("UPDATE usuarios SET ativo=true WHERE empresa_id=?")->execute([$pg['empresa_id']]);
        if ($gerarProxima && $pg['plano_atual']) {
            $pdo->prepare("INSERT INTO pagamentos_assinaturas (empresa_id, plano_id, valor, vencimento, status) VALUES (?,?,?,?,'pendente')")
                ->execute([$pg['empresa_id'], $pg['plano_atual'], $pg['valor_plano'] ?? $pg['valor'], $novoVenc]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('GDS baixa manual: ' . mb_substr($e->getMessage(), 0, 200));
        return ['ok' => false, 'erro' => 'Não consegui registrar o pagamento agora. Nada foi alterado.'];
    }
    require_once __DIR__ . '/mp_assinaturas.php';
    mp_evento('baixa_manual', (int)$pg['id'], (int)$pg['empresa_id'], ['valor' => $pg['valor'], 'detalhe' => "Baixa manual no $origem ($metodo) por " . mb_substr((string)$quem, 0, 60)], 'baixa_manual:' . (int)$pg['id']);
    mp_depois_da_baixa((int)$pg['empresa_id']);
    return ['ok' => true, 'vencimento' => $novoVenc];
}

// Classifica uma cobrança em aberto. $confirmado = o dono marcou "vi o dinheiro na conta" (exigido para baixa).
function fin_conciliar($pagamentoId, $categoria, $nota, $confirmado, $mpPaymentId, $quem) {
    global $pdo;
    if (!isset(FIN_CATEGORIAS[$categoria])) return ['ok' => false, 'erro' => 'Escolha uma das opções.'];
    $st = $pdo->prepare("SELECT id, empresa_id, valor, status FROM pagamentos_assinaturas WHERE id=?");
    $st->execute([(int)$pagamentoId]);
    $pg = $st->fetch();
    if (!$pg) return ['ok' => false, 'erro' => 'Cobrança não encontrada.'];
    if (!in_array($pg['status'], ['pendente', 'atrasado'], true)) return ['ok' => false, 'erro' => 'Só cobrança em aberto pode ser conciliada (esta está "' . $pg['status'] . '").'];
    $nota = mb_substr(trim(preg_replace('/\s+/', ' ', (string)$nota)), 0, 200);
    $tipo = FIN_CATEGORIAS[$categoria][1];
    $res = ['ok' => true];
    if ($tipo === 'baixa') {
        if (!$confirmado) return ['ok' => false, 'erro' => 'Para dar baixa, marque que você conferiu o dinheiro na conta. Sem isso, escolha "Informação insuficiente".'];
        $res = fin_baixa_manual((int)$pg['id'], $categoria === 'pix_direto' ? 'pix' : 'transferencia', true, $quem, 'Conciliar');
        if (!$res['ok']) return $res;
    } elseif ($tipo === 'mp') {
        $mpId = preg_replace('/\D/', '', (string)$mpPaymentId);
        if ($mpId === '' || strlen($mpId) > 20) return ['ok' => false, 'erro' => 'Informe o número do pagamento no Mercado Pago (só dígitos) para o GDS conferir.'];
        require_once __DIR__ . '/mp_assinaturas.php';
        if (trim(get_config('mercadopago_access_token', '')) === '') {
            $categoria = 'info_insuficiente';
            $nota = trim('MP ' . $mpId . ' informado, mas sem token do Mercado Pago para conferir. ' . $nota);
            $res = ['ok' => true, 'aviso' => 'Sem o token do Mercado Pago não dá para conferir: ficou como "informação insuficiente" (nada mudou na cobrança).'];
        } else {
            $r = mp_processar_pagamento($mpId);
            $pago = $pdo->prepare("SELECT status FROM pagamentos_assinaturas WHERE id=?"); $pago->execute([(int)$pg['id']]);
            if (($pago->fetchColumn()) !== 'pago') {
                $categoria = 'info_insuficiente';
                $nota = trim('MP ' . $mpId . ' não confirmou esta cobrança (' . ($r['erro'] ?? $r['ignorado'] ?? $r['status'] ?? 'sem baixa') . '). ' . $nota);
                $res = ['ok' => true, 'aviso' => 'O Mercado Pago não confirmou este pagamento para esta cobrança. Nada mudou; ficou como "informação insuficiente".'];
            }
        }
    }
    require_once __DIR__ . '/mp_assinaturas.php';
    mp_evento('conciliacao', (int)$pg['id'], (int)$pg['empresa_id'],
        ['valor' => $pg['valor'], 'detalhe' => $categoria . ' — ' . mb_substr((string)$quem, 0, 60) . ($nota !== '' ? ': ' . $nota : '')],
        'conciliacao:' . (int)$pg['id'] . ':' . bin2hex(random_bytes(4)));
    $res['categoria'] = $categoria;
    return $res;
}

// Última classificação de cada cobrança: [pagamento_id => ['categoria','quem_nota','em']]
function fin_classificacoes(array $ids = []) {
    global $pdo;
    try {
        $sql = "SELECT DISTINCT ON (pagamento_id) pagamento_id, detalhe, criado_em FROM pagamentos_eventos WHERE tipo='conciliacao'"
            . ($ids ? ' AND pagamento_id IN (' . implode(',', array_map('intval', $ids)) . ')' : '') . " ORDER BY pagamento_id, criado_em DESC, id DESC";
        $out = [];
        foreach ($pdo->query($sql)->fetchAll() as $r) {
            $cat = strtok((string)$r['detalhe'], ' ');
            if (!isset(FIN_CATEGORIAS[$cat])) continue;
            $out[(int)$r['pagamento_id']] = ['categoria' => $cat, 'texto' => trim(mb_substr((string)$r['detalhe'], strlen($cat) + 4)), 'em' => $r['criado_em']];
        }
        return $out;
    } catch (Throwable $e) { return []; }
}

// Estado financeiro de UMA cobrança (pura, testável)
//   recebido · estornado · cancelado · faturado (a vencer) · vencido · negociacao · nao_conciliado
function fin_estado_cobranca(array $c, $categoria = null, $hoje = null) {
    $hoje = $hoje ?? date('Y-m-d');
    if (!empty($c['estornado_em'])) return 'estornado';
    if (($c['status'] ?? '') === 'pago') return 'recebido';
    if (($c['status'] ?? '') === 'cancelado') return 'cancelado';
    $venc = (string)($c['vencimento'] ?? '');
    if ($venc === '' || $venc >= $hoje) return 'faturado';
    if ($categoria === 'negociacao') return 'negociacao';
    if ($categoria === 'em_aberto') return 'vencido';
    if ((strtotime($hoje) - strtotime($venc)) / 86400 > 3) return 'nao_conciliado';
    return 'vencido';
}

const FIN_ESTADOS = [
    'proposto'       => 'Proposto (proposta enviada, sem aceite)',
    'contratado'     => 'Contratado (proposta aceita)',
    'faturado'       => 'Faturado, a vencer',
    'vencido'        => 'Vencido',
    'negociacao'     => 'Em negociação',
    'nao_conciliado' => 'Não conciliado (vencido há mais de 3 dias, sem classificação)',
    'recebido'       => 'Recebido',
    'estornado'      => 'Estornado',
    'cancelado'      => 'Cancelado',
];

// Retrato do dinheiro por estado: [estado => ['n','valor'] ou null quando não há dado para medir]
function fin_estados_resumo() {
    global $pdo;
    $r = array_fill_keys(array_keys(FIN_ESTADOS), ['n' => 0, 'valor' => 0.0]);
    $cob = $pdo->query("SELECT id, status, vencimento, estornado_em, COALESCE(valor_pago, valor) valor FROM pagamentos_assinaturas WHERE criado_em > NOW() - INTERVAL '2 years' OR status IN ('pendente','atrasado')")->fetchAll();
    $cls = fin_classificacoes();
    foreach ($cob as $c) {
        $e = fin_estado_cobranca($c, $cls[(int)$c['id']]['categoria'] ?? null);
        $r[$e]['n']++; $r[$e]['valor'] += (float)$c['valor'];
    }
    try {
        $p = $pdo->query("SELECT COUNT(*) FILTER (WHERE aceita_em IS NULL) pn, COALESCE(SUM(valor) FILTER (WHERE aceita_em IS NULL),0) pv,
            COUNT(*) FILTER (WHERE aceita_em IS NOT NULL) cn, COALESCE(SUM(valor) FILTER (WHERE aceita_em IS NOT NULL),0) cv, COUNT(*) FILTER (WHERE valor IS NULL) sem_valor
            FROM comercial_propostas")->fetch();
        $r['proposto'] = ['n' => (int)$p['pn'], 'valor' => (float)$p['pv'], 'sem_valor' => (int)$p['sem_valor']];
        $r['contratado'] = ['n' => (int)$p['cn'], 'valor' => (float)$p['cv']];
        if ((int)$p['pn'] + (int)$p['cn'] === 0) $r['proposto'] = $r['contratado'] = null;   // nenhuma proposta registrada: dados insuficientes
    } catch (Throwable $e) { $r['proposto'] = $r['contratado'] = null; }
    return $r;
}

// Estorno de um pagamento que validou uma indicação: o prêmio já dado NÃO é retirado sozinho (seria mexer no
// cliente por suposição). Marca a indicação e avisa o dono para decidir.
function fin_indicacao_apos_estorno($empresaId) {
    global $pdo;
    try {
        $ok = $pdo->prepare("SELECT COUNT(*) FROM pagamentos_assinaturas WHERE empresa_id=? AND status='pago' AND estornado_em IS NULL");
        $ok->execute([(int)$empresaId]);
        if ((int)$ok->fetchColumn() > 0) return false;   // ainda tem pagamento válido: a indicação continua de pé
        $st = $pdo->prepare("UPDATE prospects SET indica_validacao='estornada' WHERE empresa_id=? AND indica_premiado_em IS NOT NULL AND indica_validacao='valida' RETURNING nome, indicado_por");
        $st->execute([(int)$empresaId]);
        $p = $st->fetch();
        if (!$p) return false;
        $quem = $pdo->prepare("SELECT nome FROM empresas WHERE id=?"); $quem->execute([(int)$p['indicado_por']]);
        if (!function_exists('prosp_alertar') && is_file(__DIR__ . '/prospeccao.php')) require_once __DIR__ . '/prospeccao.php';
        if (function_exists('prosp_alertar')) prosp_alertar("⚠ O pagamento que validou a indicação de {$p['nome']} foi estornado. O mês grátis de " . ($quem->fetchColumn() ?: 'quem indicou') . " continua lá: decida em Admin → Empresas se quer ajustar o vencimento.");
        return true;
    } catch (Throwable $e) { error_log('GDS indicação estorno: ' . mb_substr($e->getMessage(), 0, 200)); return false; }
}
