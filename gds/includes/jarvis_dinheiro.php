<?php
// ============================================================
// JARVIS — DINHEIRO (etapa 8). Sem IA. Usa as mensalidades (pagamentos_assinaturas), os planos, a saúde dos
// clientes (inteligencia.php) e a tabela nova jarvis_despesas (migração 57).
//   • Entradas da semana e do mês, a receber, comparação com o mês passado e alerta de queda.
//   • Despesas por texto ou voz ("gastei 50 de anúncio"), categorias e custos fixos mensais.
//   • Lucro do mês, por cliente e por plano; gráfico de 6 meses; previsão de caixa de 3 meses.
//   • Régua de cobrança (antes, no dia, 3 e 7 dias depois e negociação), segunda via com link do Mercado Pago:
//     tudo vira sugestão na aba Aprovações e só sai com o "ok" do dono.
//   • Preço sugerido por nicho e cidade, simulador de reajuste e clientes pagando abaixo da tabela.
// ============================================================
require_once __DIR__ . '/jarvis.php';
require_once __DIR__ . '/inteligencia.php';

const JD_CATEGORIAS = ['hospedagem' => 'Hospedagem', 'ia' => 'IA', 'anuncio' => 'Anúncio', 'ferramentas' => 'Ferramentas', 'outros' => 'Outros'];

function jd_q($sql, $params = []) {
    global $pdo;
    try { $st = $pdo->prepare($sql); $st->execute($params); return $st->fetchAll(); } catch (PDOException $e) { return []; }
}
function jd_um($sql, $params = []) { $r = jd_q($sql, $params); return $r ? $r[0] : []; }
function jd_tem_despesas() {
    static $tem = null;
    if ($tem === null) $tem = (bool)(jd_um("SELECT to_regclass('public.jarvis_despesas') IS NOT NULL AS t")['t'] ?? false);
    return $tem;
}
function jd_real($v) { return (float)$v < 0 ? "−" . intel_dinheiro(abs((float)$v)) : intel_dinheiro($v); }

// Soma das despesas que contam num mês: avulsas da data + fixas que já existiam e não tinham sido desligadas.
// $m = expressão SQL do 1º dia do mês.
function jd_sql_despesa_mes($m) {
    return "(SELECT COALESCE(SUM(d.valor),0) FROM jarvis_despesas d WHERE (NOT d.fixa AND d.data >= $m AND d.data < $m + INTERVAL '1 month')
             OR (d.fixa AND d.data < $m + INTERVAL '1 month' AND (d.encerrada_em IS NULL OR d.encerrada_em >= $m)))";
}

// ---------- série mensal: receita, despesa e lucro ----------
function jd_serie($meses = 6) {
    $n = max(2, min(24, (int)$meses));
    $desp = jd_tem_despesas() ? jd_sql_despesa_mes('m') : '0';
    $rs = jd_q("SELECT to_char(m, 'YYYY-MM') AS ym,
            (SELECT COALESCE(SUM(valor),0) FROM pagamentos_assinaturas WHERE status='pago' AND estornado_em IS NULL AND pago_em >= m AND pago_em < m + INTERVAL '1 month') AS receita,
            $desp AS despesa
        FROM generate_series(date_trunc('month', CURRENT_DATE) - (?::int * INTERVAL '1 month'), date_trunc('month', CURRENT_DATE), INTERVAL '1 month') AS m ORDER BY m", [$n - 1]);
    $nomes = [1 => 'jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
    return array_map(fn($r) => ['ym' => $r['ym'], 'rotulo' => $nomes[(int)substr($r['ym'], 5, 2)] . '/' . substr($r['ym'], 2, 2),
        'receita' => round((float)$r['receita'], 2), 'despesa' => round((float)$r['despesa'], 2), 'lucro' => round((float)$r['receita'] - (float)$r['despesa'], 2)], $rs);
}

// Custo mensal de referência: custos fixos ativos + média das despesas avulsas dos últimos 3 meses
function jd_custo_mensal() {
    if (!jd_tem_despesas()) return ['fixo' => 0.0, 'variavel' => 0.0, 'total' => 0.0];
    $r = jd_um("SELECT COALESCE(SUM(valor) FILTER (WHERE fixa AND encerrada_em IS NULL AND data <= CURRENT_DATE),0) AS fixo,
            COALESCE(SUM(valor) FILTER (WHERE NOT fixa AND data >= date_trunc('month', CURRENT_DATE) - INTERVAL '3 months' AND data < date_trunc('month', CURRENT_DATE)),0) / 3.0 AS variavel
        FROM jarvis_despesas");
    $f = round((float)($r['fixo'] ?? 0), 2); $v = round((float)($r['variavel'] ?? 0), 2);
    return ['fixo' => $f, 'variavel' => $v, 'total' => round($f + $v, 2)];
}

// ---------- resumo do caixa ----------
function jd_resumo() {
    $r = jd_um("SELECT
        COALESCE(SUM(valor) FILTER (WHERE status='pago' AND estornado_em IS NULL AND pago_em >= date_trunc('week', CURRENT_DATE)),0) AS semana,
        COALESCE(SUM(valor) FILTER (WHERE status='pago' AND estornado_em IS NULL AND pago_em >= date_trunc('month', CURRENT_DATE)),0) AS mes,
        COALESCE(SUM(valor) FILTER (WHERE status='pago' AND estornado_em IS NULL AND pago_em >= date_trunc('month', CURRENT_DATE) - INTERVAL '1 month' AND pago_em < date_trunc('month', CURRENT_DATE)),0) AS mes_passado,
        COALESCE(SUM(valor) FILTER (WHERE status='pago' AND estornado_em IS NULL AND pago_em >= date_trunc('month', CURRENT_DATE) - INTERVAL '1 month' AND pago_em < NOW() - INTERVAL '1 month'),0) AS mes_passado_ate_hoje,
        COALESCE(SUM(valor) FILTER (WHERE status IN ('pendente','atrasado') AND vencimento BETWEEN CURRENT_DATE AND CURRENT_DATE + 7),0) AS receber_semana,
        COALESCE(SUM(valor) FILTER (WHERE status IN ('pendente','atrasado') AND vencimento >= CURRENT_DATE AND vencimento < date_trunc('month', CURRENT_DATE) + INTERVAL '1 month'),0) AS receber_mes,
        COALESCE(SUM(valor) FILTER (WHERE status IN ('pendente','atrasado') AND vencimento < CURRENT_DATE),0) AS atrasado,
        COUNT(*) FILTER (WHERE status IN ('pendente','atrasado') AND vencimento < CURRENT_DATE) AS atrasadas
        FROM pagamentos_assinaturas");
    $f = fn($k) => round((float)($r[$k] ?? 0), 2);
    $despMes = 0.0; $porCat = [];
    if (jd_tem_despesas()) {
        $despMes = (float)(jd_um('SELECT ' . jd_sql_despesa_mes("date_trunc('month', CURRENT_DATE)") . ' AS v')['v'] ?? 0);
        $m = "date_trunc('month', CURRENT_DATE)";
        foreach (jd_q("SELECT categoria, SUM(valor) AS v FROM jarvis_despesas d WHERE (NOT d.fixa AND d.data >= $m AND d.data < $m + INTERVAL '1 month')
                 OR (d.fixa AND d.data < $m + INTERVAL '1 month' AND (d.encerrada_em IS NULL OR d.encerrada_em >= $m)) GROUP BY categoria ORDER BY v DESC") as $c)
            $porCat[$c['categoria']] = round((float)$c['v'], 2);
    }
    $mes = $f('mes'); $antes = $f('mes_passado_ate_hoje');
    $variacao = $antes > 0 ? round(($mes - $antes) / $antes * 100, 1) : null;
    $limite = max(5, min(90, (int)get_config('jarvis_queda_pct', '15')));
    return ['semana' => $f('semana'), 'mes' => $mes, 'mes_passado' => $f('mes_passado'), 'mes_passado_ate_hoje' => $antes, 'variacao' => $variacao,
        'queda' => $variacao !== null && (int)date('j') >= 7 && $variacao <= -$limite, 'queda_limite' => $limite,
        'receber_semana' => $f('receber_semana'), 'receber_mes' => $f('receber_mes'), 'atrasado' => $f('atrasado'), 'atrasadas' => (int)($r['atrasadas'] ?? 0),
        'despesa_mes' => round($despMes, 2), 'por_categoria' => $porCat, 'lucro_mes' => round($mes - $despMes, 2)];
}

// Previsão de caixa de 3 meses: receita esperada (risco de cada cliente + vendas no funil) menos o custo mensal
function jd_previsao_3m() {
    $p = intel_previsao(); $c = jd_custo_mensal()['total'];
    $out = [];
    foreach (['mes1', 'mes2', 'mes3'] as $i => $k) {
        $ts = strtotime(date('Y-m-01') . ' +' . ($i + 1) . ' month');
        $out[] = ['rotulo' => ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'][(int)date('n', $ts) - 1] . '/' . date('y', $ts),
            'receita' => round((float)$p[$k], 2), 'custo' => $c, 'saldo' => round((float)$p[$k] - $c, 2)];
    }
    return $out;
}

// ---------- despesas ----------
function jd_categoria_de($texto) {
    $t = jarvis_normalizar($texto);
    $mapa = ['hospedagem' => '/(hosting|hostinger|hospedagem|servidor|dominio|supabase|ssl|vps|cloud)/u', 'ia' => '/(\bia\b|gemini|claude|openai|chatgpt|gpt|anthropic|eleven|intelig)/u',
        'anuncio' => '/(anuncio|ads|impulsion|trafego|patrocin|meta ads|google ads|panfleto|marketing)/u',
        'ferramentas' => '/(ferrament|canva|capcut|assinatura|software|app|aplicativo|plugin|zapier|notion|programa)/u'];
    foreach ($mapa as $cat => $re) if (preg_match($re, $t)) return $cat;
    return 'outros';
}

function jd_despesa_adicionar($descricao, $valor, $categoria = '', $data = '', $fixa = false, $origem = 'painel') {
    global $pdo;
    if (!jd_tem_despesas()) return ['ok' => false, 'erro' => 'O banco ainda está atualizando. Tente em 1 minuto.'];
    $descricao = mb_substr(trim(strip_tags((string)$descricao)), 0, 160);
    $valor = round((float)str_replace(',', '.', (string)$valor), 2);
    if ($descricao === '') return ['ok' => false, 'erro' => 'Diga com o que foi o gasto.'];
    if ($valor <= 0 || $valor > 1000000) return ['ok' => false, 'erro' => 'Valor inválido.'];
    $categoria = array_key_exists($categoria, JD_CATEGORIAS) ? $categoria : jd_categoria_de($descricao);
    $data = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$data) && strtotime($data) ? $data : date('Y-m-d');
    $origem = in_array($origem, ['painel', 'conversa', 'whatsapp'], true) ? $origem : 'painel';
    $st = $pdo->prepare("INSERT INTO jarvis_despesas (descricao, categoria, valor, data, fixa, origem) VALUES (?,?,?,?,?,?) RETURNING id");
    $st->execute([$descricao, $categoria, $valor, $data, $fixa ? 't' : 'f', $origem]);
    jarvis_registrar('dinheiro', ($fixa ? 'Custo fixo' : 'Despesa') . ' registrada: ' . $descricao . ' — ' . jd_real($valor) . ' (' . JD_CATEGORIAS[$categoria] . ')');
    return ['ok' => true, 'id' => (int)$st->fetchColumn(), 'categoria' => $categoria, 'valor' => $valor, 'descricao' => $descricao, 'fixa' => (bool)$fixa];
}

// Apaga despesa avulsa; custo fixo é "desligado" (deixa de contar dali em diante, os meses passados ficam certos)
function jd_despesa_remover($id) {
    global $pdo;
    if (!jd_tem_despesas()) return false;
    $d = jd_um("SELECT id, fixa, descricao FROM jarvis_despesas WHERE id = ?", [(int)$id]);
    if (!$d) return false;
    if ($d['fixa']) $pdo->prepare("UPDATE jarvis_despesas SET ativa = false, encerrada_em = CURRENT_DATE - 1 WHERE id = ? AND encerrada_em IS NULL")->execute([(int)$id]);
    else $pdo->prepare("DELETE FROM jarvis_despesas WHERE id = ? AND NOT fixa")->execute([(int)$id]);
    jarvis_registrar('dinheiro', ($d['fixa'] ? 'Desligou o custo fixo: ' : 'Apagou a despesa: ') . $d['descricao']);
    return true;
}

function jd_despesas_mes($limite = 50) {
    if (!jd_tem_despesas()) return [];
    return jd_q("SELECT * FROM jarvis_despesas WHERE NOT fixa AND data >= date_trunc('month', CURRENT_DATE) ORDER BY data DESC, id DESC LIMIT " . (int)$limite);
}
function jd_custos_fixos() {
    if (!jd_tem_despesas()) return [];
    return jd_q("SELECT * FROM jarvis_despesas WHERE fixa AND encerrada_em IS NULL ORDER BY valor DESC, id");
}

// "gastei 50 de anúncio", "paguei R$ 29,90 da Hostinger por mês", "despesa de 120 com Canva"
function jd_interpretar_despesa($texto) {
    $t = trim((string)$texto);
    if (!preg_match('/(?:r\$\s*)?(\d{1,6}(?:\.\d{3})*(?:,\d{1,2})?|\d{1,6}(?:\.\d{1,2})?)\s*(?:reais|real|conto|pila)?/iu', $t, $m, PREG_OFFSET_CAPTURE)) return null;
    $num = $m[1][0];
    $valor = str_contains($num, ',') ? (float)str_replace(',', '.', str_replace('.', '', $num)) : (float)$num;
    if ($valor <= 0) return null;
    $resto = trim(mb_substr($t, 0, $m[0][1]) . ' ' . substr($t, $m[0][1] + strlen($m[0][0])));
    $fixa = (bool)preg_match('/(por m[eê]s|todo m[eê]s|mensal|mensalidade|ao m[eê]s)/iu', $resto);
    $desc = preg_replace('/^(jarvis[,:]?\s+)?(eu\s+)?(gastei|paguei|comprei|investi|despesa|gasto|lan[cç]a(r)?( uma)?( despesa)?|anota(r)?( um)? gasto)(\s+de)?\s*/iu', '', $resto);
    $desc = preg_replace('/(por m[eê]s|todo m[eê]s|mensal|ao m[eê]s|hoje|ontem)/iu', '', $desc);
    $desc = trim(preg_replace('/^(de|do|da|dos|das|com|no|na|em|pra|para|pro)\s+/iu', '', trim(preg_replace('/\s+/', ' ', $desc))), " .,!");
    if ($desc === '') $desc = 'Gasto sem descrição';
    $data = preg_match('/\bontem\b/iu', $t) ? date('Y-m-d', strtotime('-1 day')) : date('Y-m-d');
    return ['valor' => round($valor, 2), 'descricao' => mb_strtoupper(mb_substr($desc, 0, 1)) . mb_substr($desc, 1, 159), 'fixa' => $fixa, 'data' => $data];
}

// ---------- lucro por cliente e por plano ----------
function jd_lucro_clientes() {
    $saude = array_values(array_filter(intel_saude_empresas(), fn($s) => ($s['status'] ?? '') === 'ativo'));
    $n = max(1, count($saude)); $custo = jd_custo_mensal()['total']; $rateio = round($custo / $n, 2);
    $out = array_map(fn($s) => ['id' => (int)$s['id'], 'nome' => $s['nome'], 'plano' => $s['plano_nome'] ?? '', 'mensal' => round((float)$s['mensal'], 2), 'custo' => $rateio,
        'lucro' => round((float)$s['mensal'] - $rateio, 2), 'risco' => $s['risco']], $saude);
    usort($out, fn($a, $b) => $b['lucro'] <=> $a['lucro']);
    return ['clientes' => $out, 'rateio' => $rateio, 'custo' => $custo];
}

function jd_planos_lucro() {
    $rateio = jd_lucro_clientes()['rateio'];
    $rs = jd_q("SELECT p.id, p.nome, p.valor, p.ciclo, COUNT(e.id) AS clientes,
            COALESCE(SUM(p.valor / CASE WHEN p.ciclo='anual' THEN 12 ELSE 1 END) FILTER (WHERE e.id IS NOT NULL),0) AS receita
        FROM planos p LEFT JOIN empresas e ON e.plano_id = p.id AND e.status = 'ativo' WHERE p.ativo GROUP BY p.id ORDER BY receita DESC, p.valor DESC");
    return array_map(fn($r) => ['nome' => $r['nome'], 'valor' => (float)$r['valor'], 'ciclo' => $r['ciclo'], 'clientes' => (int)$r['clientes'], 'receita' => round((float)$r['receita'], 2),
        'lucro' => round((float)$r['receita'] - $rateio * (int)$r['clientes'], 2)], $rs);
}

// ---------- preços ----------
function jd_preco_redondo($v) { return $v <= 0 ? 0.0 : max(9.9, ceil($v / 10) * 10 - 0.1); }

// Preço médio pago hoje por nicho ou cidade (clientes ativos) e o valor "redondo" sugerido para novos clientes
function jd_preco_por($por = 'nicho', $limite = 10) {
    $grupo = $por === 'cidade' ? "COALESCE(NULLIF(TRIM(pr.cidade),''), '(sem cidade)')" : "COALESCE(s.nome, '(sem nicho)')";
    $rs = jd_q("SELECT $grupo AS grupo, COUNT(*) AS clientes, AVG(p.valor / CASE WHEN p.ciclo='anual' THEN 12 ELSE 1 END) AS media,
            MIN(p.valor / CASE WHEN p.ciclo='anual' THEN 12 ELSE 1 END) AS minimo, MAX(p.valor / CASE WHEN p.ciclo='anual' THEN 12 ELSE 1 END) AS maximo
        FROM empresas e JOIN planos p ON p.id = e.plano_id LEFT JOIN segmentos s ON s.id = e.segmento_id
        LEFT JOIN LATERAL (SELECT cidade FROM prospects WHERE empresa_id = e.id ORDER BY id DESC LIMIT 1) pr ON true
        WHERE e.status = 'ativo' AND p.valor > 0 GROUP BY 1 ORDER BY clientes DESC, media DESC LIMIT " . max(1, min(30, (int)$limite)));
    require_once __DIR__ . '/comercial_pisos.php';
    $min = comercial_pisos()['mensal'];
    return array_map(fn($r) => ['grupo' => $r['grupo'], 'clientes' => (int)$r['clientes'], 'media' => round((float)$r['media'], 2), 'minimo' => round((float)$r['minimo'], 2),
        'maximo' => round((float)$r['maximo'], 2), 'sugerido' => max($min, jd_preco_redondo((float)$r['media']))], $rs);
}

// Ativos cuja última mensalidade paga ficou abaixo do valor do plano (desconto antigo, preço de amigo…)
function jd_abaixo_tabela($limite = 20) {
    return array_map(fn($r) => $r + ['diferenca' => round((float)$r['tabela'] - (float)$r['pago'], 2)], jd_q("SELECT e.id, e.nome, p.nome AS plano, p.valor AS tabela, u.valor AS pago
        FROM empresas e JOIN planos p ON p.id = e.plano_id
        JOIN LATERAL (SELECT valor FROM pagamentos_assinaturas WHERE empresa_id = e.id AND status = 'pago' ORDER BY pago_em DESC NULLS LAST, id DESC LIMIT 1) u ON true
        WHERE e.status = 'ativo' AND u.valor < p.valor - 0.009 ORDER BY (p.valor - u.valor) DESC LIMIT " . max(1, min(100, (int)$limite))));
}

// "E se subir X%?": quanto entra a mais e quem pode sair (pela saúde de cada cliente)
function jd_simular_reajuste($pct) {
    $pct = max(-50, min(100, round((float)str_replace(',', '.', (string)$pct), 1)));
    $saude = array_values(array_filter(intel_saude_empresas(), fn($s) => ($s['status'] ?? '') === 'ativo' && (float)$s['mensal'] > 0));
    $base = ['alto' => 0.5, 'medio' => 0.2, 'baixo' => 0.03];
    $fator = $pct > 0 ? min(1.5, $pct / 10) : 0;
    $atual = 0; $novo = 0; $perda = 0; $quem = [];
    foreach ($saude as $s) {
        $m = (float)$s['mensal']; $nm = round($m * (1 + $pct / 100), 2);
        $atual += $m; $novo += $nm;
        $prob = min(0.9, $base[$s['risco']] * $fator);
        $perda += $nm * $prob;
        if ($pct > 0 && $s['risco'] !== 'baixo') $quem[] = ['nome' => $s['nome'], 'risco' => $s['risco'], 'mensal' => $m, 'novo' => $nm];
    }
    usort($quem, fn($a, $b) => ($a['risco'] === 'alto' ? 0 : 1) <=> ($b['risco'] === 'alto' ? 0 : 1));
    return ['pct' => $pct, 'clientes' => count($saude), 'atual' => round($atual, 2), 'novo' => round($novo, 2), 'ganho' => round($novo - $atual, 2),
        'perda_estimada' => round($perda, 2), 'resultado' => round($novo - $perda, 2), 'saldo' => round($novo - $perda - $atual, 2), 'quem_pode_sair' => array_slice($quem, 0, 15)];
}

// ---------- régua de cobrança (sugestões com aprovação) ----------
function jd_link_cobranca($pagamentoId, $linkAtual) {
    if (!empty($linkAtual)) return (string)$linkAtual;
    require_once __DIR__ . '/mp_assinaturas.php';
    if (mp_plat_token() === '') return '';
    try { $r = mp_link_assinatura((int)$pagamentoId); return !empty($r['ok']) ? (string)$r['link'] : ''; } catch (Throwable $e) { return ''; }
}

// Em que degrau da régua a mensalidade está hoje (null = nada a fazer hoje)
function jd_regua_etapa($dias, $limiteNegociar) {
    if ($dias >= -3 && $dias <= -1) return 'antes';
    if ($dias === 0) return 'dia';
    if ($dias >= 3 && $dias < 7) return 'd3';
    if ($dias >= 7 && $dias < $limiteNegociar) return 'd7';
    if ($dias >= $limiteNegociar && $dias <= $limiteNegociar + 60) return 'negociar';
    return null;
}

function jd_regua_gerar() {
    if (!function_exists('ja_sugerir')) require_once __DIR__ . '/jarvis_acoes.php';
    $limite = max(8, min(90, (int)get_config('jarvis_dias_negociar', '15')));
    $marca = jr_marca_acoes(); $novas = 0; $geradosLink = 0;
    $rs = jd_q("SELECT pa.id, pa.valor, pa.vencimento, pa.link_pagamento, (CURRENT_DATE - pa.vencimento) AS dias, e.id AS empresa_id, e.nome, e.whatsapp
        FROM pagamentos_assinaturas pa JOIN empresas e ON e.id = pa.empresa_id
        WHERE pa.status IN ('pendente','atrasado') AND pa.vencimento BETWEEN CURRENT_DATE - ?::int AND CURRENT_DATE + 3 AND COALESCE(e.whatsapp,'') <> '' AND e.status <> 'cancelado'
        ORDER BY pa.vencimento LIMIT 40", [$limite + 60]);
    foreach ($rs as $r) {
        $etapa = jd_regua_etapa((int)$r['dias'], $limite);
        if (!$etapa) continue;
        $chave = "cobranca:{$r['id']}:$etapa";
        if (jd_um("SELECT 1 AS x FROM jarvis_acoes WHERE chave = ?", [$chave])) continue;   // já sugerida: não gera link à toa
        $link = '';
        if ($geradosLink < 10) { $link = jd_link_cobranca($r['id'], $r['link_pagamento']); if ($link !== '' && empty($r['link_pagamento'])) $geradosLink++; }
        $v = jd_real($r['valor']); $venc = date('d/m', strtotime($r['vencimento'])); $d = (int)$r['dias'];
        $pagar = $link !== '' ? " Para pagar (Pix ou cartão) é só tocar aqui: $link" : ' Me avisa por aqui como prefere pagar (Pix ou cartão).';
        [$tipo, $titulo, $msg] = match ($etapa) {
            'antes' => ['lembrete', "Lembrar {$r['nome']}: vence em $venc ($v)", "Oi, {$r['nome']}! Tudo bem? Passando para lembrar que a mensalidade do seu site ($v) vence em $venc.$pagar Obrigado! — $marca"],
            'dia' => ['lembrete', "Vence hoje: {$r['nome']} ($v)", "Oi, {$r['nome']}! A mensalidade do seu site ($v) vence hoje.$pagar Qualquer dúvida, estou por aqui. — $marca"],
            'd3' => ['cobranca', "Cobrar {$r['nome']} — $v vencidos em $venc ($d dias)", "Oi, {$r['nome']}! Tudo bem? A mensalidade do seu site ($v) venceu em $venc e ainda não identifiquei o pagamento.$pagar Se já pagou, me manda o comprovante que eu dou baixa. — $marca"],
            'd7' => ['cobranca', "Cobrar {$r['nome']} — $v há $d dias", "Oi, {$r['nome']}. A mensalidade do seu site ($v) está em aberto desde $venc. Para o site continuar no ar sem interrupção, consegue acertar esta semana?$pagar — $marca"],
            'negociar' => ['negociar', "Negociar com {$r['nome']} — $v há $d dias (avalie suspender se não responder)", "Oi, {$r['nome']}. A mensalidade de $v está em aberto desde $venc. Quero te ajudar a resolver: posso dividir em duas vezes ou combinar uma nova data. O que fica melhor para você?$pagar — $marca"],
        };
        $novas += ja_sugerir($chave, $tipo, $titulo, $r['nome'], $r['whatsapp'], $msg, $etapa === 'negociar' ? 'empresa_editar.php?id=' . (int)$r['empresa_id'] : 'financeiro.php', $r['id']);
    }
    return $novas;
}

// ---------- segunda via ("manda a segunda via pro João") ----------
function jd_segunda_via($nome) {
    $nome = mb_substr(trim((string)$nome, " ?.!"), 0, 80);
    $nome = preg_replace('/^(o|a|do|da|de|pro|pra|para)\s+/iu', '', $nome);
    if (mb_strlen($nome) < 2) return ['ok' => false, 'erro' => 'De quem? Ex.: "segunda via da Barbearia do João".'];
    $rs = jd_q("SELECT pa.id, pa.valor, pa.vencimento, pa.link_pagamento, e.id AS empresa_id, e.nome, e.whatsapp FROM pagamentos_assinaturas pa JOIN empresas e ON e.id = pa.empresa_id
        WHERE pa.status IN ('pendente','atrasado') AND e.nome ILIKE ? ORDER BY pa.vencimento LIMIT 3", ['%' . str_replace(['%', '_'], ['\\%', '\\_'], $nome) . '%']);
    if (!$rs) return ['ok' => false, 'erro' => "Não achei mensalidade em aberto de \"$nome\"."];
    if (count($rs) > 1 && count(array_unique(array_column($rs, 'empresa_id'))) > 1) return ['ok' => false, 'erro' => 'Achei mais de um cliente: ' . implode(', ', array_unique(array_column($rs, 'nome'))) . '. Diga o nome completo.'];
    $r = $rs[0];
    if (empty($r['whatsapp'])) return ['ok' => false, 'erro' => "{$r['nome']} não tem WhatsApp cadastrado."];
    if (!function_exists('ja_sugerir')) require_once __DIR__ . '/jarvis_acoes.php';
    $link = jd_link_cobranca($r['id'], $r['link_pagamento']);
    $msg = "Oi, {$r['nome']}! Segue a segunda via da mensalidade do seu site (" . jd_real($r['valor']) . ', vencimento ' . date('d/m', strtotime($r['vencimento'])) . ').'
        . ($link !== '' ? " Pix ou cartão por aqui: $link" : ' Me diz se prefere Pix ou cartão que eu te mando agora.') . ' — ' . jr_marca_acoes();
    $chave = 'segunda_via:' . $r['id'] . ':' . date('YmdH');
    $ok = ja_sugerir($chave, 'segunda_via', 'Segunda via para ' . $r['nome'] . ' — ' . jd_real($r['valor']), $r['nome'], $r['whatsapp'], $msg, 'financeiro.php', $r['id']);
    return ['ok' => true, 'nova' => $ok, 'nome' => $r['nome'], 'valor' => (float)$r['valor'], 'link' => $link];
}

// ---------- comandos da conversa ----------
function jarvis_cmd_dinheiro_completo($m, $orig) {
    $r = jd_resumo(); $p = jarvis_perfil(); $n = jarvis_numeros(); $prev = jd_previsao_3m();
    $var = $r['variacao'] === null ? '' : ' Em relação ao mesmo período do mês passado: ' . ($r['variacao'] >= 0 ? '+' : '') . str_replace('.', ',', (string)$r['variacao']) . '%.';
    $texto = jarvis_frase('ok') . ' Este mês entraram ' . jd_real($r['mes']) . ' e saíram ' . jd_real($r['despesa_mes']) . ' em despesas: lucro de ' . jd_real($r['lucro_mes']) . '.' . $var
        . ' Ainda a receber no mês: ' . jd_real($r['receber_mes']) . ($r['atrasadas'] ? ', e ' . jd_real($r['atrasado']) . ' atrasados (' . $r['atrasadas'] . ').' : '.')
        . ' Recorrente: ' . jd_real($n['mrr']) . ' por mês.' . ($r['queda'] ? ' ⚠ A receita caiu mais de ' . $r['queda_limite'] . '% — vale olhar quem não pagou.' : '');
    return ['texto' => $texto, 'cartoes' => [
        ['titulo' => 'Caixa', 'itens' => [
            ['texto' => 'Entrou na semana: ' . jd_real($r['semana']), 'link' => 'jarvis.php?aba=dinheiro'],
            ['texto' => 'Entrou no mês: ' . jd_real($r['mes']) . ' (mês passado: ' . jd_real($r['mes_passado']) . ')', 'link' => 'jarvis.php?aba=dinheiro'],
            ['texto' => 'Despesas do mês: ' . jd_real($r['despesa_mes']), 'link' => 'jarvis.php?aba=dinheiro#despesas'],
            ['texto' => 'Lucro do mês: ' . jd_real($r['lucro_mes']), 'link' => 'jarvis.php?aba=dinheiro'],
            ['texto' => 'Atrasado: ' . jd_real($r['atrasado']) . ' (' . $r['atrasadas'] . ')', 'link' => 'financeiro.php']]],
        ['titulo' => 'Previsão de caixa', 'itens' => array_map(fn($x) => ['texto' => $x['rotulo'] . ': entra ≈ ' . jd_real($x['receita']) . ', sobra ≈ ' . jd_real($x['saldo']), 'link' => 'jarvis.php?aba=dinheiro'], $prev)]],
        'falar' => jarvis_frase('ok') . ' Entraram ' . jd_real($r['mes']) . ' este mês, com lucro de ' . jd_real($r['lucro_mes']) . '.'];
}

function jarvis_cmd_despesa($m, $orig) {
    $d = jd_interpretar_despesa(preg_replace('/^(jarvis|' . preg_quote(jarvis_perfil()['nome'], '/') . ')[,:!]?\s+/iu', '', $orig));
    if (!$d) return ['texto' => 'Não entendi o valor. Diga, por exemplo: "gastei 50 de anúncio" ou "paguei 29,90 da Hostinger por mês".'];
    $r = jd_despesa_adicionar($d['descricao'], $d['valor'], '', $d['data'], $d['fixa'], 'conversa');
    if (!$r['ok']) return ['texto' => $r['erro']];
    return ['texto' => 'Anotado: ' . $r['descricao'] . ' — ' . jd_real($r['valor']) . ' em ' . JD_CATEGORIAS[$r['categoria']] . ($r['fixa'] ? ', como custo fixo todo mês.' : '.') . ' Se a categoria estiver errada, ajuste em Jarvis → Dinheiro.',
        'cartoes' => [['titulo' => 'Despesas', 'itens' => [['texto' => 'Ver as despesas do mês', 'link' => 'jarvis.php?aba=dinheiro#despesas']]]]];
}

function jarvis_cmd_segunda_via($m, $orig) {
    $r = jd_segunda_via((string)($m[3] ?? ''));
    if (!$r['ok']) return ['texto' => $r['erro']];
    return ['texto' => 'Pronto: a segunda via de ' . $r['nome'] . ' (' . jd_real($r['valor']) . ') está na aba Aprovações' . ($r['link'] !== '' ? ', com o link do Mercado Pago' : ' (sem link: o Mercado Pago não está configurado)') . '. Só sai quando você aprovar.' . ($r['nova'] ? '' : ' (Já estava na fila.)'),
        'cartoes' => [['titulo' => 'Aprovações', 'itens' => [['texto' => 'Abrir a fila de aprovação', 'link' => 'jarvis.php?aba=aprovacoes']]]]];
}

function jarvis_cmd_reajuste($m, $orig) {
    preg_match('/(-?\d+(?:[.,]\d+)?)\s*%/u', jarvis_normalizar($orig), $x);
    $s = jd_simular_reajuste($x[1] ?? 10);
    if (!$s['clientes']) return ['texto' => 'Ainda não há clientes ativos pagando plano para simular.'];
    return ['texto' => 'Subindo ' . str_replace('.', ',', (string)$s['pct']) . '%, o recorrente vai de ' . jd_real($s['atual']) . ' para ' . jd_real($s['novo']) . ' por mês (+' . jd_real($s['ganho']) . '). '
        . 'Pela saúde dos clientes, estimo perder ≈ ' . jd_real($s['perda_estimada']) . ' com cancelamentos; o saldo fica em ' . ($s['saldo'] >= 0 ? '+' : '') . jd_real($s['saldo']) . ' por mês.'
        . ($s['quem_pode_sair'] ? ' Quem mais pode sair: ' . implode(', ', array_slice(array_column($s['quem_pode_sair'], 'nome'), 0, 4)) . '.' : ''),
        'cartoes' => [['titulo' => 'Simulador de reajuste', 'itens' => [['texto' => 'Ver os detalhes', 'link' => 'jarvis.php?aba=dinheiro&reajuste=' . rawurlencode((string)$s['pct']) . '#reajuste']]]]];
}

// ============================================================
// Funil financeiro (missão 2026-12, fase H): proposto → contratado → cobrado → recebido, com MRR, despesas e margem.
// Regras: cobrança emitida NÃO é dinheiro recebido; recebido = pago e não estornado. Cada número diz desde quando
// há dado ("cobertura"), para não comparar mês com mês sem registro. CAC só aparece com dado suficiente.
// ============================================================
function jd_funil($ym = '') {
    $ini = preg_match('/^\d{4}-\d{2}\z/', (string)$ym) ? $ym . '-01' : date('Y-m-01');
    $p = [$ini, $ini];
    $pr = jd_um("SELECT COUNT(*) n, COALESCE(SUM(valor),0) v FROM comercial_propostas WHERE criado_em >= ?::date AND criado_em < ?::date + INTERVAL '1 month'", $p);
    $ct = jd_um("SELECT COUNT(*) n, COALESCE(SUM(valor),0) v FROM comercial_propostas WHERE aceita_em >= ?::date AND aceita_em < ?::date + INTERVAL '1 month'", $p);
    $cb = jd_um("SELECT COUNT(*) n, COALESCE(SUM(valor),0) v FROM pagamentos_assinaturas WHERE criado_em >= ?::date AND criado_em < ?::date + INTERVAL '1 month'", $p);
    $rc = jd_um("SELECT COUNT(*) n, COALESCE(SUM(COALESCE(valor_pago, valor)),0) v FROM pagamentos_assinaturas WHERE status='pago' AND estornado_em IS NULL AND pago_em >= ?::date AND pago_em < ?::date + INTERVAL '1 month'", $p);
    $es = jd_um("SELECT COUNT(*) n, COALESCE(SUM(COALESCE(valor_pago, valor)),0) v FROM pagamentos_assinaturas WHERE estornado_em >= ?::date AND estornado_em < ?::date + INTERVAL '1 month'", $p);
    $mrr = jd_um("SELECT COUNT(*) n, COALESCE(SUM(pl.valor / CASE WHEN pl.ciclo='anual' THEN 12 ELSE 1 END),0) v FROM empresas e JOIN planos pl ON pl.id = e.plano_id WHERE e.status='ativo'");
    // $ini já passou pela regex acima (AAAA-MM-01): vai literal, porque a expressão repete a data 5 vezes e um único
    // "?" com 1 parâmetro dava erro engolido por jd_um() — a despesa saía 0 e a margem do funil ficava inflada.
    $desp = jd_tem_despesas() ? (float)(jd_um('SELECT ' . jd_sql_despesa_mes("'$ini'::date") . ' AS v')['v'] ?? 0) : 0.0;
    $despAds = jd_tem_despesas() ? (float)(jd_um("SELECT COALESCE(SUM(valor),0) v FROM jarvis_despesas WHERE categoria='anuncio' AND data >= ?::date AND data < ?::date + INTERVAL '1 month'", $p)['v'] ?? 0) : 0.0;
    $novos = (int)(jd_um("SELECT COUNT(DISTINCT empresa_id) n FROM pagamentos_assinaturas pa WHERE status='pago' AND estornado_em IS NULL AND pago_em >= ?::date AND pago_em < ?::date + INTERVAL '1 month'
        AND NOT EXISTS (SELECT 1 FROM pagamentos_assinaturas x WHERE x.empresa_id = pa.empresa_id AND x.status='pago' AND x.pago_em < ?::date)", [$ini, $ini, $ini])['n'] ?? 0);
    $desde = fn($sql) => ($d = jd_um($sql)['d'] ?? null) ? date('d/m/Y', strtotime($d)) : null;
    $cob = [
        'proposto' => $desde("SELECT MIN(criado_em) d FROM comercial_propostas"),
        'cobrado' => $desde("SELECT MIN(criado_em) d FROM pagamentos_assinaturas"),
        'recebido' => $desde("SELECT MIN(pago_em) d FROM pagamentos_assinaturas WHERE status='pago'"),
        'eventos_mp' => $desde("SELECT MIN(criado_em) d FROM pagamentos_eventos"),
        'despesas' => jd_tem_despesas() ? $desde("SELECT MIN(data) d FROM jarvis_despesas") : null,
    ];
    $recebido = round((float)($rc['v'] ?? 0), 2);
    // CAC: só com despesa de anúncio registrada e pelo menos 3 clientes novos pagantes no mês (menos que isso é ruído)
    $cac = ($despAds > 0 && $novos >= 3) ? round($despAds / $novos, 2) : null;
    return [
        'mes' => substr($ini, 0, 7),
        'proposto' => ['n' => (int)($pr['n'] ?? 0), 'valor' => round((float)($pr['v'] ?? 0), 2)],
        'contratado' => ['n' => (int)($ct['n'] ?? 0), 'valor' => round((float)($ct['v'] ?? 0), 2)],
        'cobrado' => ['n' => (int)($cb['n'] ?? 0), 'valor' => round((float)($cb['v'] ?? 0), 2)],
        'recebido' => ['n' => (int)($rc['n'] ?? 0), 'valor' => $recebido],
        'estornado' => ['n' => (int)($es['n'] ?? 0), 'valor' => round((float)($es['v'] ?? 0), 2)],
        'mrr' => ['clientes' => (int)($mrr['n'] ?? 0), 'valor' => round((float)($mrr['v'] ?? 0), 2)],
        'despesas' => round($desp, 2),
        'margem' => round($recebido - $desp, 2),
        'margem_pct' => $recebido > 0 ? round(($recebido - $desp) / $recebido * 100, 1) : null,
        'cac' => $cac, 'cac_motivo' => $cac === null ? ($despAds <= 0 ? 'sem despesa de anúncio registrada no mês' : "só $novos cliente(s) novo(s) pagante(s) no mês (mínimo 3)") : '',
        'cobertura' => $cob,
    ];
}
