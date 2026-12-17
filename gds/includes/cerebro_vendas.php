<?php
// ============================================================
// Cérebro → Fechar vendas (2026-12-13)
// O dado que mais pesava: dezenas de leads mandaram a última mensagem e ficaram horas ou dias sem resposta nossa.
// Aqui o cérebro monta a fila do que está mais perto de virar venda, diz o porquê e já traz a resposta sugerida:
//   • quem está esperando a gente (a última mensagem da conversa é do lead);
//   • a força do sinal (quer fechar > perguntou o preço > pediu link/o que inclui > interessado…);
//   • quem abriu a prévia (fecha bem mais, pelos dados do próprio GDS);
//   • quanto tempo está esperando (depois de 14 dias, esfriou).
// Também agenda a leitura pela IA de quem ficou só com a leitura por palavras e manda um resumo por dia ao dono.
// Só leitura de prospects/prospect_conversa e configuracoes; envio continua pela tela da Prospecção.
// ============================================================

const CV_PESO_INTENCAO = ['fechar' => 100, 'preco' => 80, 'inclui' => 62, 'link' => 60, 'interessado' => 55, 'duvida' => 45, 'quem' => 40,
    'outro' => 28, 'sem_tempo' => 12, 'ja_tenho' => 5, 'nao_preciso' => 5];

function cv_pronto() {
    global $pdo;
    static $ok = null;
    if ($ok !== null) return $ok;
    try { $pdo->query("SELECT preco_criacao, vendedor_id, ia_sugestoes FROM prospects LIMIT 0"); $ok = true; } catch (PDOException $e) { $ok = false; }
    return $ok;
}

// Leads abertos (sem optout, não descartados, não viraram cliente) cuja última mensagem é deles
function cerebro_vendas_esperando() {
    global $pdo;
    if (!cv_pronto()) return [];
    $st = $pdo->query("SELECT p.id, p.nome, p.categoria, p.cidade, p.bairro, p.status, p.ia_intencao, p.ia_leitura, p.ia_sugestoes, p.previa_aberta_em,
            p.preco_criacao, p.vendedor_id, u.ultima_em, u.ultima_texto
        FROM prospects p
        JOIN LATERAL (SELECT c.direcao, c.criado_em ultima_em, c.texto ultima_texto FROM prospect_conversa c WHERE c.prospect_id = p.id
                      ORDER BY c.criado_em DESC, c.id DESC LIMIT 1) u ON u.direcao = 'in'
        WHERE p.optout_em IS NULL AND p.empresa_id IS NULL AND p.status NOT IN ('descartado','fechado')
          AND u.ultima_em > NOW() - INTERVAL '30 days'
        LIMIT 400");
    return $st->fetchAll();
}

// Pontua e explica. Quanto maior, mais perto de venda e mais urgente.
function cerebro_vendas_pontuar(array $l) {
    $int = (string)($l['ia_intencao'] ?? '');
    $pts = CV_PESO_INTENCAO[$int] ?? 30;
    $horas = max(0, (time() - strtotime((string)$l['ultima_em'])) / 3600);
    $motivos = [];
    if (!empty($l['previa_aberta_em'])) { $pts += 20; $motivos[] = 'abriu a prévia'; }
    // Urgência: esperando há algumas horas sobe; passou de 3 dias começa a esfriar; 14+ dias, quase frio
    if ($horas >= 2 && $horas < 72) $pts += 10;
    elseif ($horas >= 72 && $horas < 336) $pts -= 10;
    elseif ($horas >= 336) $pts -= 35;
    $semPreco = $int === 'preco' && ($l['preco_criacao'] === null || $l['preco_criacao'] === '');
    $acao = match (true) {
        $int === 'fechar' => 'Quer fechar: confirme e mande o pagamento (Prospecção → 🎉 Fechou!).',
        $semPreco => 'Perguntou o preço e este lead não tem preço definido: defina o valor e responda.',
        $int === 'preco' => 'Perguntou o preço: responda com o valor e o que vem incluído.',
        $int === 'link' => 'Pediu o link: mande a prévia.',
        $int === 'inclui' => 'Perguntou o que vem incluído: responda e pergunte o que achou da prévia.',
        $int === 'interessado' => 'Mostrou interesse: puxe para a prévia e pergunte o que mudaria.',
        $int === 'sem_tempo' => 'Pediu para falar depois: combine um dia.',
        default => 'Respondeu e está esperando: leia a conversa.',
    };
    if ($semPreco) $pts += 5;
    $sug = json_decode((string)($l['ia_sugestoes'] ?? ''), true);
    $resposta = is_array($sug) && !empty($sug['respostas'][0]) ? (string)$sug['respostas'][0] : '';
    return [
        'id' => (int)$l['id'], 'nome' => (string)$l['nome'], 'ramo' => (string)($l['categoria'] ?? ''), 'local' => (string)(($l['bairro'] ?? '') ?: ($l['cidade'] ?? '')),
        'intencao' => $int, 'intencao_txt' => PROSP_INTENCOES[$int] ?? 'Sem leitura', 'pontos' => (int)round($pts), 'horas' => $horas,
        'esperando_txt' => cv_tempo_txt($horas), 'ultima' => mb_strimwidth((string)$l['ultima_texto'], 0, 160, '…'),
        'acao' => $acao, 'motivos' => $motivos, 'resposta' => $resposta, 'sem_preco' => $semPreco, 'do_vendedor' => !empty($l['vendedor_id']),
    ];
}

function cv_tempo_txt($horas) {
    if ($horas < 1) return 'menos de 1 h';
    if ($horas < 48) return (int)round($horas) . ' h';
    return (int)round($horas / 24) . ' dias';
}

function cerebro_vendas_fila($limite = 40) {
    if (!function_exists('prosp_link_previa')) require_once __DIR__ . '/prospeccao.php';
    if (!defined('PROSP_INTENCOES')) require_once __DIR__ . '/prospeccao_piloto.php';
    $fila = array_map('cerebro_vendas_pontuar', cerebro_vendas_esperando());
    usort($fila, fn($a, $b) => $b['pontos'] <=> $a['pontos'] ?: $a['horas'] <=> $b['horas']);
    return array_slice($fila, 0, $limite);
}

function cerebro_vendas_resumo(array $fila = null) {
    $todos = $fila ?? array_map('cerebro_vendas_pontuar', cerebro_vendas_esperando());
    $r = ['esperando' => count($todos), 'quentes' => 0, 'mais_24h' => 0, 'sem_preco' => 0, 'querem_fechar' => 0];
    foreach ($todos as $l) {
        if ($l['pontos'] >= 70) $r['quentes']++;
        if ($l['horas'] >= 24) $r['mais_24h']++;
        if ($l['sem_preco']) $r['sem_preco']++;
        if ($l['intencao'] === 'fechar') $r['querem_fechar']++;
    }
    return $r;
}

// Rotina do cérebro (cron). Uma vez por dia, depois das 8 h:
//   1) quem está esperando e só tem leitura por palavras (ou nenhuma) volta para a IA ler (até 15 por dia, só de até 3 dias);
//   2) um aviso no WhatsApp do dono com os 5 mais quentes.
function cerebro_vendas_rotina() {
    if (!cv_pronto() || (int)date('G') < 8 || get_config('cv_rotina_dia', '') === date('Y-m-d')) return null;
    set_config('cv_rotina_dia', date('Y-m-d'));
    if (!defined('PROSP_INTENCOES')) require_once __DIR__ . '/prospeccao_piloto.php';
    if (!function_exists('prosp_alertar')) require_once __DIR__ . '/prospeccao.php';
    $brutos = cerebro_vendas_esperando();
    $todos = array_map('cerebro_vendas_pontuar', $brutos);
    $reler = [];
    foreach ($brutos as $l) {
        if (count($reler) >= 15) break;
        $semIa = ($l['ia_intencao'] ?? '') === '' || str_starts_with((string)($l['ia_leitura'] ?? ''), 'Leitura automática por palavras');
        if ($semIa && strtotime((string)$l['ultima_em']) > time() - 72 * 3600) $reler[] = (int)$l['id'];
    }
    if ($reler && function_exists('prosp_fila_leitura_add')) prosp_fila_leitura_add($reler);
    usort($todos, fn($a, $b) => $b['pontos'] <=> $a['pontos']);
    $top = array_slice(array_filter($todos, fn($l) => $l['pontos'] >= 45), 0, 5);
    if ($top && get_config('cv_aviso_diario', '1') === '1') {
        $linhas = array_map(fn($l) => '• ' . $l['nome'] . ' — ' . $l['intencao_txt'] . ', esperando há ' . $l['esperando_txt'], $top);
        prosp_alertar("🎯 Fechar vendas hoje: " . count($todos) . " lead(s) esperando resposta. Os mais quentes:\n" . implode("\n", $linhas)
            . "\nResposta pronta para cada um em Admin → Cérebro → Fechar vendas.");
    }
    if (function_exists('cerebro_registrar')) cerebro_registrar('vendas_fila', ['meta' => ['esperando' => count($todos), 'quentes' => count($top), 'reler' => count($reler)]]);
    return ['esperando' => count($todos), 'reler' => count($reler)];
}

// ============================================================
// Fila do ciclo comercial (missão 2026-12, fase F): o que está parado em cada etapa, do interesse ao dinheiro.
//   interessados sem proposta → propostas sem resposta → aceitas sem cobrança → cobranças sem pagamento →
//   clientes novos em implantação → clientes em risco.
// Só leitura. Cada consulta tolera tabela/coluna ainda não criada (migração roda na primeira visita).
// ============================================================
function cv_ciclo_q($sql) {
    global $pdo;
    try { return $pdo->query($sql)->fetchAll(); } catch (PDOException $e) { error_log('GDS ciclo comercial: ' . $e->getMessage()); return []; }
}

function cerebro_ciclo_etapas() {
    return [
        'sem_proposta' => ['titulo' => 'Interessados sem proposta', 'passo' => 'Mande a proposta (Comercial → Propostas) ou o preço do lead.'],
        'proposta_parada' => ['titulo' => 'Propostas sem resposta há 2 dias ou mais', 'passo' => 'Faça o acompanhamento: pergunte se ficou alguma dúvida.'],
        'aceita_sem_cobranca' => ['titulo' => 'Aceitaram e ainda não foram cobrados', 'passo' => 'Vire cliente e gere a cobrança (o pagamento ativa o site).'],
        'cobranca_aberta' => ['titulo' => 'Cobranças sem pagamento', 'passo' => 'Mande a segunda via ou confirme se pagou por outro meio. Cobrança emitida não é dinheiro recebido.'],
        'implantacao' => ['titulo' => 'Clientes novos em implantação', 'passo' => 'Ajude a publicar o site, cadastrar serviços e entrar no painel.'],
        'risco' => ['titulo' => 'Clientes em risco de cancelar', 'passo' => 'Fale com o cliente antes do vencimento (a mensagem pronta está na Central de inteligência).'],
    ];
}

function cerebro_ciclo_fila($limitePorEtapa = 15) {
    $lim = max(1, min(50, (int)$limitePorEtapa));
    if (!function_exists('intel_saude_empresas')) require_once __DIR__ . '/inteligencia.php';
    if (!defined('PROSP_INTENCOES')) require_once __DIR__ . '/prospeccao_piloto.php';
    $dias = fn($em) => $em ? max(0, (int)floor((time() - strtotime((string)$em)) / 86400)) : null;
    $f = array_fill_keys(array_keys(cerebro_ciclo_etapas()), []);
    foreach (cv_ciclo_q("SELECT p.id, p.nome, p.ia_intencao, COALESCE(p.ultima_resposta_em, p.atualizado_em) em FROM prospects p
            WHERE p.empresa_id IS NULL AND p.optout_em IS NULL AND p.status NOT IN ('descartado','fechado')
              AND (p.ia_intencao IN ('interessado','preco','inclui','link','fechar') OR p.status='negociando')
              AND NOT EXISTS (SELECT 1 FROM comercial_propostas cp WHERE cp.prospect_id = p.id)
              AND COALESCE(p.ultima_resposta_em, p.atualizado_em) > NOW() - INTERVAL '30 days'
            ORDER BY CASE p.ia_intencao WHEN 'fechar' THEN 0 WHEN 'preco' THEN 1 ELSE 2 END, em DESC LIMIT $lim") as $r)
        $f['sem_proposta'][] = ['nome' => $r['nome'], 'detalhe' => (PROSP_INTENCOES[$r['ia_intencao']] ?? 'Em negociação'), 'dias' => $dias($r['em']), 'link' => 'prospeccao.php?aba=conversas&lead=' . (int)$r['id']];
    foreach (cv_ciclo_q("SELECT cp.id, cp.valor, cp.criado_em, cp.vista_em, p.id pid, COALESCE(p.nome, cp.titulo) nome FROM comercial_propostas cp LEFT JOIN prospects p ON p.id = cp.prospect_id
            WHERE cp.aceita_em IS NULL AND cp.criado_em < NOW() - INTERVAL '48 hours' AND cp.criado_em > NOW() - INTERVAL '45 days'
              AND (p.id IS NULL OR (p.empresa_id IS NULL AND p.status NOT IN ('descartado','fechado') AND p.optout_em IS NULL))
            ORDER BY cp.vista_em DESC NULLS LAST, cp.criado_em DESC LIMIT $lim") as $r)
        $f['proposta_parada'][] = ['nome' => $r['nome'], 'detalhe' => ($r['valor'] !== null ? intel_dinheiro($r['valor']) . ' · ' : '') . ($r['vista_em'] ? 'abriu a proposta' : 'ainda não abriu'), 'dias' => $dias($r['criado_em']), 'link' => $r['pid'] ? 'prospeccao.php?aba=conversas&lead=' . (int)$r['pid'] : 'comercial.php'];
    foreach (cv_ciclo_q("SELECT p.id, p.nome, p.empresa_id, MAX(cp.aceita_em) aceita_em, MAX(cp.valor) valor FROM comercial_propostas cp JOIN prospects p ON p.id = cp.prospect_id
            WHERE cp.aceita_em IS NOT NULL AND (p.empresa_id IS NULL OR NOT EXISTS (SELECT 1 FROM pagamentos_assinaturas pa WHERE pa.empresa_id = p.empresa_id))
            GROUP BY p.id, p.nome, p.empresa_id ORDER BY MAX(cp.aceita_em) DESC LIMIT $lim") as $r)
        $f['aceita_sem_cobranca'][] = ['nome' => $r['nome'], 'detalhe' => ($r['empresa_id'] ? 'cliente criado, sem cobrança' : 'ainda não virou cliente') . ($r['valor'] !== null ? ' · ' . intel_dinheiro($r['valor']) : ''), 'dias' => $dias($r['aceita_em']), 'link' => $r['empresa_id'] ? 'empresa_editar.php?id=' . (int)$r['empresa_id'] : 'prospeccao.php?aba=conversas&lead=' . (int)$r['id']];
    foreach (cv_ciclo_q("SELECT pa.id, pa.valor, pa.vencimento, pa.criado_em, pa.link_pagamento, e.id eid, e.nome FROM pagamentos_assinaturas pa JOIN empresas e ON e.id = pa.empresa_id
            WHERE pa.status IN ('pendente','atrasado') AND pa.pago_em IS NULL AND (pa.vencimento < CURRENT_DATE OR pa.criado_em < NOW() - INTERVAL '3 days')
            ORDER BY pa.vencimento LIMIT $lim") as $r)
        $f['cobranca_aberta'][] = ['nome' => $r['nome'], 'detalhe' => intel_dinheiro($r['valor']) . ' · vence ' . date('d/m', strtotime($r['vencimento'])) . ($r['link_pagamento'] ? '' : ' · sem link de pagamento'), 'dias' => $dias($r['criado_em']), 'link' => 'empresa_editar.php?id=' . (int)$r['eid']];
    foreach (cv_ciclo_q("SELECT e.id, e.nome, e.criado_em, COALESCE(s.publicado, false) publicado,
                (SELECT COUNT(*) FROM servicos sv WHERE sv.empresa_id = e.id) servicos,
                (SELECT MAX(u.ultimo_login) FROM usuarios u WHERE u.empresa_id = e.id) login
            FROM empresas e LEFT JOIN sites s ON s.empresa_id = e.id
            WHERE e.status <> 'cancelado' AND e.criado_em > NOW() - INTERVAL '30 days' ORDER BY e.criado_em DESC LIMIT 60") as $r) {
        $falta = [];
        if (!$r['publicado']) $falta[] = 'site não publicado';
        if ((int)$r['servicos'] === 0) $falta[] = 'sem serviços';
        if (!$r['login']) $falta[] = 'nunca entrou no painel';
        if ($falta && count($f['implantacao']) < $lim) $f['implantacao'][] = ['nome' => $r['nome'], 'detalhe' => implode(', ', $falta), 'dias' => $dias($r['criado_em']), 'link' => 'empresa_editar.php?id=' . (int)$r['id']];
    }
    foreach (intel_saude_empresas() as $s) {
        if (($s['risco'] ?? '') !== 'alto' || count($f['risco']) >= $lim) continue;
        $f['risco'][] = ['nome' => $s['nome'], 'detalhe' => implode(', ', array_slice((array)($s['ruim'] ?? []), 0, 2)), 'dias' => null, 'link' => 'empresa_editar.php?id=' . (int)$s['id']];
    }
    return $f;
}
