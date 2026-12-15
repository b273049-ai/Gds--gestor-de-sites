<?php
// Missão mestra, ciclo 2 (2026-12-15): imposto, comissão só com recebimento confirmado, lucro conhecido e
// rentabilidade por canal e por vendedor. Regra de ouro: só dinheiro que entrou (pago, sem estorno) conta como
// recebido; quando falta um dado (alíquota, despesas), o lucro aparece como "dados insuficientes" e diz o que falta.
require_once __DIR__ . '/../config/db.php';

const FIN_ALIQUOTA_MAX = 40.0;   // ninguém no Simples paga mais que isso; acima é erro de digitação
const FIN_CANAIS = [
    'indicacao' => 'Indicação de cliente',
    'vendedor' => 'Vendedor',
    'prospeccao' => 'Prospecção (piloto/IA)',
    'direto' => 'Direto (sem lead registrado)',
];
// SQL do valor efetivamente recebido de uma cobrança paga e não estornada
const FIN_SQL_RECEBIDO = "COALESCE(pa.valor_pago, pa.valor)";

// Alíquota de imposto sobre o recebido (ex.: Simples Nacional). null = o dono ainda não informou.
function fin_aliquota() {
    $v = trim(get_config('fin_aliquota_imposto', ''));
    if ($v === '' || !is_numeric($v)) return null;
    $v = (float)$v;
    return ($v >= 0 && $v <= FIN_ALIQUOTA_MAX) ? $v : null;
}

// Grava a alíquota com registro (quem, antes, depois). Risco médio: muda só o cálculo, não mexe em dinheiro.
function fin_definir_aliquota($texto, $quem) {
    $t = str_replace(['%', ' '], '', str_replace(',', '.', trim((string)$texto)));
    if ($t !== '' && (!is_numeric($t) || (float)$t < 0 || (float)$t > FIN_ALIQUOTA_MAX))
        return ['ok' => false, 'erro' => 'Informe a alíquota em %, entre 0 e ' . (int)FIN_ALIQUOTA_MAX . ' (ex.: 6 para o Simples).'];
    $novo = $t === '' ? '' : (string)round((float)$t, 2);
    $antes = get_config('fin_aliquota_imposto', '');
    if ($antes === $novo) return ['ok' => true, 'igual' => true];
    set_config('fin_aliquota_imposto', $novo);
    if (is_file(__DIR__ . '/cerebro.php')) {
        require_once __DIR__ . '/cerebro.php';
        $id = cerebro_mudanca('config_imposto', 'Alíquota de imposto ' . ($novo === '' ? 'apagada' : "definida em $novo%") . ' por ' . mb_substr((string)$quem, 0, 60),
            ['fin_aliquota_imposto' => $antes], ['fin_aliquota_imposto' => $novo], 'aplicada', 'admin', 'medio');
        if ($id) { global $pdo; try { $pdo->prepare("UPDATE cerebro_mudancas SET decidido_em=NOW(), decidido_por=?, resultado='Aplicado' WHERE id=?")->execute([mb_substr((string)$quem, 0, 80), $id]); } catch (Throwable $e) {} }
    }
    return ['ok' => true];
}

// ---------- comissão de vendedor: só com recebimento confirmado ----------

// Há pagamento confirmado e não estornado dessa empresa?
function fin_empresa_tem_recebimento($empresaId) {
    global $pdo;
    if (!(int)$empresaId) return false;
    $st = $pdo->prepare("SELECT 1 FROM pagamentos_assinaturas WHERE empresa_id=? AND status='pago' AND estornado_em IS NULL LIMIT 1");
    $st->execute([(int)$empresaId]);
    return (bool)$st->fetchColumn();
}

// Chamado depois de uma baixa (MP ou manual): libera a comissão das vendas daquela empresa que aguardavam pagamento.
function fin_comissao_ao_pagar($empresaId) {
    global $pdo;
    if (!fin_empresa_tem_recebimento($empresaId)) return 0;
    try {
        $st = $pdo->prepare("UPDATE vendas_vendedor SET status='pago', pago_em=NOW() WHERE empresa_id=? AND status='aguardando'");
        $st->execute([(int)$empresaId]);
        return $st->rowCount();
    } catch (PDOException $e) { return 0; }   // banco sem a tabela de vendedores
}

// Transição manual pedida no painel ou pelo Jarvis. "pago" (libera a comissão) exige recebimento confirmado do cliente.
// Devolve ['ok'=>bool, 'erro'=>?, 'nome'=>?]
function fin_venda_mudar($vendaId, $de, $para) {
    global $pdo;
    $permitidas = ['pago' => ['aguardando'], 'comissao_paga' => ['pago'], 'cancelada' => ['aguardando', 'pago'], 'aguardando' => ['cancelada']];
    $deList = $de === null ? ($permitidas[$para] ?? null) : (in_array($de, $permitidas[$para] ?? [], true) ? [$de] : null);
    if (!$deList) return ['ok' => false, 'erro' => 'Mudança de situação não permitida.'];
    $v = $pdo->prepare("SELECT id, empresa_id, cliente_nome, status FROM vendas_vendedor WHERE id=?");
    $v->execute([(int)$vendaId]);
    $v = $v->fetch();
    if (!$v || !in_array($v['status'], $deList, true)) return ['ok' => false, 'erro' => 'Essa venda já mudou de situação.'];
    if ($para === 'pago' && !fin_empresa_tem_recebimento($v['empresa_id']))
        return ['ok' => false, 'erro' => 'A comissão só é liberada quando o pagamento do cliente estiver confirmado (Financeiro → baixa ou Mercado Pago). '
            . ($v['empresa_id'] ? 'Esse cliente ainda não tem pagamento confirmado.' : 'Essa venda não está ligada a um cliente cadastrado.')];
    $marc = implode(',', array_fill(0, count($deList), '?'));
    $st = $pdo->prepare("UPDATE vendas_vendedor SET status=?,
            pago_em = CASE WHEN ?='pago' THEN NOW() ELSE pago_em END,
            comissao_paga_em = CASE WHEN ?='comissao_paga' THEN NOW() ELSE comissao_paga_em END
        WHERE id=? AND status IN ($marc)");
    $st->execute(array_merge([$para, $para, $para, (int)$vendaId], $deList));
    return $st->rowCount() ? ['ok' => true, 'nome' => $v['cliente_nome']] : ['ok' => false, 'erro' => 'Essa venda já mudou de situação.'];
}

// Estorno: a comissão ainda não paga volta a "aguardando"; a já paga ao vendedor só gera aviso (o dono decide).
function fin_comissao_apos_estorno($empresaId) {
    global $pdo;
    if (fin_empresa_tem_recebimento($empresaId)) return 0;
    try {
        $st = $pdo->prepare("UPDATE vendas_vendedor SET status='aguardando', pago_em=NULL WHERE empresa_id=? AND status='pago' RETURNING cliente_nome");
        $st->execute([(int)$empresaId]);
        $voltou = $st->rowCount();
        $pg = $pdo->prepare("SELECT cliente_nome, comissao FROM vendas_vendedor WHERE empresa_id=? AND status='comissao_paga'");
        $pg->execute([(int)$empresaId]);
        $pagas = $pg->fetchAll();
        if ($pagas || $voltou) {
            if (!function_exists('prosp_alertar') && is_file(__DIR__ . '/prospeccao.php')) require_once __DIR__ . '/prospeccao.php';
            if (function_exists('prosp_alertar')) prosp_alertar('⚠ Pagamento estornado: ' . ($voltou ? "$voltou comissão(ões) a pagar voltaram para \"aguardando\". " : '')
                . ($pagas ? 'Já foi paga ao vendedor a comissão de ' . $pagas[0]['cliente_nome'] . ': decida em Admin → Vendedores.' : ''));
        }
        return $voltou;
    } catch (PDOException $e) { return 0; }
}

// ---------- lucro conhecido do mês ----------

// Recebido, imposto, comissões, despesas e lucro do mês (YYYY-MM). Lucro só aparece com alíquota e despesas conhecidas.
function fin_lucro_mes($ym = '') {
    global $pdo;
    $ini = preg_match('/^\d{4}-\d{2}\z/', (string)$ym) ? $ym . '-01' : date('Y-m-01');
    $q = function ($sql, $p = []) use ($pdo) { try { $st = $pdo->prepare($sql); $st->execute($p); return $st->fetch() ?: []; } catch (PDOException $e) { return null; } };
    $rc = $q("SELECT COUNT(*) n, COALESCE(SUM(" . FIN_SQL_RECEBIDO . "),0) v FROM pagamentos_assinaturas pa
        WHERE pa.status='pago' AND pa.estornado_em IS NULL AND pa.pago_em >= ?::date AND pa.pago_em < ?::date + INTERVAL '1 month'", [$ini, $ini]);
    $recebido = round((float)($rc['v'] ?? 0), 2);
    $aliq = fin_aliquota();
    $imposto = $aliq === null ? null : round($recebido * $aliq / 100, 2);
    // Comissão é custo no mês em que o cliente pagou (a venda passou a "pago"), mesmo que o vendedor receba depois
    $cm = $q("SELECT COALESCE(SUM(comissao),0) v FROM vendas_vendedor WHERE status IN ('pago','comissao_paga') AND pago_em >= ?::date AND pago_em < ?::date + INTERVAL '1 month'", [$ini, $ini]);
    $comissoes = $cm === null ? 0.0 : round((float)($cm['v'] ?? 0), 2);
    // Despesas: só contam como conhecidas se o dono já lançou alguma (senão "zero" seria mentira)
    $temDesp = $q("SELECT COUNT(*) n FROM jarvis_despesas");
    $despesas = null;
    if ($temDesp && (int)$temDesp['n'] > 0 && is_file(__DIR__ . '/jarvis_dinheiro.php')) {
        require_once __DIR__ . '/jarvis_dinheiro.php';
        $d = $q('SELECT ' . jd_sql_despesa_mes("'$ini'::date") . ' AS v');   // $ini validado por regex (a expressão repete a data)
        $despesas = round((float)($d['v'] ?? 0), 2);
    }
    $falta = [];
    if ($aliq === null) $falta[] = 'a alíquota de imposto (Financeiro → Lucro)';
    if ($despesas === null) $falta[] = 'as despesas do mês (Jarvis → Dinheiro → lançar despesa)';
    $lucro = $falta ? null : round($recebido - $imposto - $comissoes - $despesas, 2);
    return ['mes' => substr($ini, 0, 7), 'recebido' => $recebido, 'pagamentos' => (int)($rc['n'] ?? 0), 'aliquota' => $aliq, 'imposto' => $imposto,
        'comissoes' => $comissoes, 'despesas' => $despesas, 'lucro' => $lucro, 'margem_pct' => ($lucro !== null && $recebido > 0) ? round($lucro / $recebido * 100, 1) : null,
        'falta' => $falta];
}

// ---------- rentabilidade por canal ----------

// Canal de cada empresa: indicação > vendedor > prospecção > direto. Sem lead registrado = direto.
function fin_sql_canal() {
    return "CASE WHEN EXISTS (SELECT 1 FROM prospects p WHERE p.empresa_id = e.id AND p.indicado_por IS NOT NULL) THEN 'indicacao'
        WHEN EXISTS (SELECT 1 FROM vendas_vendedor v WHERE v.empresa_id = e.id AND v.status <> 'cancelada')
          OR EXISTS (SELECT 1 FROM prospects p WHERE p.empresa_id = e.id AND p.vendedor_id IS NOT NULL) THEN 'vendedor'
        WHEN EXISTS (SELECT 1 FROM prospects p WHERE p.empresa_id = e.id) THEN 'prospeccao'
        ELSE 'direto' END";
}

// Recebido (confirmado), comissões e líquido por canal nos últimos $meses meses
function fin_rentabilidade_canais($meses = 12) {
    global $pdo;
    $meses = max(1, min(36, (int)$meses));
    try {
        $rs = $pdo->query("SELECT canal, COUNT(DISTINCT e_id) clientes, COUNT(*) FILTER (WHERE pago) pagamentos, COALESCE(SUM(rec),0) recebido FROM (
                SELECT e.id e_id, " . fin_sql_canal() . " canal, pa.id IS NOT NULL pago, " . FIN_SQL_RECEBIDO . " rec
                FROM empresas e LEFT JOIN pagamentos_assinaturas pa ON pa.empresa_id = e.id AND pa.status='pago' AND pa.estornado_em IS NULL
                     AND pa.pago_em >= NOW() - INTERVAL '$meses months'
                WHERE e.status IN ('ativo','pendente','suspenso','cancelado')) x GROUP BY canal")->fetchAll(PDO::FETCH_UNIQUE);
    } catch (PDOException $e) { $rs = []; }
    $com = [];
    try {
        $com = $pdo->query("SELECT 'vendedor' k, COALESCE(SUM(comissao),0) v FROM vendas_vendedor WHERE status IN ('pago','comissao_paga') AND pago_em >= NOW() - INTERVAL '$meses months'")->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch (PDOException $e) {}
    $aliq = fin_aliquota();
    $out = [];
    foreach (FIN_CANAIS as $k => $rot) {
        $r = $rs[$k] ?? ['clientes' => 0, 'pagamentos' => 0, 'recebido' => 0];
        $rec = round((float)$r['recebido'], 2); $c = round((float)($com[$k] ?? 0), 2);
        $out[$k] = ['rotulo' => $rot, 'clientes' => (int)$r['clientes'], 'pagamentos' => (int)$r['pagamentos'], 'recebido' => $rec, 'comissoes' => $c,
            'imposto' => $aliq === null ? null : round($rec * $aliq / 100, 2),
            'liquido' => $aliq === null ? null : round($rec - $c - $rec * $aliq / 100, 2),
            'por_cliente' => (int)$r['clientes'] > 0 && (int)$r['pagamentos'] > 0 ? round($rec / (int)$r['clientes'], 2) : null];
    }
    return ['meses' => $meses, 'aliquota' => $aliq, 'canais' => $out, 'suficiente' => array_sum(array_column($out, 'pagamentos')) >= 3];
}

// Rentabilidade por vendedor: vendas, quanto os clientes dele já pagaram (confirmado), comissão devida/paga e líquido
function fin_rentabilidade_vendedores($meses = 12) {
    global $pdo;
    $meses = max(1, min(36, (int)$meses));
    try {
        $rs = $pdo->query("SELECT u.id, u.nome,
                COUNT(v.id) FILTER (WHERE v.status <> 'cancelada') vendas,
                COUNT(v.id) FILTER (WHERE v.status = 'cancelada') canceladas,
                COALESCE(SUM(v.comissao) FILTER (WHERE v.status = 'pago'),0) a_pagar,
                COALESCE(SUM(v.comissao) FILTER (WHERE v.status = 'comissao_paga'),0) pagas,
                COALESCE((SELECT SUM(" . FIN_SQL_RECEBIDO . ") FROM pagamentos_assinaturas pa WHERE pa.status='pago' AND pa.estornado_em IS NULL
                    AND pa.pago_em >= NOW() - INTERVAL '$meses months'
                    AND pa.empresa_id IN (SELECT v2.empresa_id FROM vendas_vendedor v2 WHERE v2.vendedor_id = u.id AND v2.status <> 'cancelada')),0) recebido
            FROM usuarios u LEFT JOIN vendas_vendedor v ON v.vendedor_id = u.id AND v.criado_em >= NOW() - INTERVAL '$meses months'
            WHERE u.role = 'vendedor' GROUP BY u.id, u.nome ORDER BY recebido DESC, vendas DESC")->fetchAll();
    } catch (PDOException $e) { return []; }
    return array_map(function ($r) {
        $rec = round((float)$r['recebido'], 2); $com = round((float)$r['a_pagar'] + (float)$r['pagas'], 2);
        return ['id' => (int)$r['id'], 'nome' => $r['nome'], 'vendas' => (int)$r['vendas'], 'canceladas' => (int)$r['canceladas'], 'recebido' => $rec,
            'comissao_a_pagar' => round((float)$r['a_pagar'], 2), 'comissao_paga' => round((float)$r['pagas'], 2), 'liquido' => round($rec - $com, 2),
            'retorno' => $com > 0 ? round($rec / $com, 1) : null];
    }, $rs);
}
