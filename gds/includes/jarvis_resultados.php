<?php
// ============================================================
// JARVIS — APRENDIZADO E RESULTADOS (etapa 5). Sem tabela nova: tudo vem do que já está gravado.
//   • Placar das trends: tendência → roteiro → post no plano → resultado real no Instagram (nota_real/alcance).
//   • Vendas geradas: leads que o Jarvis chamou (ação aprovada) e viraram cliente; cobranças que ele mandou e foram pagas.
//   • Aprendizado (sem IA): nichos e formatos que o dono aprova ganham peso; os recusados perdem. Usado no radar
//     (jarvis_aprendizado_bonus) e como formato sugerido nos roteiros. O estilo escrito continua na Memória.
//   • Relatório semanal: todo domingo no horário do radar (cron), na conversa e no WhatsApp de alertas.
// ============================================================
require_once __DIR__ . '/jarvis.php';

function jarvis_aprendizado() {
    global $pdo;
    static $cache = null;
    if ($cache !== null) return $cache;
    $nichos = []; $formatos = [];
    try {
        foreach ($pdo->query("SELECT r.formato, r.status, COALESCE(NULLIF(t.nicho, ''), r.conteudo::json->>'nicho', '') AS nicho
                FROM jarvis_roteiros r LEFT JOIN jarvis_trends t ON t.id = r.trend_id WHERE r.status IN ('aprovado','recusado') AND r.criado_em > NOW() - INTERVAL '90 days'")->fetchAll() as $r) {
            $v = $r['status'] === 'aprovado' ? 1 : -1;
            if ($r['nicho'] !== '') $nichos[$r['nicho']] = ($nichos[$r['nicho']] ?? 0) + $v;
            $formatos[$r['formato']] = ($formatos[$r['formato']] ?? 0) + $v;
        }
    } catch (Throwable $e) {}
    arsort($nichos); arsort($formatos);
    return $cache = ['nichos' => $nichos, 'formatos' => $formatos, 'formato_preferido' => ($formatos && reset($formatos) > 0) ? array_key_first($formatos) : null];
}

// Bônus no ranking do radar: entre -15 e +15 pontos conforme o histórico de aprovações do nicho
function jarvis_aprendizado_bonus($nicho) {
    if (!$nicho) return 0;
    $s = jarvis_aprendizado()['nichos'][$nicho] ?? 0;
    return max(-15, min(15, $s * 5));
}

function jarvis_placar($limite = 20) {
    global $pdo;
    try {
        return $pdo->query("SELECT r.id, r.tema, r.formato, r.status, r.fonte, r.criado_em, t.fonte AS trend_fonte, t.nicho,
                i.data AS post_data, i.status AS post_status, i.nota_real, i.metricas
            FROM jarvis_roteiros r LEFT JOIN jarvis_trends t ON t.id = r.trend_id LEFT JOIN marketing_itens i ON i.id = r.marketing_item_id
            ORDER BY r.id DESC LIMIT " . (int)$limite)->fetchAll();
    } catch (PDOException $e) { return []; }
}

function jarvis_vendas_geradas($dias = 90) {
    global $pdo;
    $out = ['clientes' => [], 'recuperado' => 0.0, 'cobrancas_pagas' => 0, 'leads_chamados' => 0, 'cobrancas_enviadas' => 0];
    $d = (int)$dias;
    try {
        $out['leads_chamados'] = (int)$pdo->query("SELECT COUNT(*) FROM jarvis_acoes WHERE tipo='lead' AND status IN ('executada','manual') AND decidido_em > NOW() - INTERVAL '$d days'")->fetchColumn();
        $out['clientes'] = $pdo->query("SELECT DISTINCT p.nome FROM jarvis_acoes a JOIN prospects p ON p.id = a.ref_id
            WHERE a.tipo='lead' AND a.status IN ('executada','manual') AND a.decidido_em > NOW() - INTERVAL '$d days'
              AND (p.status IN ('cliente','fechado') OR p.empresa_id IS NOT NULL)")->fetchAll(PDO::FETCH_COLUMN);
        $out['cobrancas_enviadas'] = (int)$pdo->query("SELECT COUNT(*) FROM jarvis_acoes WHERE tipo='cobranca' AND status IN ('executada','manual') AND decidido_em > NOW() - INTERVAL '$d days'")->fetchColumn();
        $r = $pdo->query("SELECT COUNT(*) n, COALESCE(SUM(pa.valor),0) v FROM jarvis_acoes a JOIN pagamentos_assinaturas pa ON pa.id = a.ref_id
            WHERE a.tipo='cobranca' AND a.status IN ('executada','manual') AND pa.status='pago' AND pa.pago_em >= a.decidido_em AND a.decidido_em > NOW() - INTERVAL '$d days'")->fetch();
        $out['cobrancas_pagas'] = (int)$r['n']; $out['recuperado'] = (float)$r['v'];
    } catch (PDOException $e) {}
    return $out;
}

function jarvis_resumo_resultados($dias = 7) {
    global $pdo;
    $d = (int)$dias;
    $q = function ($sql) use ($pdo) { try { return $pdo->query($sql)->fetch() ?: []; } catch (PDOException $e) { return []; } };
    $rot = $q("SELECT COUNT(*) total, COUNT(*) FILTER (WHERE status='aprovado') aprovados, COUNT(*) FILTER (WHERE status='recusado') recusados, COUNT(*) FILTER (WHERE fonte='ia') com_ia FROM jarvis_roteiros WHERE criado_em > NOW() - INTERVAL '$d days'");
    $acoes = $q("SELECT COUNT(*) FILTER (WHERE status IN ('executada','manual')) feitas, COUNT(*) FILTER (WHERE status='recusada') recusadas, COUNT(*) FILTER (WHERE status='aguardando') esperando FROM jarvis_acoes WHERE criado_em > NOW() - INTERVAL '$d days' OR status='aguardando'");
    $melhor = $q("SELECT r.tema, i.nota_real FROM jarvis_roteiros r JOIN marketing_itens i ON i.id = r.marketing_item_id WHERE i.nota_real IS NOT NULL AND i.postado_em > NOW() - INTERVAL '30 days' ORDER BY i.nota_real DESC LIMIT 1");
    $ia = $q("SELECT COALESCE(SUM(chamadas),0) c FROM jarvis_uso_ia WHERE dia > CURRENT_DATE - $d");
    return ['roteiros' => $rot, 'acoes' => $acoes, 'melhor' => $melhor, 'vendas' => jarvis_vendas_geradas($d), 'ia' => (int)($ia['c'] ?? 0), 'aprendizado' => jarvis_aprendizado()];
}

function jarvis_relatorio_texto($dias = 7) {
    $r = jarvis_resumo_resultados($dias); $p = jarvis_perfil(); $n = jarvis_numeros();
    $v = $r['vendas']; $ap = $r['aprendizado'];
    $l = ['📊 Relatório da semana, ' . $p['tratamento'] . '.', '',
        '🎬 Roteiros: ' . (int)($r['roteiros']['total'] ?? 0) . ' criados, ' . (int)($r['roteiros']['aprovados'] ?? 0) . ' aprovados, ' . (int)($r['roteiros']['recusados'] ?? 0) . ' recusados.',
        '✅ Ações: ' . (int)($r['acoes']['feitas'] ?? 0) . ' enviada(s), ' . (int)($r['acoes']['recusadas'] ?? 0) . ' recusada(s), ' . (int)($r['acoes']['esperando'] ?? 0) . ' esperando você.',
        '💰 Vendas que eu ajudei: ' . count($v['clientes']) . (count($v['clientes']) === 1 ? ' lead virou cliente' : ' leads viraram clientes') . ($v['clientes'] ? ' (' . implode(', ', array_slice($v['clientes'], 0, 3)) . ')' : '') . '; ' . $v['cobrancas_pagas'] . ' cobrança(s) paga(s) depois do lembrete = ' . intel_dinheiro($v['recuperado']) . ' recuperados.',
        '📈 Negócio: ' . $n['clientes_ativos'] . ' clientes ativos, ' . intel_dinheiro($n['mrr']) . '/mês de recorrente, ' . intel_dinheiro($n['receita_mes']) . ' recebidos no mês.'];
    if (!empty($r['melhor']['tema'])) $l[] = '🏆 Melhor post do Jarvis (30 dias): "' . mb_strimwidth($r['melhor']['tema'], 0, 70, '…') . '" — nota ' . number_format((float)$r['melhor']['nota_real'], 1, ',', '') . '.';
    if ($ap['nichos']) { $top = array_key_first($ap['nichos']); if ($ap['nichos'][$top] > 0) $l[] = '🧠 Aprendi: você aprova mais conteúdo de "' . $top . '"' . ($ap['formato_preferido'] ? ' em formato ' . (JARVIS_FORMATOS_ROT[$ap['formato_preferido']] ?? $ap['formato_preferido']) : '') . '. Vou priorizar isso no radar.'; }
    $l[] = '🤖 IA usada na semana: ' . $r['ia'] . ' chamada(s).';
    // Cérebro: o que a plataforma aprendeu pela venda (sem IA)
    try { if (!function_exists('cerebro_resumo_semana')) require_once __DIR__ . '/cerebro.php'; $cer = cerebro_resumo_semana(); if ($cer !== '') { $l[] = ''; $l[] = $cer; } } catch (Throwable $e) {}
    $l[] = ''; $l[] = 'Plano da semana: aprove as ações pendentes, publique 3 roteiros do radar e chame os leads quentes logo cedo.';
    return function_exists('jarvis_plural') ? jarvis_plural(implode("\n", $l)) : implode("\n", $l);
}
const JARVIS_FORMATOS_ROT = ['reels' => 'Reels/TikTok', 'carrossel' => 'Carrossel', 'stories' => 'Stories', 'youtube' => 'YouTube'];

// Rotina (cron): todo domingo, depois do horário do radar, uma vez
function jarvis_relatorio_rotina() {
    $p = jarvis_perfil();
    if (empty($p['relatorio'])) return ['jarvis_relatorio' => 'desligado'];
    if ((int)date('w') !== 0) return ['jarvis_relatorio' => 'só aos domingos'];
    $semana = date('o-W');
    if (get_config('jarvis_relatorio_semana', '') === $semana) return ['jarvis_relatorio' => 'feito'];
    if (date('H:i') < ($p['radar_hora'] ?? '07:30')) return ['jarvis_relatorio' => 'aguardando'];
    set_config('jarvis_relatorio_semana', $semana);
    $txt = jarvis_relatorio_texto(7);
    jarvis_guardar_msg('jarvis', $txt, 'regra', 'relatorio');
    $env = false;
    if (!empty($p['radar_whatsapp'])) { if (!function_exists('prosp_alertar')) require_once __DIR__ . '/prospeccao.php'; $env = prosp_alertar(mb_substr($txt, 0, 3500)); }
    jarvis_registrar('relatorio', 'Relatório semanal ' . ($env ? 'enviado no WhatsApp' : 'guardado na conversa') . '.');
    return ['jarvis_relatorio' => $env ? 'enviado' : 'guardado'];
}
