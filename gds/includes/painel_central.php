<?php
// Painel central (missão mestra, ciclo 2): a operação inteira numa tela, sem navegar por dezenas de páginas.
// Cada bloco é independente (try/catch próprio): se um módulo falhar, o painel mostra "indisponível" só nele —
// o Cérebro não vira ponto único de falha. Nada é inventado: sem dado, o valor é null e a tela diz "dados insuficientes".
require_once __DIR__ . '/../config/db.php';

// Nível de cada indicador de saúde: ok | atencao | ruim | sem_dado
function pc_item($rotulo, $valor, $nivel = 'ok', $detalhe = '', $link = '') {
    return ['rotulo' => $rotulo, 'valor' => $valor, 'nivel' => $nivel, 'detalhe' => $detalhe, 'link' => $link];
}

function pc_bloco($fn) {
    try { return $fn(); }
    catch (Throwable $e) { error_log('GDS painel central: ' . mb_substr($e->getMessage(), 0, 200)); return null; }
}

function pc_dados($saude = null) {
    global $pdo;
    $um = function ($sql) use ($pdo) { return $pdo->query($sql)->fetch() ?: []; };
    $d = [];

    // ---------- Comercial (últimos 30 dias) ----------
    $d['comercial'] = pc_bloco(function () use ($um) {
        $p = $um("SELECT COUNT(*) FILTER (WHERE criado_em > NOW() - INTERVAL '30 days') captados,
                COUNT(*) FILTER (WHERE contatado_em > NOW() - INTERVAL '30 days') contatados,
                COUNT(*) FILTER (WHERE respondeu_em > NOW() - INTERVAL '30 days') respostas,
                COUNT(*) FILTER (WHERE quer_site_em > NOW() - INTERVAL '30 days') intencao,
                COUNT(*) FILTER (WHERE status = 'negociando') negociando,
                COUNT(*) FILTER (WHERE optout_em > NOW() - INTERVAL '30 days') optout
            FROM prospects");
        $pr = []; try { $pr = $um("SELECT COUNT(*) FILTER (WHERE criado_em > NOW() - INTERVAL '30 days') propostas,
                COUNT(*) FILTER (WHERE aceita_em > NOW() - INTERVAL '30 days') contratos FROM comercial_propostas"); } catch (Throwable $e) {}
        // Funil verdadeiro (migração 69): resposta só de pessoa (robô de atendimento não conta) e venda só paga
        $vf = null; try { require_once __DIR__ . '/prospeccao_fechamento.php'; $vf = pf_funil(30); } catch (Throwable $e) {}
        return [
            pc_item('Leads captados', (int)$p['captados']), pc_item('Contatados', (int)$p['contatados']),
            $vf ? pc_item('Pessoas que responderam', $vf['pessoas'], 'ok', $vf['so_robo'] . ' só com robô de atendimento (fora da conta)') : pc_item('Responderam', (int)$p['respostas']),
            pc_item('Intenção de compra ("Quero este site")', (int)$p['intencao']),
            pc_item('Em negociação agora', (int)$p['negociando']),
            pc_item('Propostas enviadas', $pr ? (int)$pr['propostas'] : null), pc_item('Contratos aceitos', $pr ? (int)$pr['contratos'] : null),
            pc_item('Receberam o preço', $vf ? $vf['preco_enviado'] : null, $vf ? 'ok' : 'sem_dado'),
            pc_item('Em teste grátis agora', $vf ? $vf['em_teste'] : null, $vf ? 'ok' : 'sem_dado'),
            pc_item('Pagaram (venda de verdade)', $vf ? $vf['pagaram'] : null, $vf ? 'ok' : 'sem_dado'),
            pc_item('Pediram para não receber', (int)$p['optout'], (int)$p['optout'] > 5 ? 'atencao' : 'ok'),
        ];
    });

    // ---------- Dinheiro (este mês) ----------
    $d['dinheiro'] = pc_bloco(function () use ($um) {
        require_once __DIR__ . '/financeiro_rentabilidade.php';
        $l = fin_lucro_mes();
        $mrr = $um("SELECT COALESCE(SUM(p.valor / CASE WHEN p.ciclo='anual' THEN 12 ELSE 1 END),0) v FROM empresas e JOIN planos p ON p.id=e.plano_id WHERE e.status='ativo'");
        $atr = $um("SELECT COUNT(*) n, COALESCE(SUM(valor),0) v FROM pagamentos_assinaturas WHERE status IN ('pendente','atrasado') AND vencimento < CURRENT_DATE - 3");
        return [
            pc_item('Recebido no mês (confirmado)', $l['recebido'], 'ok', $l['pagamentos'] . ' pagamento(s)'),
            pc_item('Receita recorrente (MRR, contratada)', round((float)$mrr['v'], 2), 'ok', 'é o contratado, não o recebido'),
            pc_item('Despesas do mês', $l['despesas'], $l['despesas'] === null ? 'sem_dado' : 'ok'),
            pc_item('Lucro conhecido', $l['lucro'], $l['lucro'] === null ? 'sem_dado' : ($l['lucro'] < 0 ? 'ruim' : 'ok'), $l['falta'] ? 'falta ' . implode(' e ', $l['falta']) : '', 'financeiro.php#lucro'),
            pc_item('Vencido sem conciliar (+3 dias)', round((float)$atr['v'], 2), (int)$atr['n'] ? 'ruim' : 'ok', (int)$atr['n'] . ' cobrança(s)', 'financeiro.php#conciliacao'),
        ];
    });

    // ---------- Clientes ----------
    $d['clientes'] = pc_bloco(function () use ($um, $saude) {
        $e = $um("SELECT COUNT(*) FILTER (WHERE status='ativo') ativos, COUNT(*) FILTER (WHERE status='pendente') implantacao,
                COUNT(*) FILTER (WHERE status='suspenso') suspensos, COUNT(*) FILTER (WHERE status='cancelado') cancelados FROM empresas");
        $alto = $saude === null ? null : count(array_filter($saude, fn($s) => $s['risco'] === 'alto'));
        $ind = $um("SELECT COUNT(*) FILTER (WHERE indicado_por IS NOT NULL) total, COUNT(*) FILTER (WHERE indica_premiado_em IS NOT NULL) premiadas FROM prospects");
        return [
            pc_item('Clientes ativos', (int)$e['ativos']), pc_item('Em implantação', (int)$e['implantacao']),
            pc_item('Em risco alto de cancelar', $alto, $alto ? 'ruim' : 'ok', '', 'empresas.php?saude=alto'),
            pc_item('Suspensos', (int)$e['suspensos'], (int)$e['suspensos'] ? 'atencao' : 'ok'), pc_item('Cancelados (total)', (int)$e['cancelados']),
            pc_item('Indicações recebidas', (int)$ind['total'], 'ok', (int)$ind['premiadas'] . ' com prêmio liberado (após pagamento)'),
        ];
    });

    // ---------- Saúde da operação ----------
    $d['saude'] = pc_bloco(function () use ($um) {
        $out = [];
        // Banco: se chegou aqui, respondeu; migração com erro aparece como atenção
        $err = trim(get_config('schema_erro', ''));
        $out[] = pc_item('Banco de dados', 'versão ' . get_config('schema_versao', '?'), $err === '' ? 'ok' : 'atencao', $err === '' ? '' : 'migração com erro: veja o Diagnóstico', 'diagnostico.php');
        $cu = json_decode((string)get_config('cron_ultimo', ''), true);
        $min = is_array($cu) && !empty($cu['quando']) ? (int)floor((time() - (int)$cu['quando']) / 60) : null;
        $out[] = pc_item('Cron (a cada 5 min)', $min === null ? null : "há $min min", $min === null ? 'sem_dado' : ($min > 20 ? 'ruim' : ($min > 10 ? 'atencao' : 'ok')), $min === null ? 'nunca rodou' : (!empty($cu['erros']) ? 'última execução com erro' : ''), 'diagnostico.php');
        try {
            require_once __DIR__ . '/backup_banco.php'; $bs = bkp_saude();
            $out[] = pc_item('Backup do banco', $bs['ok'] ? 'em dia' : 'atrasado', $bs['ok'] ? 'ok' : 'ruim', $bs['msg'], 'backup.php');
        } catch (Throwable $e) { $out[] = pc_item('Backup do banco', null, 'sem_dado', 'não foi possível ler'); }
        try {
            require_once __DIR__ . '/whatsapp_ponte.php';
            $ws = wa_ponte_saude(); $fs = wa_ponte_fila_saude();
            // Sem nenhum sinal do conector, 100% seria mentira: vira "dados insuficientes"
            $disp = trim(get_config('wa_ponte_info', '')) === '' ? null : ($ws['disponibilidade'] ?? null);
            $out[] = pc_item('WhatsApp (24 h)', $disp === null ? null : number_format($disp, 1, ',', '') . '% no ar', $disp === null ? 'sem_dado' : ($disp < 90 ? 'ruim' : ($disp < 98 ? 'atencao' : 'ok')),
                $disp === null ? 'o conector nunca mandou sinal' : (int)($ws['quedas_24h'] ?? 0) . ' queda(s) real(is), ' . (int)($ws['religacoes_24h'] ?? 0) . ' religação(ões) automática(s)', 'whatsapp.php');
            $out[] = pc_item('Fila de envio', (int)($fs['pendentes'] ?? 0) . ' pendente(s)', !empty($fs['presa']) ? 'ruim' : 'ok', !empty($fs['presa']) ? 'online, mas sem enviar há mais de 15 min' : '', 'whatsapp.php');
        } catch (Throwable $e) { $out[] = pc_item('WhatsApp', null, 'sem_dado', 'não foi possível ler'); }
        $mp = trim(get_config('mercadopago_access_token', '')) !== '';
        $out[] = pc_item('Mercado Pago', $mp ? 'configurado' : 'sem credencial', $mp ? 'ok' : 'atencao', $mp ? '' : 'baixa só manual até colar o token', 'configuracoes.php');
        try {
            require_once __DIR__ . '/cerebro.php';
            $gasto = ia_custo_mes(); $teto = (float)str_replace(',', '.', get_config('ia_teto_mensal', '0'));
            $out[] = pc_item('IA no mês', 'R$ ' . number_format($gasto, 2, ',', '.') . ($teto > 0 ? ' de R$ ' . number_format($teto, 2, ',', '.') : ''),
                $teto > 0 && $gasto >= $teto ? 'ruim' : ($teto > 0 && $gasto >= $teto * 0.8 ? 'atencao' : 'ok'), $teto > 0 ? '' : 'sem teto definido', 'cerebro.php');
        } catch (Throwable $e) {}
        return $out;
    });

    // ---------- Aprovações pendentes ----------
    $d['aprovacoes'] = pc_bloco(function () use ($pdo) {
        $rs = $pdo->query("SELECT id, tipo, descricao, COALESCE(risco, 'alto') risco, criado_em FROM cerebro_mudancas WHERE status='pendente' ORDER BY
            CASE COALESCE(risco,'alto') WHEN 'critico' THEN 0 WHEN 'alto' THEN 1 WHEN 'medio' THEN 2 ELSE 3 END, criado_em LIMIT 5")->fetchAll();
        $n = (int)$pdo->query("SELECT COUNT(*) FROM cerebro_mudancas WHERE status='pendente'")->fetchColumn();
        return ['total' => $n, 'itens' => $rs];
    });

    // Alertas prioritários: tudo que está "ruim" nos blocos acima, na ordem de gravidade
    $al = [];
    foreach (['saude', 'dinheiro', 'clientes', 'comercial'] as $b) foreach ((array)($d[$b] ?? []) as $i) if (($i['nivel'] ?? '') === 'ruim') $al[] = $i;
    foreach (['saude', 'dinheiro', 'clientes', 'comercial'] as $b) if ($d[$b] === null) $al[] = pc_item('Bloco "' . $b . '" indisponível', null, 'ruim', 'o painel não conseguiu ler esse módulo (veja o log)');
    $d['alertas'] = $al;
    return $d;
}

// Valor para a tela: número/dinheiro formatado, ou "dados insuficientes"
function pc_valor($i) {
    $v = $i['valor'];
    if ($v === null) return '<span class="pc-sem">dados insuficientes</span>';
    if (is_float($v)) return 'R$ ' . number_format($v, 2, ',', '.');
    return e((string)$v);
}
