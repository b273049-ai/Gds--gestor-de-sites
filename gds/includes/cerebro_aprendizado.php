<?php
// ============================================================
// CÉREBRO — APRENDIZADO CONTÍNUO (migração 62, Etapa 4)
// O Cérebro gera perguntas de investigação a partir de DADOS REAIS e o Jarvis as responde com consultas.
// Regras:
//   • só nasce pergunta quando existe dado para respondê-la (ramo com 20+ envios, objeção com 5+ casos, etc.);
//   • a mesma pergunta não se repete no mesmo período (chave = assunto + dia/semana); teto de 300 por dia;
//   • resposta sem amostra suficiente fica "sem dados" e NÃO vira conhecimento;
//   • fato (contagem direta) × hipótese (amostra pequena) × conclusão (amostra grande) ficam separados;
//   • o que foi validado vira conhecimento reutilizável (cerebro_conhecimento, com versão a cada nova resposta);
//   • problema encontrado vira tarefa (para você ou para o engenheiro), nunca correção escondida;
//   • até 3 tentativas por pergunta: depois ela falha e sai da fila (sem ciclo infinito).
// Tudo por SQL, sem IA: custo zero e resposta verificável.
// ============================================================
require_once __DIR__ . '/cerebro_nucleo.php';

const CEREBRO_PERGUNTAS_DIA = 300;

function aprendizado_pronto() {
    static $ok = null;
    if ($ok !== null) return $ok;
    global $pdo;
    try { $ok = nucleo_pronto() && (bool)$pdo->query("SELECT to_regclass('public.cerebro_perguntas') IS NOT NULL")->fetchColumn(); }
    catch (Throwable $e) { $ok = false; }
    return $ok;
}

// Confiança pela amostra: abaixo de 10 casos não se conclui nada
// Conclusão sobre VENDA depende de quantas vendas houve, não de quantos envios: com 2 vendas, qualquer
// "o melhor horário" pode ser sorte. Menos de 5 vendas no grupo = hipótese com confiança baixa.
function cerebro_conf_vendas($conf, $tipo, $vendas) {
    $vendas = (int)$vendas;
    if ($vendas >= 5) return [$conf, $tipo];
    return [min($conf, $vendas === 0 ? 50 : 40), 'hipotese'];
}

function cerebro_conf_amostra($n) {
    if ($n >= 100) return [85, 'conclusao'];
    if ($n >= 30) return [75, 'conclusao'];
    if ($n >= 10) return [60, 'hipotese'];
    return [0, null];
}

function cerebro_pct($a, $b) { return $b > 0 ? number_format(100 * $a / $b, 1, ',', '.') . '%' : '0%'; }

// ---------- geração ----------
// Cada candidata: [assunto, período, área, texto, investigador, params, prioridade]
function cerebro_perguntas_candidatas() {
    $sem = date('o-\WW'); $dia = date('Y-m-d');
    $c = [];
    $add = function ($assunto, $periodo, $area, $texto, $inv, $params = [], $prio = 50) use (&$c) {
        $c[] = compact('assunto', 'periodo', 'area', 'texto', 'inv', 'params', 'prio');
    };
    // ----- COMERCIAL (prospecção e vendas) -----
    $tot = cerebro_q("SELECT COUNT(*)::int n, COUNT(*) FILTER (WHERE respondeu_em IS NOT NULL)::int r, COUNT(*) FILTER (WHERE previa_aberta_em IS NOT NULL)::int pv
                      FROM prospects WHERE contatado_em > NOW() - INTERVAL '90 days'")[0] ?? ['n' => 0, 'r' => 0, 'pv' => 0];
    foreach (['segmento' => 'ramo', 'vendedor' => 'vendedor', 'cidade' => 'cidade'] as $dim => $nome) {
        foreach (cerebro_funil($dim, 90) as $g) {
            if ((int)$g['enviados'] < 20) continue;
            $add("funil:$dim:" . mb_substr(mb_strtolower($g['grupo']), 0, 60), $sem, 'comercial',
                "No $nome \"{$g['grupo']}\", quantos leads respondem e quantos fecham (90 dias)?", 'funil_grupo', ['dim' => $dim, 'grupo' => $g['grupo']], 55);
        }
    }
    if ((int)$tot['n'] >= 50) {
        $add('melhor:hora', $sem, 'comercial', 'Em que horário a 1ª mensagem tem mais resposta e mais venda?', 'melhor_grupo', ['dim' => 'hora'], 60);
        $add('melhor:dia', $sem, 'comercial', 'Em que dia da semana a 1ª mensagem tem mais resposta e mais venda?', 'melhor_grupo', ['dim' => 'dia'], 55);
        $add('melhor:fonte', $sem, 'comercial', 'De qual fonte vêm os leads que mais respondem e fecham?', 'melhor_grupo', ['dim' => 'fonte'], 55);
        $add('optout', $sem, 'comercial', 'Quantos leads pediram para parar de receber mensagens nesta semana, e em quais ramos?', 'optout', [], 70);
    }
    if ((int)$tot['r'] >= 10) $add('tempo_resposta', $sem, 'comercial', 'Quanto tempo os leads levam para responder a 1ª mensagem?', 'tempo_resposta', [], 50);
    if ((int)$tot['pv'] >= 10) $add('previa', $sem, 'comercial', 'Quem abre a prévia do site fecha mais do que quem não abre?', 'previa', [], 60);
    foreach (cerebro_q("SELECT chave, SUM(ocorrencias)::int n FROM cerebro_objecoes GROUP BY 1 HAVING SUM(ocorrencias) >= 5 ORDER BY 2 DESC LIMIT 15") as $o) {
        $add('objecao:' . $o['chave'], $sem, 'comercial', 'Dos leads que disseram "' . cerebro_nome_intencao($o['chave']) . '", quantos fecharam mesmo assim?', 'objecao', ['chave' => $o['chave']], 55);
    }
    $np = (int)(cerebro_q("SELECT COUNT(*)::int n FROM comercial_propostas")[0]['n'] ?? 0);
    if ($np >= 3) $add('propostas', $sem, 'comercial', 'Quantas propostas foram vistas e aceitas, e quanto tempo levam até o aceite?', 'propostas', [], 60);

    // ----- INTERNA (saúde, segurança, clientes) -----
    $add('rls', $dia, 'interna', 'Existe alguma tabela do banco sem proteção de acesso (RLS)?', 'rls', [], 95);
    $add('migracao', $dia, 'interna', 'O banco está na versão certa, sem erro de atualização?', 'migracao', [], 90);
    if (get_config('cron_ultimo', '') !== '') $add('cron', $dia, 'interna', 'Alguma rotina automática deu erro na última execução do cron?', 'cron', [], 85);
    foreach (cerebro_q("SELECT provedor, SUM(chamadas)::int n FROM ia_uso WHERE dia > CURRENT_DATE - 7 GROUP BY 1 HAVING SUM(chamadas) >= 10") as $p) {
        $add('ia_falhas:' . $p['provedor'], $dia, 'interna', 'A IA ' . ia_nome_provedor($p['provedor']) . ' está falhando muito (7 dias)?', 'ia_falhas', ['provedor' => $p['provedor']], 70);
    }
    if (cerebro_q("SELECT 1 FROM ia_uso WHERE dia > CURRENT_DATE - 7 AND ms_total > 0 LIMIT 1")) $add('ia_lenta', $dia, 'interna', 'Quais funções de IA estão lentas (média acima de 15 s)?', 'ia_lenta', [], 45);
    if (cerebro_q("SELECT 1 FROM pagamentos_assinaturas LIMIT 1")) $add('cobrancas', $dia, 'interna', 'Há cobranças de clientes vencidas há mais de 7 dias?', 'cobrancas', [], 65);
    if (cerebro_q("SELECT 1 FROM empresas WHERE status='ativo' LIMIT 1")) $add('rascunho', $sem, 'interna', 'Quais empresas ativas ainda não publicaram o site?', 'rascunho', [], 60);
    if (cerebro_q("SELECT 1 FROM cerebro_tarefas WHERE estado='falhou' AND concluida_em > NOW() - INTERVAL '7 days' LIMIT 1")) $add('tarefas_falhas', $dia, 'interna', 'Quais tarefas do Cérebro e do Jarvis estão falhando, e por quê?', 'tarefas_falhas', [], 75);
    $add('aprovacoes', $dia, 'interna', 'Quantas sugestões do Jarvis estão paradas esperando aprovação, e de que tipo?', 'aprovacoes', [], 50);
    foreach (cerebro_q("SELECT id, nome FROM empresas WHERE status='ativo' ORDER BY id LIMIT 200") as $e) {
        $add('cliente:' . (int)$e['id'], $sem, 'interna', 'A empresa "' . mb_strimwidth($e['nome'], 0, 60, '…') . '" corre risco de cancelar?', 'cliente_risco', ['empresa_id' => (int)$e['id']], 65);
    }

    // ----- GERAL (tecnologia e mercado, só fontes gratuitas do radar do Jarvis) -----
    foreach (cerebro_q("SELECT id, titulo FROM jarvis_trends WHERE dia >= CURRENT_DATE - 1 AND nicho IN ('IA e tecnologia', 'Pequenos negócios') ORDER BY pontos DESC NULLS LAST, id DESC LIMIT 8") as $t) {
        $add('tendencia:' . (int)$t['id'], $dia, 'geral', 'O assunto em alta "' . mb_strimwidth($t['titulo'], 0, 120, '…') . '" tem relação com o que o GDS vende?', 'tendencia', ['trend_id' => (int)$t['id']], 30);
    }
    return $c;
}

function cerebro_nome_intencao($k) {
    if (defined('PROSP_INTENCOES') && isset(PROSP_INTENCOES[$k])) return PROSP_INTENCOES[$k];
    return ['preco' => 'quanto custa', 'ja_tenho' => 'já tenho site', 'nao_preciso' => 'não preciso', 'sem_tempo' => 'sem tempo', 'duvida' => 'tenho uma dúvida', 'quem' => 'quem é você', 'nao_quer' => 'não quero', 'parar' => 'pare de mandar'][$k] ?? $k;
}

function cerebro_perguntas_hoje() {
    return (int)(cerebro_q("SELECT COUNT(*)::int n FROM cerebro_perguntas WHERE criada_em >= CURRENT_DATE")[0]['n'] ?? 0);
}

// Gera as perguntas novas (sem duplicar, até o teto do dia). Devolve quantas nasceram.
function cerebro_perguntas_gerar() {
    if (!aprendizado_pronto()) return 0;
    global $pdo;
    $vagas = CEREBRO_PERGUNTAS_DIA - cerebro_perguntas_hoje();
    if ($vagas <= 0) return 0;
    $cands = cerebro_perguntas_candidatas();
    usort($cands, fn($a, $b) => $b['prio'] <=> $a['prio']);
    $n = 0;
    $st = $pdo->prepare("INSERT INTO cerebro_perguntas (chave, assunto, area, texto, investigador, params, prioridade) VALUES (?,?,?,?,?,?,?) ON CONFLICT (chave) DO NOTHING RETURNING id");
    foreach ($cands as $q) {
        if ($n >= $vagas) break;
        if (!isset(cerebro_investigadores()[$q['inv']])) continue;
        $assunto = mb_substr($q['assunto'], 0, 120);
        try {
            $st->execute([mb_substr($assunto . ':' . $q['periodo'], 0, 160), $assunto, $q['area'], mb_substr($q['texto'], 0, 400), $q['inv'],
                json_encode($q['params'], JSON_UNESCAPED_UNICODE), max(0, min(100, (int)$q['prio']))]);
            if ($st->fetchColumn()) $n++;
        } catch (Throwable $e) {}
    }
    return $n;
}

// ---------- investigação ----------
function cerebro_investigadores() {
    return [
        'funil_grupo' => 'inv_funil_grupo', 'melhor_grupo' => 'inv_melhor_grupo', 'optout' => 'inv_optout', 'tempo_resposta' => 'inv_tempo_resposta',
        'previa' => 'inv_previa', 'objecao' => 'inv_objecao', 'propostas' => 'inv_propostas',
        'rls' => 'inv_rls', 'migracao' => 'inv_migracao', 'cron' => 'inv_cron', 'ia_falhas' => 'inv_ia_falhas', 'ia_lenta' => 'inv_ia_lenta',
        'cobrancas' => 'inv_cobrancas', 'rascunho' => 'inv_rascunho', 'tarefas_falhas' => 'inv_tarefas_falhas', 'aprovacoes' => 'inv_aprovacoes',
        'cliente_risco' => 'inv_cliente_risco', 'tendencia' => 'inv_tendencia',
    ];
}

// Responde até $n perguntas dentro do orçamento de tempo. Devolve [respondidas, sem_dados, falhas].
function cerebro_investigar($n = 25, $segundos = 10) {
    if (!aprendizado_pronto()) return ['respondidas' => 0, 'sem_dados' => 0, 'falhas' => 0];
    global $pdo;
    $ini = microtime(true);
    $cont = ['respondidas' => 0, 'sem_dados' => 0, 'falhas' => 0];
    $fila = cerebro_q("SELECT * FROM cerebro_perguntas WHERE estado='aberta' ORDER BY prioridade DESC, id LIMIT " . max(1, min(100, (int)$n)));
    $inv = cerebro_investigadores();
    foreach ($fila as $q) {
        if (microtime(true) - $ini > $segundos) break;
        // trava otimista: só quem muda de 'aberta' para 'aberta' com tentativa+1 segue
        $tr = $pdo->prepare("UPDATE cerebro_perguntas SET tentativas = tentativas + 1 WHERE id=? AND estado='aberta' AND tentativas=? RETURNING tentativas");
        $tr->execute([(int)$q['id'], (int)$q['tentativas']]);
        $tent = $tr->fetchColumn();
        if ($tent === false) continue;
        $fn = $inv[$q['investigador']] ?? null;
        try {
            if (!$fn || !function_exists($fn)) throw new RuntimeException('Investigador desconhecido.');
            $r = $fn(json_decode((string)$q['params'], true) ?: [], $q);
            cerebro_pergunta_registrar($q, $r);
            $cont[$r['estado'] === 'respondida' ? 'respondidas' : 'sem_dados']++;
        } catch (Throwable $e) {
            $estado = (int)$tent >= 3 ? 'falhou' : 'aberta';
            $pdo->prepare("UPDATE cerebro_perguntas SET estado=?, evidencia=? WHERE id=?")->execute([$estado, 'Erro: ' . mb_substr($e->getMessage(), 0, 300), (int)$q['id']]);
            $cont['falhas']++;
        }
    }
    return $cont;
}

// Grava a resposta e, se validada, promove a conhecimento (com versão) e abre tarefa para o problema encontrado
function cerebro_pergunta_registrar($q, $r) {
    global $pdo;
    $estado = $r['estado'] === 'respondida' ? 'respondida' : 'sem_dados';
    $kid = null;
    if ($estado === 'respondida' && !empty($r['conhecimento']) && (int)($r['confianca'] ?? 0) > 0) {
        $tipo = ['fato' => 'fato', 'hipotese' => 'hipotese', 'conclusao' => 'conclusao'][$r['conclusao'] ?? 'hipotese'] ?? 'hipotese';
        $kid = cerebro_conhecimento_salvar($r['resposta'], [
            'chave' => 'inv:' . $q['assunto'], 'categoria' => $r['categoria'] ?? ($q['area'] === 'comercial' ? 'comercial' : ($q['area'] === 'interna' ? 'operacao' : 'geral')),
            'tipo' => $tipo, 'confianca' => (int)$r['confianca'], 'origem' => 'cerebro',
            'fonte' => mb_substr(($r['evidencia'] ?? '') . ' (investigação #' . (int)$q['id'] . ', ' . date('d/m/Y') . ')', 0, 1000),
            'valido_ate' => date('Y-m-d', strtotime($tipo === 'fato' ? '+3 days' : '+21 days')),
            'empresa_id' => $r['empresa_id'] ?? null, 'motivo' => 'Nova investigação com dados mais recentes.',
        ]);
    }
    $pdo->prepare("UPDATE cerebro_perguntas SET estado=?, resposta=?, evidencia=?, amostra=?, confianca=?, conclusao=?, conhecimento_id=?, respondida_em=NOW() WHERE id=?")
        ->execute([$estado, mb_substr((string)($r['resposta'] ?? ''), 0, 4000), mb_substr((string)($r['evidencia'] ?? ''), 0, 2000),
            isset($r['amostra']) ? (int)$r['amostra'] : null, isset($r['confianca']) ? (int)$r['confianca'] : null, $r['conclusao'] ?? null, $kid, (int)$q['id']]);
    if (!empty($r['problema'])) {
        $p = $r['problema'];
        cerebro_tarefa_criar($p['tipo'] ?? 'verificar', mb_substr($p['titulo'], 0, 300), ['destino' => $p['destino'] ?? 'dono', 'area' => $p['area'] ?? 'operacao',
            'chave' => 'problema:' . $q['assunto'], 'origem' => 'cerebro', 'dados' => ['pergunta_id' => (int)$q['id'], 'evidencia' => $r['evidencia'] ?? '']]);
    }
}

// ----- investigadores comerciais -----
function inv_funil_grupo($p) {
    $g = null;
    foreach (cerebro_funil($p['dim'] ?? '', 90) as $l) if ($l['grupo'] === ($p['grupo'] ?? null)) { $g = $l; break; }
    if (!$g || (int)$g['enviados'] < 10) return ['estado' => 'sem_dados', 'resposta' => 'Ainda não há envios suficientes nesse grupo.', 'evidencia' => 'prospects (90 dias)', 'amostra' => (int)($g['enviados'] ?? 0)];
    [$conf, $tipo] = cerebro_conf_amostra((int)$g['enviados']);
    $nome = ['segmento' => 'No ramo', 'vendedor' => 'Com o vendedor', 'cidade' => 'Na cidade'][$p['dim']] ?? 'Em';
    $txt = "$nome {$g['grupo']}: de {$g['enviados']} leads contatados em 90 dias, {$g['responderam']} responderam (" . cerebro_pct($g['responderam'], $g['enviados'])
        . ") e {$g['fecharam']} fecharam (" . cerebro_pct($g['fecharam'], $g['enviados']) . ')' . ((float)$g['receita'] > 0 ? ', com receita de ' . intel_dinheiro_c($g['receita']) : '') . '.';
    $problema = null;
    if ($p['dim'] === 'segmento' && (int)$g['enviados'] >= 30 && (int)$g['responderam'] >= 5 && (int)$g['fecharam'] === 0) {
        $problema = ['titulo' => "Revisar a oferta para {$g['grupo']}: responde ({$g['responderam']} de {$g['enviados']}) mas ninguém fechou.", 'area' => 'comercial'];
    }
    return ['estado' => 'respondida', 'resposta' => $txt, 'evidencia' => "prospects contatados nos últimos 90 dias, agrupados por {$p['dim']}; receita de pagamentos_assinaturas pagos",
        'amostra' => (int)$g['enviados'], 'confianca' => $conf, 'conclusao' => $tipo, 'conhecimento' => true, 'categoria' => 'comercial', 'problema' => $problema];
}

function intel_dinheiro_c($v) { return 'R$ ' . number_format((float)$v, 2, ',', '.'); }

function inv_melhor_grupo($p) {
    $dim = $p['dim'] ?? '';
    $ls = array_values(array_filter(cerebro_funil($dim, 90), fn($l) => (int)$l['enviados'] >= 10));
    $total = array_sum(array_map(fn($l) => (int)$l['enviados'], $ls));
    if (count($ls) < 2 || $total < 30) return ['estado' => 'sem_dados', 'resposta' => 'Poucos grupos com 10 ou mais envios para comparar.', 'evidencia' => 'prospects (90 dias)', 'amostra' => $total];
    $nomeG = function ($g) use ($dim) {
        if ($dim === 'hora') return $g . 'h–' . ((int)$g + 2) . 'h';
        if ($dim === 'dia') return [1 => 'segunda', 2 => 'terça', 3 => 'quarta', 4 => 'quinta', 5 => 'sexta', 6 => 'sábado', 7 => 'domingo'][(int)$g] ?? $g;
        return $g;
    };
    usort($ls, fn($a, $b) => [cerebro_taxa($b['fecharam'], $b['enviados']), cerebro_taxa($b['responderam'], $b['enviados'])] <=> [cerebro_taxa($a['fecharam'], $a['enviados']), cerebro_taxa($a['responderam'], $a['enviados'])]);
    $m = $ls[0];
    $resp = $ls; usort($resp, fn($a, $b) => cerebro_taxa($b['responderam'], $b['enviados']) <=> cerebro_taxa($a['responderam'], $a['enviados']));
    [$conf, $tipo] = cerebro_conf_amostra((int)$m['enviados']);
    $rot = ['hora' => 'horário', 'dia' => 'dia', 'fonte' => 'fonte'][$dim] ?? $dim;
    $txt = (int)$m['fecharam'] > 0
        ? "O $rot que mais vende é {$nomeG($m['grupo'])}: {$m['fecharam']} venda(s) em {$m['enviados']} envios (" . cerebro_pct($m['fecharam'], $m['enviados']) . '). O que mais tem resposta é ' . $nomeG($resp[0]['grupo']) . ' (' . cerebro_pct($resp[0]['responderam'], $resp[0]['enviados']) . ').'
        : "Ainda não há venda para comparar por $rot. O que mais tem resposta é " . $nomeG($resp[0]['grupo']) . ' (' . cerebro_pct($resp[0]['responderam'], $resp[0]['enviados']) . " de {$resp[0]['enviados']} envios).";
    if ((int)$m['fecharam'] === 0) { $tipo = 'hipotese'; $conf = min($conf, 60); }
    elseif ((int)$m['fecharam'] < 5) { [$conf, $tipo] = cerebro_conf_vendas($conf, $tipo, $m['fecharam']); $txt .= ' Ainda são poucas vendas: pode ser coincidência.'; }
    return ['estado' => 'respondida', 'resposta' => $txt, 'evidencia' => "prospects contatados nos últimos 90 dias por $rot (" . count($ls) . ' grupos com 10+ envios)', 'amostra' => $total,
        'confianca' => $conf, 'conclusao' => $tipo, 'conhecimento' => true, 'categoria' => 'comercial'];
}

function inv_optout() {
    $t = cerebro_q("SELECT COUNT(*) FILTER (WHERE contatado_em > NOW() - INTERVAL '7 days')::int env, COUNT(*) FILTER (WHERE optout_em > NOW() - INTERVAL '7 days')::int opt FROM prospects")[0] ?? ['env' => 0, 'opt' => 0];
    if ((int)$t['env'] < 10) return ['estado' => 'sem_dados', 'resposta' => 'Menos de 10 envios na semana.', 'evidencia' => 'prospects (7 dias)', 'amostra' => (int)$t['env']];
    $seg = cerebro_q("SELECT COALESCE(s.nome, NULLIF(p.categoria,''), 'Outros') g, COUNT(*)::int n FROM prospects p LEFT JOIN segmentos s ON s.slug=p.segmento_slug WHERE p.optout_em > NOW() - INTERVAL '7 days' GROUP BY 1 ORDER BY 2 DESC LIMIT 3");
    $taxa = (int)$t['opt'] / max(1, (int)$t['env']);
    $txt = "Na semana, {$t['opt']} pessoa(s) pediram para parar, de {$t['env']} contatadas (" . cerebro_pct($t['opt'], $t['env']) . ')' . ($seg ? '. Mais em: ' . implode(', ', array_map(fn($s) => "{$s['g']} ({$s['n']})", $seg)) : '') . '.';
    $problema = $taxa >= 0.05 && (int)$t['opt'] >= 3 ? ['titulo' => 'Muitos pedidos para parar na semana (' . cerebro_pct($t['opt'], $t['env']) . '): revisar a 1ª mensagem e o ritmo do piloto para proteger o número.', 'area' => 'comercial'] : null;
    return ['estado' => 'respondida', 'resposta' => $txt, 'evidencia' => 'prospects.optout_em e contatado_em (7 dias)', 'amostra' => (int)$t['env'], 'confianca' => 95, 'conclusao' => 'fato', 'conhecimento' => true, 'categoria' => 'comercial', 'problema' => $problema];
}

function inv_tempo_resposta() {
    $t = cerebro_q("SELECT COUNT(*)::int n, percentile_cont(0.5) WITHIN GROUP (ORDER BY EXTRACT(EPOCH FROM respondeu_em - contatado_em)) med,
            percentile_cont(0.8) WITHIN GROUP (ORDER BY EXTRACT(EPOCH FROM respondeu_em - contatado_em)) p80
        FROM prospects WHERE respondeu_em IS NOT NULL AND contatado_em IS NOT NULL AND respondeu_em >= contatado_em AND contatado_em > NOW() - INTERVAL '90 days'")[0] ?? null;
    if (!$t || (int)$t['n'] < 10) return ['estado' => 'sem_dados', 'resposta' => 'Menos de 10 respostas para medir.', 'evidencia' => 'prospects (90 dias)', 'amostra' => (int)($t['n'] ?? 0)];
    $fmt = function ($s) { $s = (float)$s; return $s < 3600 ? round($s / 60) . ' min' : ($s < 172800 ? number_format($s / 3600, 1, ',', '.') . ' h' : round($s / 86400) . ' dias'); };
    [$conf, $tipo] = cerebro_conf_amostra((int)$t['n']);
    return ['estado' => 'respondida', 'resposta' => "Metade dos leads que respondem o faz em até {$fmt($t['med'])}; 8 em cada 10, em até {$fmt($t['p80'])} ({$t['n']} respostas em 90 dias).",
        'evidencia' => 'prospects.respondeu_em − contatado_em (90 dias)', 'amostra' => (int)$t['n'], 'confianca' => $conf, 'conclusao' => $tipo, 'conhecimento' => true, 'categoria' => 'comercial'];
}

function inv_previa() {
    $l = cerebro_q("SELECT (previa_aberta_em IS NOT NULL) abriu, COUNT(*)::int n, COUNT(*) FILTER (WHERE empresa_id IS NOT NULL OR status='fechado')::int f
        FROM prospects WHERE contatado_em > NOW() - INTERVAL '90 days' GROUP BY 1");
    $g = ['t' => ['n' => 0, 'f' => 0], 'f' => ['n' => 0, 'f' => 0]];
    foreach ($l as $x) $g[pg_bool($x['abriu']) ? 't' : 'f'] = $x;
    if ((int)$g['t']['n'] < 10) return ['estado' => 'sem_dados', 'resposta' => 'Menos de 10 leads abriram a prévia.', 'evidencia' => 'prospects.previa_aberta_em (90 dias)', 'amostra' => (int)$g['t']['n']];
    [$conf, $tipo] = cerebro_conf_amostra((int)$g['t']['n']);
    if ((int)$g['t']['f'] + (int)$g['f']['f'] === 0) { $tipo = 'hipotese'; $conf = min($conf, 50); }
    else [$conf, $tipo] = cerebro_conf_vendas($conf, $tipo, (int)$g['t']['f'] + (int)$g['f']['f']);
    return ['estado' => 'respondida', 'resposta' => "Quem abriu a prévia fechou em " . cerebro_pct($g['t']['f'], $g['t']['n']) . " dos casos ({$g['t']['f']} de {$g['t']['n']}); quem não abriu, em " . cerebro_pct($g['f']['f'], $g['f']['n']) . " ({$g['f']['f']} de {$g['f']['n']}).",
        'evidencia' => 'prospects.previa_aberta_em × fechamento (90 dias)', 'amostra' => (int)$g['t']['n'] + (int)$g['f']['n'], 'confianca' => $conf, 'conclusao' => $tipo, 'conhecimento' => true, 'categoria' => 'comercial'];
}

function inv_objecao($p) {
    $o = cerebro_q("SELECT SUM(ocorrencias)::int n, SUM(conversoes)::int c FROM cerebro_objecoes WHERE chave=?", [(string)($p['chave'] ?? '')])[0] ?? null;
    if (!$o || (int)$o['n'] < 5) return ['estado' => 'sem_dados', 'resposta' => 'Menos de 5 casos dessa objeção.', 'evidencia' => 'cerebro_objecoes', 'amostra' => (int)($o['n'] ?? 0)];
    [$conf, $tipo] = cerebro_conf_amostra((int)$o['n']);
    if ($conf === 0) { $conf = 50; $tipo = 'hipotese'; }
    return ['estado' => 'respondida', 'resposta' => 'Dos leads que disseram "' . cerebro_nome_intencao($p['chave']) . "\", {$o['c']} de {$o['n']} fecharam mesmo assim (" . cerebro_pct($o['c'], $o['n']) . ').',
        'evidencia' => 'cerebro_objecoes (intenção lida pela IA × fechamento)', 'amostra' => (int)$o['n'], 'confianca' => $conf, 'conclusao' => $tipo, 'conhecimento' => true, 'categoria' => 'comercial'];
}

function inv_propostas() {
    $t = cerebro_q("SELECT COUNT(*)::int n, COUNT(vista_em)::int vistas, COUNT(aceita_em)::int aceitas,
            percentile_cont(0.5) WITHIN GROUP (ORDER BY EXTRACT(EPOCH FROM aceita_em - criado_em)) FILTER (WHERE aceita_em IS NOT NULL) med
        FROM comercial_propostas")[0] ?? null;
    if (!$t || (int)$t['n'] < 3) return ['estado' => 'sem_dados', 'resposta' => 'Menos de 3 propostas.', 'evidencia' => 'comercial_propostas', 'amostra' => (int)($t['n'] ?? 0)];
    $txt = "De {$t['n']} proposta(s), {$t['vistas']} foram abertas pelo cliente e {$t['aceitas']} aceitas (" . cerebro_pct($t['aceitas'], $t['n']) . ')'
        . ($t['med'] !== null ? ', com aceite em ' . round((float)$t['med'] / 86400, 1) . ' dia(s) (mediana).' : '.');
    $problema = (int)$t['n'] >= 3 && (int)$t['vistas'] < (int)$t['n'] / 2 ? ['titulo' => 'Mais da metade das propostas nem foi aberta: conferir se o link está chegando ao cliente.', 'area' => 'comercial'] : null;
    return ['estado' => 'respondida', 'resposta' => $txt, 'evidencia' => 'comercial_propostas (vista_em, aceita_em)', 'amostra' => (int)$t['n'], 'confianca' => 95, 'conclusao' => 'fato', 'conhecimento' => true, 'categoria' => 'comercial', 'problema' => $problema];
}

// ----- investigadores internos -----
function inv_rls() {
    $sem = cerebro_q("SELECT c.relname FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace WHERE n.nspname='public' AND c.relkind='r' AND NOT c.relrowsecurity ORDER BY 1 LIMIT 50");
    $tot = (int)(cerebro_q("SELECT COUNT(*)::int n FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace WHERE n.nspname='public' AND c.relkind='r'")[0]['n'] ?? 0);
    $nomes = array_column($sem, 'relname');
    return ['estado' => 'respondida', 'resposta' => $nomes ? count($nomes) . " tabela(s) sem RLS: " . implode(', ', $nomes) . '.' : "Todas as $tot tabelas do banco têm RLS ligado.",
        'evidencia' => 'pg_class.relrowsecurity (esquema public)', 'amostra' => $tot, 'confianca' => 99, 'conclusao' => 'fato', 'conhecimento' => true, 'categoria' => 'seguranca',
        'problema' => $nomes ? ['titulo' => 'Tabela(s) sem RLS no banco: ' . implode(', ', array_slice($nomes, 0, 8)) . '. Precisa de migração (aprovação sua).', 'area' => 'seguranca'] : null];
}

function inv_migracao() {
    $v = get_config('schema_versao', '?'); $e = get_config('schema_erro', '');
    $esperada = defined('GDS_SCHEMA_VERSAO') ? GDS_SCHEMA_VERSAO : null;
    $ok = $e === '' && ($esperada === null || (int)$v >= $esperada);
    return ['estado' => 'respondida', 'resposta' => $ok ? "Banco na versão $v, sem erro de atualização." : "Banco na versão $v" . ($esperada ? " (o código espera $esperada)" : '') . ($e !== '' ? '; erro: ' . mb_substr($e, 0, 200) : '') . '.',
        'evidencia' => 'configuracoes.schema_versao e schema_erro', 'amostra' => 1, 'confianca' => 99, 'conclusao' => 'fato', 'conhecimento' => false,
        'problema' => $ok ? null : ['titulo' => 'Atualização do banco com problema: ' . ($e !== '' ? mb_substr($e, 0, 150) : "versão $v"), 'area' => 'dados', 'destino' => 'engenheiro', 'tipo' => 'corrigir']];
}

function inv_cron() {
    $u = json_decode(get_config('cron_ultimo', ''), true);
    if (!is_array($u) || empty($u['quando'])) return ['estado' => 'sem_dados', 'resposta' => 'O cron ainda não registrou uma execução.', 'evidencia' => 'configuracoes.cron_ultimo', 'amostra' => 0];
    $min = (int)floor((time() - (int)$u['quando']) / 60);
    $erros = array_values(array_filter(array_map('strval', array_keys(array_filter((array)($u['erros'] ?? []))))));
    $txt = "Última execução do cron há $min min, em " . number_format((float)($u['segundos'] ?? 0), 1, ',', '.') . ' s' . ($erros ? '; com erro em: ' . implode(', ', $erros) . '.' : ', sem erro.');
    $int = json_decode((string)get_config('cron_interrompido', ''), true);
    if (is_array($int) && (int)($int['quando'] ?? 0) > time() - 86400) {
        $txt .= ' Nas últimas 24 h, uma execução parou no meio depois de "' . mb_substr((string)$int['depois_de'], 0, 40) . '".';
        if (!$erros && $min <= 20) $erros = ['interrompida depois de ' . mb_substr((string)$int['depois_de'], 0, 40)];
    }
    $problema = $erros ? ['titulo' => 'Rotina(s) do cron com erro: ' . implode(', ', $erros) . '.', 'area' => 'operacao', 'destino' => 'engenheiro', 'tipo' => 'corrigir']
        : ($min > 20 ? ['titulo' => "O cron não roda há $min minutos (deveria a cada 5): conferir Avançado → Cron Jobs na Hostinger.", 'area' => 'operacao'] : null);
    return ['estado' => 'respondida', 'resposta' => $txt, 'evidencia' => 'configuracoes.cron_ultimo (gravado pelo cron.php)', 'amostra' => 1, 'confianca' => 99, 'conclusao' => 'fato', 'conhecimento' => false, 'problema' => $problema];
}

function inv_ia_falhas($p) {
    $t = cerebro_q("SELECT SUM(chamadas)::int c, SUM(falhas)::int f FROM ia_uso WHERE provedor=? AND dia > CURRENT_DATE - 7", [(string)($p['provedor'] ?? '')])[0] ?? null;
    if (!$t || (int)$t['c'] < 10) return ['estado' => 'sem_dados', 'resposta' => 'Menos de 10 chamadas na semana.', 'evidencia' => 'ia_uso (7 dias)', 'amostra' => (int)($t['c'] ?? 0)];
    $taxa = (int)$t['f'] / max(1, (int)$t['c']);
    $nome = ia_nome_provedor($p['provedor']);
    return ['estado' => 'respondida', 'resposta' => "$nome: {$t['f']} falha(s) em {$t['c']} chamadas na semana (" . cerebro_pct($t['f'], $t['c']) . ').',
        'evidencia' => 'ia_uso (7 dias)', 'amostra' => (int)$t['c'], 'confianca' => 95, 'conclusao' => 'fato', 'conhecimento' => true, 'categoria' => 'operacao',
        'problema' => $taxa >= 0.2 ? ['titulo' => "A IA $nome falhou em " . cerebro_pct($t['f'], $t['c']) . ' das chamadas na semana: conferir cota, chave e modelo em Configurações.', 'area' => 'operacao'] : null];
}

function inv_ia_lenta() {
    $l = cerebro_q("SELECT recurso, SUM(chamadas)::int c, (SUM(ms_total) / GREATEST(SUM(chamadas),1))::int ms FROM ia_uso WHERE dia > CURRENT_DATE - 7 AND ms_total > 0 GROUP BY 1 HAVING SUM(chamadas) >= 5 ORDER BY 3 DESC LIMIT 5");
    if (!$l) return ['estado' => 'sem_dados', 'resposta' => 'Nenhuma função de IA com 5 ou mais chamadas medidas na semana.', 'evidencia' => 'ia_uso.ms_total (7 dias)', 'amostra' => 0];
    $lentas = array_values(array_filter($l, fn($x) => (int)$x['ms'] > 15000));
    $txt = $lentas ? 'Funções de IA lentas: ' . implode(', ', array_map(fn($x) => $x['recurso'] . ' (' . number_format($x['ms'] / 1000, 1, ',', '.') . ' s)', $lentas)) . '.'
        : 'Nenhuma função de IA passa de 15 s em média; a mais lenta é ' . $l[0]['recurso'] . ' (' . number_format($l[0]['ms'] / 1000, 1, ',', '.') . ' s).';
    return ['estado' => 'respondida', 'resposta' => $txt, 'evidencia' => 'ia_uso.ms_total / chamadas (7 dias)', 'amostra' => array_sum(array_column($l, 'c')), 'confianca' => 90, 'conclusao' => 'fato', 'conhecimento' => true, 'categoria' => 'engenharia',
        'problema' => $lentas ? ['titulo' => 'IA lenta em ' . $lentas[0]['recurso'] . ': avaliar modelo mais rápido ou prompt menor.', 'area' => 'produto', 'destino' => 'engenheiro', 'tipo' => 'melhorar'] : null];
}

function inv_cobrancas() {
    $t = cerebro_q("SELECT COUNT(*)::int n, COALESCE(SUM(valor),0) v, COUNT(DISTINCT empresa_id)::int e FROM pagamentos_assinaturas WHERE status IN ('pendente','atrasado') AND vencimento < CURRENT_DATE - 7")[0] ?? ['n' => 0, 'v' => 0, 'e' => 0];
    return ['estado' => 'respondida', 'resposta' => (int)$t['n'] ? "{$t['n']} cobrança(s) vencida(s) há mais de 7 dias, de {$t['e']} empresa(s), somando " . intel_dinheiro_c($t['v']) . '.' : 'Nenhuma cobrança vencida há mais de 7 dias.',
        'evidencia' => 'pagamentos_assinaturas (pendente/atrasado, vencimento < hoje − 7)', 'amostra' => (int)$t['n'], 'confianca' => 99, 'conclusao' => 'fato', 'conhecimento' => false,
        'problema' => (int)$t['n'] ? ['titulo' => "Cobrar {$t['n']} pagamento(s) vencido(s) há mais de 7 dias (" . intel_dinheiro_c($t['v']) . ').', 'area' => 'financeiro'] : null];
}

function inv_rascunho() {
    $l = cerebro_q("SELECT e.id, e.nome FROM empresas e LEFT JOIN sites s ON s.empresa_id = e.id WHERE e.status='ativo' AND COALESCE(s.publicado, false) = false ORDER BY e.id LIMIT 20");
    return ['estado' => 'respondida', 'resposta' => $l ? count($l) . ' empresa(s) ativa(s) com o site ainda em rascunho: ' . implode(', ', array_map(fn($x) => $x['nome'], array_slice($l, 0, 8))) . '.' : 'Todas as empresas ativas estão com o site publicado.',
        'evidencia' => 'empresas (ativo) × sites.publicado', 'amostra' => count($l), 'confianca' => 99, 'conclusao' => 'fato', 'conhecimento' => false,
        'problema' => $l ? ['titulo' => count($l) . ' cliente(s) pagando com o site em rascunho: ajudar a publicar (risco de cancelamento).', 'area' => 'clientes'] : null];
}

function inv_tarefas_falhas() {
    $l = cerebro_q("SELECT tipo, COUNT(*)::int n, MAX(erro) erro FROM cerebro_tarefas WHERE estado='falhou' AND concluida_em > NOW() - INTERVAL '7 days' GROUP BY 1 ORDER BY 2 DESC LIMIT 5");
    if (!$l) return ['estado' => 'respondida', 'resposta' => 'Nenhuma tarefa falhou nos últimos 7 dias.', 'evidencia' => 'cerebro_tarefas', 'amostra' => 0, 'confianca' => 99, 'conclusao' => 'fato', 'conhecimento' => false];
    return ['estado' => 'respondida', 'resposta' => 'Tarefas com falha (7 dias): ' . implode('; ', array_map(fn($x) => "{$x['tipo']} ({$x['n']}x): " . mb_strimwidth((string)$x['erro'], 0, 100, '…'), $l)) . '.',
        'evidencia' => 'cerebro_tarefas (estado falhou)', 'amostra' => array_sum(array_column($l, 'n')), 'confianca' => 99, 'conclusao' => 'fato', 'conhecimento' => false,
        'problema' => ['titulo' => 'Investigar tarefas que falham: ' . $l[0]['tipo'] . ' (' . $l[0]['n'] . 'x).', 'area' => 'operacao', 'destino' => 'engenheiro', 'tipo' => 'corrigir']];
}

function inv_aprovacoes() {
    $l = cerebro_q("SELECT tipo, COUNT(*)::int n, MIN(criado_em)::date d FROM jarvis_acoes WHERE status='aguardando' GROUP BY 1 ORDER BY 2 DESC");
    $tot = array_sum(array_column($l, 'n'));
    return ['estado' => 'respondida', 'resposta' => $tot ? "$tot sugestão(ões) esperando aprovação: " . implode(', ', array_map(fn($x) => "{$x['tipo']} ({$x['n']})", $l)) . '.' : 'Nenhuma sugestão esperando aprovação.',
        'evidencia' => 'jarvis_acoes (aguardando)', 'amostra' => $tot, 'confianca' => 99, 'conclusao' => 'fato', 'conhecimento' => false];
}

// Conhecimento de UM cliente: fica com empresa_id (nunca entra no contexto geral da IA nem se mistura com outro)
function inv_cliente_risco($p) {
    if (!function_exists('intel_saude_empresas')) require_once __DIR__ . '/inteligencia.php';
    $id = (int)($p['empresa_id'] ?? 0);
    $s = null;
    foreach (intel_saude_empresas(500) as $x) if ($x['id'] === $id) { $s = $x; break; }
    if (!$s) return ['estado' => 'sem_dados', 'resposta' => 'Empresa não encontrada ou cancelada.', 'evidencia' => 'intel_saude_empresas', 'amostra' => 0];
    $txt = 'Saúde ' . $s['pontos'] . '/100 (risco ' . (['alto' => 'alto', 'medio' => 'médio', 'baixo' => 'baixo'][$s['risco']] ?? $s['risco']) . ')' . ($s['ruim'] ? '. Pontos de atenção: ' . implode('; ', $s['ruim']) : '') . ($s['bom'] ? '. Pontos bons: ' . implode('; ', $s['bom']) : '') . '.';
    return ['estado' => 'respondida', 'resposta' => $txt, 'evidencia' => 'Central de inteligência (login, site, visitas, resultados e cobranças em 30 dias)', 'amostra' => 1, 'confianca' => 90, 'conclusao' => 'fato',
        'conhecimento' => true, 'categoria' => 'cliente', 'empresa_id' => $id,
        'problema' => $s['risco'] === 'alto' ? ['titulo' => 'Cliente em risco de cancelar: ' . mb_strimwidth($s['nome'], 0, 60, '…') . ' (' . ($s['ruim'][0] ?? 'saúde baixa') . ').', 'area' => 'clientes'] : null];
}

// Geral: o radar traz o assunto; aqui só se mede a relação com o que o GDS vende (palavras do negócio).
// É hipótese de baixa confiança: não entra no contexto da IA até alguém confirmar.
function inv_tendencia($p) {
    $t = cerebro_q("SELECT titulo, link, fonte, nicho FROM jarvis_trends WHERE id=?", [(int)($p['trend_id'] ?? 0)])[0] ?? null;
    if (!$t) return ['estado' => 'sem_dados', 'resposta' => 'O assunto saiu do radar.', 'evidencia' => 'jarvis_trends', 'amostra' => 0];
    $n = function_exists('jarvis_normalizar') ? jarvis_normalizar($t['titulo']) : mb_strtolower($t['titulo']);
    $palavras = ['site', 'agendamento', 'agenda', 'whatsapp', 'instagram', 'pequeno', 'negocio', 'empreendedor', 'loja', 'delivery', 'barbearia', 'salao', 'clinica', 'restaurante', 'inteligencia artificial', 'automacao', 'google', 'pix', 'vendas', 'marketing'];
    $achou = array_values(array_filter($palavras, fn($w) => preg_match('/\b' . preg_quote($w, '/') . '\b/u', $n)));
    $fonte = $t['fonte'] . ($t['link'] ? ' — ' . mb_substr($t['link'], 0, 200) : '');
    if (!$achou) return ['estado' => 'respondida', 'resposta' => 'Sem relação direta com o que o GDS vende: "' . mb_strimwidth($t['titulo'], 0, 120, '…') . '".', 'evidencia' => "Radar do Jarvis ($fonte)", 'amostra' => 1, 'confianca' => 30, 'conclusao' => 'hipotese', 'conhecimento' => false];
    return ['estado' => 'respondida', 'resposta' => 'Possível relação com o GDS (' . implode(', ', $achou) . '): "' . mb_strimwidth($t['titulo'], 0, 160, '…') . '". Precisa de leitura humana antes de virar estratégia.',
        'evidencia' => "Radar do Jarvis ($fonte); palavras do negócio encontradas no título", 'amostra' => 1, 'confianca' => 35, 'conclusao' => 'hipotese', 'conhecimento' => false, 'categoria' => 'geral']; // notícia é pista para leitura, não conhecimento do negócio
}

// Números da aba Investigações
function cerebro_aprendizado_resumo() {
    $r = cerebro_q("SELECT COUNT(*) FILTER (WHERE criada_em >= CURRENT_DATE)::int hoje, COUNT(*) FILTER (WHERE estado='aberta')::int abertas,
            COUNT(*) FILTER (WHERE estado='respondida' AND respondida_em >= CURRENT_DATE)::int respondidas_hoje, COUNT(*) FILTER (WHERE estado='sem_dados' AND respondida_em >= CURRENT_DATE)::int sem_dados_hoje,
            COUNT(*) FILTER (WHERE estado='respondida')::int respondidas, COUNT(*) FILTER (WHERE estado='falhou')::int falharam FROM cerebro_perguntas")[0] ?? [];
    $k = cerebro_q("SELECT COUNT(*) FILTER (WHERE status='ativo')::int ativos, COUNT(*) FILTER (WHERE status='ativo' AND tipo IN ('fato','conclusao'))::int validados,
            COUNT(*) FILTER (WHERE status='ativo' AND tipo='hipotese')::int hipoteses, COUNT(*) FILTER (WHERE status='revisar')::int revisar FROM cerebro_conhecimento WHERE chave LIKE 'inv:%'")[0] ?? [];
    return $r + $k;
}
