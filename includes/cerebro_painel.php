<?php
// ============================================================
// CÉREBRO — DADOS DO PAINEL (missão central, Etapa 7)
// Números das abas Comercial, Jarvis, Engenharia, Objetivos e Linha do tempo, todos por consulta ao banco.
// Regra: nada é estimado ou inventado. O que o banco não registra (ex.: data de cancelamento) aparece como
// "sem registro", não como número.
// ============================================================
require_once __DIR__ . '/cerebro_nucleo.php';

function painel_n($sql, $args = []) { return (int)(cerebro_q($sql, $args)[0]['n'] ?? 0); }

// B. Comercial no período
function painel_comercial($dias) {
    $d = max(1, min(365, (int)$dias));
    $per = "> NOW() - INTERVAL '$d days'";
    $f = cerebro_q("SELECT
            COUNT(*) FILTER (WHERE criado_em $per)::int encontrados,
            COUNT(*) FILTER (WHERE criado_em $per AND COALESCE(whatsapp,'') <> '' AND NOT COALESCE(tem_site,false))::int qualificados,
            COUNT(*) FILTER (WHERE contatado_em $per)::int conversas,
            COUNT(*) FILTER (WHERE respondeu_em $per)::int respostas,
            COUNT(*) FILTER (WHERE (empresa_id IS NOT NULL OR status='fechado') AND COALESCE(ia_fechou_em, atualizado_em) $per)::int vendas,
            COUNT(*) FILTER (WHERE status='descartado' AND atualizado_em $per)::int perdidas,
            COUNT(*) FILTER (WHERE optout_em $per)::int optout
        FROM prospects")[0] ?? [];
    $pr = cerebro_q("SELECT COUNT(*)::int enviadas, COUNT(aceita_em)::int aceitas FROM comercial_propostas WHERE criado_em $per")[0] ?? ['enviadas' => 0, 'aceitas' => 0];
    $motivos = cerebro_q("SELECT ia_intencao k, COUNT(*)::int n FROM prospects WHERE ia_intencao IN ('nao_quer','ja_tenho','nao_preciso','sem_tempo','parar','preco') AND COALESCE(ultima_resposta_em, atualizado_em) $per GROUP BY 1 ORDER BY 2 DESC");
    if (!function_exists('intel_saude_empresas')) require_once __DIR__ . '/inteligencia.php';
    $mrr = 0.0; $ativas = 0;
    foreach (intel_saude_empresas(500) as $e) if ($e['status'] === 'ativo') { $mrr += $e['mensal']; $ativas++; }
    return $f + ['propostas' => (int)$pr['enviadas'], 'aceitas' => (int)$pr['aceitas'], 'motivos' => $motivos, 'mrr' => $mrr, 'ativas' => $ativas,
        'conversao' => ($f['conversas'] ?? 0) > 0 ? 100 * ($f['vendas'] ?? 0) / $f['conversas'] : null];
}

// C. Jarvis
function painel_jarvis() {
    $temIa = function_exists('ia_configurada') ? ia_configurada() : (get_config('ia_api_key_' . get_config('ia_provider', 'gemini'), '') !== '');
    $integ = [
        'IA principal (' . (function_exists('ia_nome_provedor') ? ia_nome_provedor(get_config('ia_provider', 'gemini')) : get_config('ia_provider', 'gemini')) . ')' => $temIa,
        'IA reserva' => get_config('ia_provider_reserva', '') !== '',
        'WhatsApp da plataforma' => function_exists('wa_plataforma_disponivel') ? wa_plataforma_disponivel() : (get_config('wa_plataforma_ativo', '0') === '1'),
        'Mercado Pago' => get_config('mercadopago_access_token', '') !== '',
        'Google Places (prospecção)' => get_config('google_places_key', '') !== '' || get_config('places_api_key', '') !== '',
        'Engenheiro (Claude Code)' => get_config('engenheiro_chave_hash', '') !== '',
    ];
    return [
        'pausado' => jarvis_auto_pausado(), 'emergencia' => cerebro_emergencia(),
        'comandos_7d' => painel_n("SELECT COUNT(*)::int n FROM jarvis_mensagens WHERE papel='dono' AND criado_em > NOW() - INTERVAL '7 days'"),
        'tarefas_ok_7d' => painel_n("SELECT COUNT(*)::int n FROM cerebro_tarefas WHERE destino='jarvis' AND estado='concluida' AND concluida_em > NOW() - INTERVAL '7 days'"),
        'tarefas_falha_7d' => painel_n("SELECT COUNT(*)::int n FROM cerebro_tarefas WHERE destino='jarvis' AND estado='falhou' AND concluida_em > NOW() - INTERVAL '7 days'"),
        'envios_7d' => painel_n("SELECT COUNT(*)::int n FROM jarvis_acoes WHERE status IN ('executada','manual') AND decidido_em > NOW() - INTERVAL '7 days'"),
        'erros_7d' => painel_n("SELECT COUNT(*)::int n FROM jarvis_historico WHERE status='erro' AND criado_em > NOW() - INTERVAL '7 days'"),
        'integracoes' => $integ,
        'historico' => cerebro_q("SELECT acao, detalhe, status, criado_em FROM jarvis_historico ORDER BY id DESC LIMIT 20"),
        'cron' => json_decode((string)get_config('cron_ultimo', ''), true) ?: null,
        'interrompido' => (function () { require_once __DIR__ . '/cron_vigia.php'; return cron_vigia_estado()['interrompido'] ?? null; })(),
        'vigia_min' => CRON_VIGIA_MIN,
    ];
}

// D. Engenharia
function painel_engenharia() {
    $cont = array_column(cerebro_q("SELECT estado, COUNT(*)::int n FROM cerebro_tarefas WHERE destino='engenheiro' GROUP BY 1"), 'n', 'estado');
    $relatos = cerebro_q("SELECT id, titulo, estado, resultado, concluida_em, atualizado_em FROM cerebro_tarefas WHERE destino='engenheiro' AND resultado IS NOT NULL ORDER BY atualizado_em DESC LIMIT 15");
    $rls = cerebro_q("SELECT resposta, respondida_em FROM cerebro_perguntas WHERE investigador='rls' AND estado='respondida' ORDER BY id DESC LIMIT 1")[0] ?? null;
    $semRls = painel_n("SELECT COUNT(*)::int n FROM pg_class c JOIN pg_namespace s ON s.oid=c.relnamespace WHERE s.nspname='public' AND c.relkind='r' AND NOT c.relrowsecurity");
    return [
        'abertos' => (int)($cont['nova'] ?? 0) + (int)($cont['em_andamento'] ?? 0), 'esperando' => (int)($cont['aguardando_aprovacao'] ?? 0),
        'corrigidos' => (int)($cont['concluida'] ?? 0), 'falharam' => (int)($cont['falhou'] ?? 0),
        'propostas' => painel_n("SELECT COUNT(*)::int n FROM cerebro_tarefas WHERE destino='engenheiro' AND tipo='melhorar'"),
        'implementadas' => painel_n("SELECT COUNT(*)::int n FROM cerebro_tarefas WHERE destino='engenheiro' AND tipo='melhorar' AND estado='concluida'"),
        'sem_rls' => $semRls, 'rls' => $rls, 'relatos' => $relatos,
        'abertas' => cerebro_q("SELECT id, tipo, titulo, area, prioridade, estado, criado_em FROM cerebro_tarefas WHERE destino='engenheiro' AND estado IN ('nova','em_andamento','aguardando_aprovacao') ORDER BY prioridade DESC, id LIMIT 30"),
        'mudancas' => cerebro_q("SELECT criado_em, tipo, descricao, status FROM cerebro_mudancas ORDER BY id DESC LIMIT 10"),
    ];
}

// E. Objetivos
function painel_objetivos() {
    require_once __DIR__ . '/jarvis_vendas.php';
    $prev = function_exists('jv_previsao_mes') ? jv_previsao_mes() : ['fechados' => 0, 'meta' => 0, 'previsto' => 0, 'falta_por_dia' => 0];
    if (!function_exists('intel_saude_empresas')) require_once __DIR__ . '/inteligencia.php';
    $mrr = 0.0; $risco = ['alto' => 0, 'medio' => 0, 'baixo' => 0]; $ativas = 0;
    foreach (intel_saude_empresas(500) as $e) { if ($e['status'] !== 'ativo') continue; $ativas++; $mrr += $e['mensal']; $risco[$e['risco']]++; }
    $st = array_column(cerebro_q("SELECT status, COUNT(*)::int n FROM empresas GROUP BY 1"), 'n', 'status');
    return [
        'vendas_mes' => (int)$prev['fechados'], 'meta_vendas' => (int)$prev['meta'], 'previsto' => (int)$prev['previsto'], 'falta_por_dia' => $prev['falta_por_dia'],
        'mrr' => $mrr, 'meta_mrr' => (float)get_config('cerebro_meta_mrr', '0'), 'ativas' => $ativas, 'risco' => $risco,
        'canceladas_total' => (int)($st['cancelado'] ?? 0), 'suspensas' => (int)($st['suspenso'] ?? 0),
        'pendentes_por_area' => cerebro_q("SELECT area, COUNT(*)::int n FROM cerebro_tarefas WHERE estado IN ('nova','em_andamento','aguardando_aprovacao','pausada') GROUP BY 1 ORDER BY 2 DESC"),
        'evolucao' => cerebro_q("SELECT to_char(date_trunc('month', COALESCE(ia_fechou_em, atualizado_em)), 'MM/YYYY') mes, COUNT(*)::int n FROM prospects
            WHERE (empresa_id IS NOT NULL OR status='fechado') AND COALESCE(ia_fechou_em, atualizado_em) > date_trunc('month', NOW()) - INTERVAL '5 months'
            GROUP BY date_trunc('month', COALESCE(ia_fechou_em, atualizado_em)), 1 ORDER BY date_trunc('month', COALESCE(ia_fechou_em, atualizado_em))"),
    ];
}

// H. Linha do tempo de um dia (o que foi investigado, aprendido, executado e alterado, com o porquê e o resultado)
function painel_linha($dia) {
    $dia = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$dia) ? $dia : date('Y-m-d');
    $ev = [];
    foreach (cerebro_q("SELECT respondida_em t, texto, resposta, estado FROM cerebro_perguntas WHERE respondida_em::date = ?::date ORDER BY respondida_em DESC LIMIT 150", [$dia]) as $r)
        $ev[] = ['t' => $r['t'], 'tipo' => 'investigou', 'o_que' => $r['texto'], 'resultado' => $r['estado'] === 'respondida' ? $r['resposta'] : 'Sem dados suficientes: não virou conhecimento.', 'porque' => 'Pergunta gerada a partir de dados reais.'];
    foreach (cerebro_q("SELECT v.criado_em t, v.motivo, v.autor, c.texto, c.tipo FROM cerebro_conhecimento_versoes v JOIN cerebro_conhecimento c ON c.id = v.conhecimento_id WHERE v.criado_em::date = ?::date AND c.empresa_id IS NULL ORDER BY v.criado_em DESC LIMIT 80", [$dia]) as $r)
        $ev[] = ['t' => $r['t'], 'tipo' => 'aprendeu', 'o_que' => $r['texto'], 'resultado' => 'Memória atualizada (' . $r['tipo'] . ').', 'porque' => $r['motivo'] . ' (' . $r['autor'] . ')'];
    foreach (cerebro_q("SELECT c.criado_em t, c.texto, c.tipo, c.origem FROM cerebro_conhecimento c WHERE c.criado_em::date = ?::date AND c.empresa_id IS NULL AND c.chave NOT LIKE 'jarvis_memoria:%' ORDER BY c.criado_em DESC LIMIT 80", [$dia]) as $r)
        $ev[] = ['t' => $r['t'], 'tipo' => 'aprendeu', 'o_que' => $r['texto'], 'resultado' => 'Novo conhecimento (' . $r['tipo'] . ').', 'porque' => 'Origem: ' . $r['origem'] . '.'];
    foreach (cerebro_q("SELECT l.criado_em t, l.de, l.para, l.ator, l.nota, t.titulo FROM cerebro_tarefa_log l JOIN cerebro_tarefas t ON t.id = l.tarefa_id WHERE l.criado_em::date = ?::date ORDER BY l.criado_em DESC LIMIT 200", [$dia]) as $r)
        $ev[] = ['t' => $r['t'], 'tipo' => in_array($r['para'], ['concluida', 'falhou'], true) ? 'executou' : 'tarefa', 'o_que' => $r['titulo'], 'resultado' => ($r['de'] ? $r['de'] . ' → ' : '') . $r['para'], 'porque' => trim($r['nota'] . ' (' . $r['ator'] . ')')];
    foreach (cerebro_q("SELECT criado_em t, acao, detalhe, status FROM jarvis_historico WHERE criado_em::date = ?::date ORDER BY criado_em DESC LIMIT 100", [$dia]) as $r)
        $ev[] = ['t' => $r['t'], 'tipo' => $r['acao'] === 'controle' ? 'alterou' : 'jarvis', 'o_que' => $r['detalhe'], 'resultado' => $r['status'], 'porque' => 'Jarvis: ' . $r['acao']];
    foreach (cerebro_q("SELECT criado_em t, tipo, descricao, status, origem FROM cerebro_mudancas WHERE criado_em::date = ?::date ORDER BY criado_em DESC LIMIT 50", [$dia]) as $r)
        $ev[] = ['t' => $r['t'], 'tipo' => 'alterou', 'o_que' => $r['descricao'], 'resultado' => $r['status'], 'porque' => 'Mudança automática medida pela venda (' . $r['origem'] . ').'];
    usort($ev, fn($a, $b) => strcmp((string)$b['t'], (string)$a['t']));
    return $ev;
}

// Relatório diário: aprendizados, atividades, resultados, problemas e próximas ações (só contagens reais do dia)
function painel_relatorio($dia) {
    $dia = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$dia) ? $dia : date('Y-m-d');
    $a = [$dia];
    return [
        'dia' => $dia,
        'investigacoes' => painel_n("SELECT COUNT(*)::int n FROM cerebro_perguntas WHERE respondida_em::date = ?::date AND estado='respondida'", $a),
        'sem_dados' => painel_n("SELECT COUNT(*)::int n FROM cerebro_perguntas WHERE respondida_em::date = ?::date AND estado='sem_dados'", $a),
        'aprendizados' => cerebro_q("SELECT texto, tipo, confianca FROM cerebro_conhecimento WHERE atualizado_em::date = ?::date AND empresa_id IS NULL AND chave LIKE 'inv:%' AND tipo IN ('fato','conclusao') AND confianca >= 75 ORDER BY confianca DESC, atualizado_em DESC LIMIT 6", $a),
        'concluidas' => painel_n("SELECT COUNT(*)::int n FROM cerebro_tarefas WHERE concluida_em::date = ?::date AND estado='concluida'", $a),
        'falharam' => painel_n("SELECT COUNT(*)::int n FROM cerebro_tarefas WHERE concluida_em::date = ?::date AND estado='falhou'", $a),
        'problemas' => cerebro_q("SELECT titulo, area, destino FROM cerebro_tarefas WHERE criado_em::date = ?::date AND destino IN ('dono','engenheiro') ORDER BY prioridade DESC LIMIT 8", $a),
        'contatos' => painel_n("SELECT COUNT(*)::int n FROM prospects WHERE contatado_em::date = ?::date", $a),
        'respostas' => painel_n("SELECT COUNT(*)::int n FROM prospects WHERE respondeu_em::date = ?::date", $a),
        'envios_jarvis' => painel_n("SELECT COUNT(*)::int n FROM jarvis_acoes WHERE status IN ('executada','manual') AND decidido_em::date = ?::date", $a),
        'proximas' => cerebro_q("SELECT id, titulo, destino, area, estado FROM cerebro_tarefas WHERE estado IN ('nova','aguardando_aprovacao') ORDER BY (estado='aguardando_aprovacao') DESC, prioridade DESC, id LIMIT 6"),
    ];
}

// A. Agora: o retrato ao vivo do Cérebro para a tela inicial (redesign 2026-12). Só leituras do que o banco e as
// configurações registram; a tela consulta de novo a cada 30 s. Nada aqui é simulado: se o cron não rodou, o
// núcleo mostra isso.
function painel_agora() {
    require_once __DIR__ . '/cron_vigia.php';
    require_once __DIR__ . '/jarvis_vendas.php';
    $hoje = date('Y-m-d');
    $cont = array_column(cerebro_q("SELECT estado, COUNT(*)::int n FROM cerebro_tarefas GROUP BY 1"), 'n', 'estado');
    $vig = cron_vigia_estado();
    $prev = function_exists('jv_previsao_mes') ? jv_previsao_mes() : ['fechados' => 0, 'meta' => 0, 'previsto' => 0];
    $conversa = array_reverse(cerebro_q("SELECT papel, texto, criado_em FROM jarvis_mensagens ORDER BY id DESC LIMIT 6"));
    return [
        'gerado' => time(),
        'emergencia' => cerebro_emergencia(), 'pausado' => cerebro_pausado(), 'jarvis_pausado' => jarvis_auto_pausado(),
        'cron' => $vig, 'vigia_min' => CRON_VIGIA_MIN,
        'engenheiro' => get_config('engenheiro_chave_hash', '') !== '',
        'cont' => $cont,
        'concluidas_24h' => painel_n("SELECT COUNT(*)::int n FROM cerebro_tarefas WHERE estado='concluida' AND concluida_em > NOW() - INTERVAL '24 hours'"),
        'falhas_24h' => painel_n("SELECT COUNT(*)::int n FROM cerebro_tarefas WHERE estado='falhou' AND concluida_em > NOW() - INTERVAL '24 hours'"),
        'executando' => cerebro_q("SELECT id, titulo, destino, area, atualizado_em FROM cerebro_tarefas WHERE estado='em_andamento' ORDER BY atualizado_em DESC LIMIT 5"),
        'fila' => cerebro_q("SELECT id, titulo, destino, area, prioridade FROM cerebro_tarefas WHERE estado='nova' ORDER BY prioridade DESC, id LIMIT 5"),
        'esperando' => cerebro_q("SELECT id, titulo, destino, area, prioridade, criado_em FROM cerebro_tarefas WHERE estado='aguardando_aprovacao' ORDER BY prioridade DESC, id LIMIT 5"),
        'perguntas' => cerebro_q("SELECT id, descricao, criado_em FROM cerebro_mudancas WHERE status='pendente' ORDER BY id DESC LIMIT 4"),
        'descobertas' => cerebro_q("SELECT texto, tipo, categoria, confianca, origem, atualizado_em FROM cerebro_conhecimento
            WHERE status='ativo' AND empresa_id IS NULL AND chave NOT LIKE 'jarvis_memoria:%' ORDER BY atualizado_em DESC LIMIT 5"),
        'memoria' => painel_n("SELECT COUNT(*)::int n FROM cerebro_conhecimento WHERE status='ativo'"),
        'linha' => array_slice(painel_linha($hoje), 0, 12),
        'hoje' => painel_relatorio($hoje),
        'vendas' => ['fechados' => (int)$prev['fechados'], 'meta' => (int)$prev['meta'], 'previsto' => (int)$prev['previsto']],
        'ia' => ['custo' => function_exists('ia_custo_mes') ? (float)ia_custo_mes() : 0.0, 'teto' => (float)get_config('ia_teto_mensal', '0')],
        'conversa' => $conversa,
        'sem_rls' => painel_n("SELECT COUNT(*)::int n FROM pg_class c JOIN pg_namespace s ON s.oid=c.relnamespace WHERE s.nspname='public' AND c.relkind='r' AND NOT c.relrowsecurity"),
        // para o núcleo vivo: minutos desde o último aprendizado e desde a última falha (null = nunca)
        'aprendeu_min' => cerebro_q("SELECT FLOOR(EXTRACT(EPOCH FROM NOW() - MAX(atualizado_em)) / 60)::int m FROM cerebro_conhecimento WHERE empresa_id IS NULL")[0]['m'] ?? null,
        'falha_min' => cerebro_q("SELECT FLOOR(EXTRACT(EPOCH FROM NOW() - MAX(concluida_em)) / 60)::int m FROM cerebro_tarefas WHERE estado='falhou'")[0]['m'] ?? null,
    ];
}

// Estado resumido do núcleo (usado pelo topo de todas as abas e pelo anel da tela inicial)
function painel_saude() {
    require_once __DIR__ . '/cron_vigia.php';
    $v = cron_vigia_estado();
    if (cerebro_emergencia()) return ['nivel' => 'parado', 'rotulo' => 'Parada de emergência', 'min' => $v['min'] ?? null];
    if (cerebro_pausado()) return ['nivel' => 'pausa', 'rotulo' => 'Pausado', 'min' => $v['min'] ?? null];
    if (!$v) return ['nivel' => 'sem', 'rotulo' => 'Sem registro de ciclo', 'min' => null];
    if ($v['min'] >= CRON_VIGIA_MIN) return ['nivel' => 'atraso', 'rotulo' => 'Ciclo atrasado', 'min' => $v['min']];
    if ($v['min'] >= 10) return ['nivel' => 'lento', 'rotulo' => 'Ativo, ciclo demorando', 'min' => $v['min']];
    return ['nivel' => 'ok', 'rotulo' => 'Ativo', 'min' => $v['min']];
}
