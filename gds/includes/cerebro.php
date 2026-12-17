<?php
// ============================================================
// CÉREBRO DO GDS (migração 59)
// Liga as ilhas de inteligência numa memória única e aprende pelo que dá DINHEIRO:
//   • eventos: gravados por gatilhos no banco (cerebro_eventos) — qualquer caminho do código conta;
//   • custo de IA: cada chamada de chamar_ia() é medida por recurso (ia_uso), com teto mensal opcional;
//   • textos versionados: cada texto diferente vira uma versão (cerebro_prompts) e cada lead guarda qual recebeu;
//   • aprendizado pela venda: funil por segmento, horário, dia e versão com respondeu → fechou → receita;
//   • objeções por ramo, mudanças registradas com desfazer e perguntas ao dono ("percebi X; posso fazer Y?").
// Limites: dinheiro, preço, mensagens em massa e dados de clientes só com o OK do dono. Entre empresas, só números
// agregados de 5 ou mais empresas. Nada aqui pode derrubar a página: toda falha de banco vira "sem dado".
// ============================================================

const CEREBRO_MIN_EMPRESAS = 5;          // agregado entre empresas só aparece com pelo menos 5 empresas no grupo
const CEREBRO_AB_MIN_ENVIOS = 30;        // amostra mínima por versão antes de decidir
const CEREBRO_AB_MIN_DIAS = 14;          // e tempo mínimo de teste

function cerebro_pronto() {
    static $ok = null;
    if ($ok !== null) return $ok;
    global $pdo;
    try { $ok = (bool)$pdo->query("SELECT to_regclass('public.cerebro_eventos') IS NOT NULL AND to_regclass('public.ia_uso') IS NOT NULL")->fetchColumn(); }
    catch (Throwable $e) { $ok = false; }
    return $ok;
}

function cerebro_q($sql, $args = []) {
    global $pdo;
    try { $st = $pdo->prepare($sql); $st->execute($args); return $st->fetchAll(); } catch (Throwable $e) { return []; }
}

// Evento que não passa por tabela com gatilho (ex.: teto de IA atingido). Só tipos e IDs: nada de dado pessoal.
function cerebro_registrar($tipo, $dados = []) {
    if (!cerebro_pronto()) return;
    global $pdo;
    $meta = array_slice(array_filter((array)($dados['meta'] ?? []), fn($v) => is_scalar($v) || $v === null), 0, 12, true);
    try {
        $pdo->prepare("INSERT INTO cerebro_eventos (tipo, ator, empresa_id, prospect_id, vendedor_id, segmento_slug, valor, meta) VALUES (?,?,?,?,?,?,?,?)")
            ->execute([mb_substr($tipo, 0, 30), in_array($dados['ator'] ?? '', ['dono', 'vendedor', 'empresa', 'visitante', 'sistema'], true) ? $dados['ator'] : 'sistema',
                isset($dados['empresa_id']) ? (int)$dados['empresa_id'] : null, isset($dados['prospect_id']) ? (int)$dados['prospect_id'] : null,
                isset($dados['vendedor_id']) ? (int)$dados['vendedor_id'] : null, isset($dados['segmento_slug']) ? mb_substr((string)$dados['segmento_slug'], 0, 80) : null,
                isset($dados['valor']) ? (float)$dados['valor'] : null, $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null]);
    } catch (Throwable $e) {}
}

// ============================================================
// CUSTO DE IA
// Tokens estimados pelo tamanho do texto (≈ 4 caracteres por token) — os provedores não devolvem a contagem
// em todas as rotas. Preço em R$ por 1 milhão de tokens, preenchido pelo dono em Admin → Cérebro (0 = grátis).
// ============================================================
function ia_recurso_chamador() {
    foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 8) as $f) {
        $arq = basename((string)($f['file'] ?? ''), '.php');
        if ($arq !== '' && !in_array($arq, ['ia_helper', 'cerebro'], true)) return mb_substr(basename(dirname((string)$f['file'])) . '/' . $arq, 0, 60);
    }
    return 'desconhecido';
}

function ia_tokens_estimados($texto) { return (int)ceil(mb_strlen((string)$texto) / 4); }

function ia_preco($provedor) {
    return [(float)str_replace(',', '.', get_config("ia_preco_{$provedor}_entrada", '0')), (float)str_replace(',', '.', get_config("ia_preco_{$provedor}_saida", '0'))];
}

function ia_uso_registrar($provedor, $recurso, $prompt, $resposta, $ok, $ms = 0) {
    if (!cerebro_pronto()) return;
    global $pdo;
    $te = is_int($prompt) ? max(0, $prompt) : ia_tokens_estimados($prompt);   // int = contagem já calculada (ex.: áudio)
    $ts = $ok ? ia_tokens_estimados($resposta) : 0;
    [$pe, $ps] = ia_preco($provedor);
    $custo = ($te * $pe + $ts * $ps) / 1000000;
    $args = [mb_substr($recurso, 0, 60), mb_substr($provedor, 0, 20), $ok ? 0 : 1, $te, $ts, $custo];
    $soma = "chamadas = ia_uso.chamadas + 1, falhas = ia_uso.falhas + EXCLUDED.falhas,
              tokens_entrada = ia_uso.tokens_entrada + EXCLUDED.tokens_entrada, tokens_saida = ia_uso.tokens_saida + EXCLUDED.tokens_saida,
              custo_estimado = ia_uso.custo_estimado + EXCLUDED.custo_estimado";
    try {
        // Com a latência (migração 61); sem a coluna ainda, grava o resto igual
        $pdo->prepare("INSERT INTO ia_uso (dia, recurso, provedor, chamadas, falhas, tokens_entrada, tokens_saida, custo_estimado, ms_total) VALUES (CURRENT_DATE, ?, ?, 1, ?, ?, ?, ?, ?)
            ON CONFLICT (dia, recurso, provedor) DO UPDATE SET $soma, ms_total = ia_uso.ms_total + EXCLUDED.ms_total")
            ->execute(array_merge($args, [max(0, (int)$ms)]));
    } catch (Throwable $e) {
        try {
            $pdo->prepare("INSERT INTO ia_uso (dia, recurso, provedor, chamadas, falhas, tokens_entrada, tokens_saida, custo_estimado) VALUES (CURRENT_DATE, ?, ?, 1, ?, ?, ?, ?)
                ON CONFLICT (dia, recurso, provedor) DO UPDATE SET $soma")->execute($args);
        } catch (Throwable $e2) {}
    }
}

function ia_custo_mes() {
    $r = cerebro_q("SELECT COALESCE(SUM(custo_estimado),0) c FROM ia_uso WHERE dia >= date_trunc('month', CURRENT_DATE)");
    return (float)($r[0]['c'] ?? 0);
}

// Teto mensal em R$ (0 = sem teto). Ao passar, as chamadas novas param e cada recurso cai no modo sem IA.
function ia_teto_estourado() {
    $teto = (float)str_replace(',', '.', get_config('ia_teto_mensal', '0'));
    if ($teto <= 0 || !cerebro_pronto()) return false;
    $gasto = ia_custo_mes();
    $mes = date('Y-m');
    if ($gasto >= $teto * 0.8 && get_config('ia_teto_avisado', '') !== $mes) {
        set_config('ia_teto_avisado', $mes);
        cerebro_registrar('ia_teto_alerta', ['meta' => ['gasto' => round($gasto, 2), 'teto' => $teto]]);
        if (function_exists('jarvis_registrar')) jarvis_registrar('cerebro', 'Custo de IA do mês chegou a ' . round(100 * $gasto / $teto) . '% do teto.', 'feito');
    }
    return $gasto >= $teto;
}

function ia_uso_resumo($dias = 30) {
    $r = cerebro_q("SELECT recurso, provedor, SUM(chamadas)::int chamadas, SUM(falhas)::int falhas, SUM(tokens_entrada + tokens_saida)::bigint tokens,
            ROUND(SUM(custo_estimado), 2) custo, (SUM(ms_total) / GREATEST(SUM(chamadas), 1))::int ms_medio FROM ia_uso WHERE dia > CURRENT_DATE - ?::int GROUP BY 1, 2 ORDER BY 5 DESC, 3 DESC LIMIT 40", [(int)$dias]);
    if ($r) return $r;
    return cerebro_q("SELECT recurso, provedor, SUM(chamadas)::int chamadas, SUM(falhas)::int falhas, SUM(tokens_entrada + tokens_saida)::bigint tokens,
            ROUND(SUM(custo_estimado), 2) custo FROM ia_uso WHERE dia > CURRENT_DATE - ?::int GROUP BY 1, 2 ORDER BY 5 DESC, 3 DESC LIMIT 40", [(int)$dias]);
}

// ============================================================
// TEXTOS VERSIONADOS
// Cada texto diferente é uma versão (achada pelo conteúdo): quando o dono edita um modelo, nasce uma versão nova
// sozinha e o aprendizado de cada uma fica separado.
// ============================================================
function cerebro_versao_de($chave, $texto, $origem = 'codigo') {
    if (!cerebro_pronto()) return null;
    global $pdo;
    $texto = trim((string)$texto);
    if ($texto === '') return null;
    static $memo = [];
    $k = $chave . '|' . md5($texto);
    if (isset($memo[$k])) return $memo[$k];
    try {
        $st = $pdo->prepare("SELECT id FROM cerebro_prompts WHERE chave=? AND md5(texto)=? ORDER BY id LIMIT 1");
        $st->execute([$chave, md5($texto)]);
        $id = $st->fetchColumn();
        if (!$id) {
            $ins = $pdo->prepare("INSERT INTO cerebro_prompts (chave, versao, texto, status, origem)
                SELECT ?, COALESCE(MAX(versao), 0) + 1, ?, 'ativo', ? FROM cerebro_prompts WHERE chave=? RETURNING id");
            $ins->execute([$chave, $texto, in_array($origem, ['codigo', 'dono', 'cerebro'], true) ? $origem : 'codigo', $chave]);
            $id = $ins->fetchColumn();
        }
        return $memo[$k] = (int)$id ?: null;
    } catch (Throwable $e) { return null; }
}

// ============================================================
// APRENDIZADO PELA VENDA (prospecção)
// Fechou = o lead virou empresa (prospects.empresa_id) ou status 'fechado'. Receita = pagamentos pagos dessa empresa.
// ============================================================
function cerebro_funil($dim, $dias = 180) {
    $expr = [
        'segmento' => "COALESCE(s.nome, NULLIF(p.categoria,''), 'Outros')",
        'hora' => "((EXTRACT(HOUR FROM p.contatado_em)::int / 2) * 2)::text",
        'dia' => "EXTRACT(ISODOW FROM p.contatado_em)::int::text",
        'variante' => "COALESCE(UPPER(p.variante), '?')",
        'versao' => "COALESCE(p.msg_versao_id::text, '?')",
        'vendedor' => "COALESCE(u.nome, 'Dono')",
        'cidade' => "COALESCE(NULLIF(p.cidade,''), '?')",
        'fonte' => "COALESCE(NULLIF(p.fonte,''), '?')",
    ][$dim] ?? null;
    if (!$expr) return [];
    return cerebro_q("SELECT $expr grupo, COUNT(*)::int enviados,
            COUNT(*) FILTER (WHERE p.respondeu_em IS NOT NULL)::int responderam,
            COUNT(*) FILTER (WHERE p.empresa_id IS NOT NULL OR p.status = 'fechado')::int fecharam,
            COALESCE(SUM(r.receita), 0)::numeric(12,2) receita
        FROM prospects p
        LEFT JOIN segmentos s ON s.slug = p.segmento_slug
        LEFT JOIN usuarios u ON u.id = p.vendedor_id
        LEFT JOIN LATERAL (SELECT SUM(pa.valor) receita FROM pagamentos_assinaturas pa WHERE pa.empresa_id = p.empresa_id AND pa.status = 'pago') r ON p.empresa_id IS NOT NULL
        WHERE p.contatado_em IS NOT NULL AND p.contatado_em > NOW() - (?::int || ' days')::interval
        GROUP BY 1 ORDER BY 4 DESC, 3 DESC, 2 DESC LIMIT 40", [(int)$dias]);
}

function cerebro_taxa($a, $b) { return $b > 0 ? $a / $b : 0.0; }

// Teste A/B da 1ª mensagem decidido pela VENDA. Devolve o veredito sem mudar nada.
// Teste z de duas proporções (com proporção combinada). |z| ≥ 1,96 ≈ 95% de confiança de que a diferença não é sorte.
function cerebro_ab_z($va, $na, $vb, $nb) {
    $na = (int)$na; $nb = (int)$nb;
    if ($na <= 0 || $nb <= 0) return 0.0;
    $pa = $va / $na; $pb = $vb / $nb; $p = ($va + $vb) / ($na + $nb);
    $se = sqrt($p * (1 - $p) * (1 / $na + 1 / $nb));
    return $se > 0 ? ($pa - $pb) / $se : 0.0;
}

function cerebro_ab_veredito() {
    $linhas = cerebro_q("SELECT p.variante v, COUNT(*)::int enviados, MIN(p.contatado_em) desde,
            COUNT(*) FILTER (WHERE p.respondeu_em IS NOT NULL)::int responderam,
            COUNT(*) FILTER (WHERE p.empresa_id IS NOT NULL OR p.status = 'fechado')::int fecharam
        FROM prospects p WHERE p.passo > 0 AND p.variante IN ('a','b') GROUP BY 1");
    $v = [];
    foreach ($linhas as $l) $v[$l['v']] = $l;
    if (count($v) < 2) return ['decisao' => null, 'motivo' => 'O teste ainda não tem as duas versões enviadas.', 'dados' => $v];
    foreach (['a', 'b'] as $x) {
        if ($v[$x]['enviados'] < CEREBRO_AB_MIN_ENVIOS) return ['decisao' => null, 'motivo' => 'Amostra pequena: cada versão precisa de ' . CEREBRO_AB_MIN_ENVIOS . ' envios.', 'dados' => $v];
    }
    $desde = min(strtotime($v['a']['desde']), strtotime($v['b']['desde']));
    if (time() - $desde < CEREBRO_AB_MIN_DIAS * 86400) return ['decisao' => null, 'motivo' => 'O teste precisa de ' . CEREBRO_AB_MIN_DIAS . ' dias.', 'dados' => $v];
    $fa = cerebro_taxa($v['a']['fecharam'], $v['a']['enviados']); $fb = cerebro_taxa($v['b']['fecharam'], $v['b']['enviados']);
    // Precisa de vendas de verdade (5+ na vencedora), 30% de vantagem E um teste de duas proporções com 95% de
    // confiança (z ≥ 1,96). A regra antiga (3 vendas) trocou a mensagem com 3 × 0 vendas: a chance de ser sorte era ~18%.
    $ganha = $fa >= $fb ? 'a' : 'b'; $perde = $ganha === 'a' ? 'b' : 'a';
    $tg = max($fa, $fb); $tp = min($fa, $fb);
    $z = cerebro_ab_z($v['a']['fecharam'], $v['a']['enviados'], $v['b']['fecharam'], $v['b']['enviados']);
    if ($v[$ganha]['fecharam'] < 5 || $tg < $tp * 1.3 || abs($z) < 1.96) return ['decisao' => null, 'motivo' => 'Ainda sem diferença confiável em vendas entre as versões (' . (int)$v['a']['fecharam'] . ' × ' . (int)$v['b']['fecharam'] . ' vendas).', 'dados' => $v, 'z' => round($z, 2)];
    return ['decisao' => $ganha, 'perdedora' => $perde, 'motivo' => 'A versão ' . strtoupper($ganha) . ' fecha ' . round(100 * $tg, 1) . '% contra ' . round(100 * $tp, 1) . '% da ' . strtoupper($perde) . '.', 'dados' => $v];
}

// ============================================================
// MUDANÇAS E PERGUNTAS
// Mudança automática só em texto sem dinheiro (a versão da 1ª mensagem). O resto vira pergunta (status 'pendente').
// ============================================================
// ---------- Classificação de risco única (Missão Mestra, 2026-12-15) ----------
// baixo   = reversível e sem efeito em cliente (escolher a versão A/B vencedora, relatório)
// medio   = afeta um cliente/lead por vez ou muda configuração reversível (mensagem individual, tarefa)
// alto    = volume ou alcance maior (subir a rampa de envios, mudança em empresa)
// critico = dinheiro, dado apagado ou credencial (baixa, estorno, preço, exclusão): nunca é automático
// Ações do Jarvis já chegam com o risco calculado por jp_risco() (jarvis_poderes.php) e ele é gravado como veio.
const GDS_RISCOS = ['baixo' => 'Risco baixo', 'medio' => 'Risco médio', 'alto' => 'Risco alto', 'critico' => 'Risco crítico'];
const GDS_RISCO_POR_TIPO = [
    'prosp_ab' => 'baixo', 'ab_vencedora' => 'baixo', 'relatorio' => 'baixo',
    'mensagem' => 'medio', 'followup' => 'medio', 'tarefa' => 'medio', 'config' => 'medio',
    'prosp_rampa' => 'alto', 'empresa' => 'alto', 'campanha' => 'alto',
    'baixa' => 'critico', 'estorno' => 'critico', 'preco' => 'critico', 'cobranca' => 'critico', 'exclusao' => 'critico', 'credencial' => 'critico',
];
function gds_risco($tipo) {
    $tipo = (string)$tipo;
    if (isset(GDS_RISCO_POR_TIPO[$tipo])) return GDS_RISCO_POR_TIPO[$tipo];
    foreach (GDS_RISCO_POR_TIPO as $k => $r) if (str_starts_with($tipo, $k)) return $r;
    return 'alto';   // desconhecido: alto (mesma regra do jp_risco do Jarvis)
}

function cerebro_mudanca($tipo, $descricao, $antes, $depois, $status = 'aplicada', $origem = 'cerebro', $risco = null) {
    if (!cerebro_pronto()) return null;
    global $pdo;
    $vals = [$origem, mb_substr($tipo, 0, 30), mb_substr($descricao, 0, 2000), json_encode($antes, JSON_UNESCAPED_UNICODE), json_encode($depois, JSON_UNESCAPED_UNICODE), $status];
    try {
        $st = $pdo->prepare("INSERT INTO cerebro_mudancas (origem, tipo, descricao, antes, depois, status, risco) VALUES (?,?,?,?,?,?,?) RETURNING id");
        $st->execute(array_merge($vals, [isset(GDS_RISCOS[$risco]) ? $risco : gds_risco($tipo)]));
        return (int)$st->fetchColumn();
    } catch (Throwable $e) {
        try {   // banco ainda sem a migração 67
            $st = $pdo->prepare("INSERT INTO cerebro_mudancas (origem, tipo, descricao, antes, depois, status) VALUES (?,?,?,?,?,?) RETURNING id");
            $st->execute($vals);
            return (int)$st->fetchColumn();
        } catch (Throwable $e2) { return null; }
    }
}

// Chaves de configuração que o cérebro pode mexer (lista fechada: nada de preço, plano, envio em massa ou dado de cliente)
// prosp_rampa_estagio: só entra por aprovação do dono (pergunta pendente) ou desfazer; nenhuma rotina aplica sozinha.
const CEREBRO_CONFIG_PERMITIDA = ['prosp_ab_vencedora', 'prosp_rampa_estagio'];

function cerebro_aplicar_config($chave, $valor) {
    if (!in_array($chave, CEREBRO_CONFIG_PERMITIDA, true)) return false;
    if ($chave === 'prosp_rampa_estagio') {
        require_once __DIR__ . '/prospeccao_piloto.php';
        if (!defined('PROSP_RAMPA') || !ctype_digit((string)$valor) || (int)$valor >= count(PROSP_RAMPA)) return false;
        set_config('prosp_rampa_em', (string)time());   // o degrau novo conta os dias a partir de agora
    }
    set_config($chave, (string)$valor);
    return true;
}

// Desfaz uma mudança aplicada (volta a configuração ao valor de antes)
function cerebro_desfazer($id) {
    global $pdo;
    $m = cerebro_q("SELECT * FROM cerebro_mudancas WHERE id=? AND status='aplicada'", [(int)$id]);
    if (!$m) return ['ok' => false, 'erro' => 'Mudança não encontrada ou já desfeita.'];
    $antes = json_decode((string)$m[0]['antes'], true) ?: [];
    foreach ($antes as $k => $v) if (!cerebro_aplicar_config($k, $v)) return ['ok' => false, 'erro' => 'Essa mudança não pode ser desfeita por aqui.'];
    $pdo->prepare("UPDATE cerebro_mudancas SET status='desfeita', desfeita_em=NOW() WHERE id=?")->execute([(int)$id]);
    if (function_exists('jarvis_registrar')) jarvis_registrar('cerebro', 'Desfeito: ' . $m[0]['descricao']);
    return ['ok' => true];
}

// Responde uma pergunta do cérebro: aprovar aplica o 'depois'; recusar só registra
// Decide uma pergunta pendente. Guarda quem decidiu, quando e o resultado; 'origem' continua sendo quem PEDIU
// (antes era sobrescrita com 'dono' e o solicitante se perdia). Só uma decisão por pergunta (UPDATE condicional).
function cerebro_responder($id, $aprovar, $quem = 'dono') {
    global $pdo;
    $m = cerebro_q("SELECT * FROM cerebro_mudancas WHERE id=? AND status='pendente'", [(int)$id]);
    if (!$m) return ['ok' => false, 'erro' => 'Pergunta não encontrada ou já respondida.'];
    $quem = mb_substr((string)$quem, 0, 80);
    $depois = json_decode((string)$m[0]['depois'], true) ?: [];
    if ($aprovar) foreach ($depois as $k => $v) if (!in_array($k, CEREBRO_CONFIG_PERMITIDA, true)) return ['ok' => false, 'erro' => 'Essa sugestão não pode ser aplicada por aqui.'];
    $status = $aprovar ? 'aplicada' : 'recusada';
    $resultado = $aprovar ? ($depois ? 'Aplicado: ' . mb_substr(json_encode($depois, JSON_UNESCAPED_UNICODE), 0, 200) : 'Ciente') : 'Recusado: nada mudou';
    try {
        $up = $pdo->prepare("UPDATE cerebro_mudancas SET status=?, decidido_em=NOW(), decidido_por=?, resultado=? WHERE id=? AND status='pendente'");
        $up->execute([$status, $quem, $resultado, (int)$id]);
    } catch (Throwable $e) {   // banco ainda sem a migração 67
        $up = $pdo->prepare("UPDATE cerebro_mudancas SET status=? WHERE id=? AND status='pendente'");
        $up->execute([$status, (int)$id]);
    }
    if ($up->rowCount() !== 1) return ['ok' => false, 'erro' => 'Essa pergunta já foi respondida.'];
    if ($aprovar) foreach ($depois as $k => $v) cerebro_aplicar_config($k, $v);
    return ['ok' => true];
}

// ============================================================
// OBJEÇÕES POR RAMO (intenção que a IA leu na resposta do lead × quem fechou depois)
// ============================================================
function cerebro_objecoes_atualizar() {
    global $pdo;
    try {
        $pdo->exec("INSERT INTO cerebro_objecoes (segmento_slug, chave, ocorrencias, conversoes, atualizado_em)
            SELECT COALESCE(e.segmento_slug, ''), e.meta->>'intencao', COUNT(DISTINCT e.prospect_id),
                   COUNT(DISTINCT e.prospect_id) FILTER (WHERE p.empresa_id IS NOT NULL OR p.status = 'fechado'), NOW()
            FROM cerebro_eventos e JOIN prospects p ON p.id = e.prospect_id
            WHERE e.tipo = 'intencao' AND e.meta->>'intencao' IN ('preco','ja_tenho','nao_preciso','sem_tempo','duvida','quem','nao_quer')
            GROUP BY 1, 2
            ON CONFLICT (segmento_slug, chave) DO UPDATE SET ocorrencias = EXCLUDED.ocorrencias, conversoes = EXCLUDED.conversoes, atualizado_em = NOW()");
        return true;
    } catch (Throwable $e) { return false; }
}

function cerebro_objecoes($limite = 20) {
    return cerebro_q("SELECT o.*, COALESCE(s.nome, NULLIF(o.segmento_slug,''), 'Todos') seg FROM cerebro_objecoes o LEFT JOIN segmentos s ON s.slug = o.segmento_slug
        WHERE o.ocorrencias > 0 ORDER BY o.ocorrencias DESC LIMIT " . (int)$limite);
}

// ============================================================
// APRENDIZADO POR RAMO ENTRE EMPRESAS (só agregados, com 5+ empresas no ramo)
// ============================================================
function cerebro_ramos($dias = 90) {
    return cerebro_q("SELECT COALESCE(s.nome, e.segmento_slug) ramo, COUNT(DISTINCT e.empresa_id)::int empresas,
            COUNT(*) FILTER (WHERE e.tipo = 'agendamento' AND e.ator = 'visitante')::int agendamentos_site,
            COUNT(*) FILTER (WHERE e.tipo = 'pedido' AND e.ator = 'visitante')::int pedidos_site,
            COUNT(*) FILTER (WHERE e.tipo = 'cancelamento')::int cancelamentos
        FROM cerebro_eventos e LEFT JOIN segmentos s ON s.slug = e.segmento_slug
        WHERE e.empresa_id IS NOT NULL AND e.segmento_slug IS NOT NULL AND e.criado_em > NOW() - (?::int || ' days')::interval
        GROUP BY 1 HAVING COUNT(DISTINCT e.empresa_id) >= " . CEREBRO_MIN_EMPRESAS . " ORDER BY 3 DESC, 4 DESC LIMIT 20", [(int)$dias]);
}

// ============================================================
// FICHA VIVA (contexto para a IA): o que se sabe do lead, sem telefone nem texto de conversa
// ============================================================
function cerebro_ficha_lead($id) {
    $p = cerebro_q("SELECT p.id, p.nome, p.categoria, p.cidade, p.bairro, p.nota, p.avaliacoes, p.status, p.passo, p.variante,
            p.previa_visitas, p.ia_intencao, p.tem_site, s.nome seg FROM prospects p LEFT JOIN segmentos s ON s.slug = p.segmento_slug WHERE p.id=?", [(int)$id]);
    if (!$p) return '';
    $p = $p[0];
    $ev = cerebro_q("SELECT tipo, criado_em, meta FROM cerebro_eventos WHERE prospect_id=? ORDER BY id DESC LIMIT 15", [(int)$id]);
    $linhas = ['Negócio: ' . $p['nome'] . ' (' . ($p['seg'] ?: $p['categoria'] ?: 'ramo não informado') . ', ' . trim($p['bairro'] . ' ' . $p['cidade']) . ')'];
    if ($p['avaliacoes']) $linhas[] = 'Google: ' . $p['nota'] . '★ com ' . (int)$p['avaliacoes'] . ' avaliações';
    $linhas[] = 'Situação: ' . ($p['status'] ?: 'novo') . ', ' . (int)$p['passo'] . ' mensagem(ns) enviada(s), prévia aberta ' . (int)$p['previa_visitas'] . ' vez(es)';
    if ($p['ia_intencao']) $linhas[] = 'Última intenção lida: ' . $p['ia_intencao'];
    if ($ev) $linhas[] = 'Linha do tempo: ' . implode(' → ', array_reverse(array_map(fn($e) => $e['tipo'] . ' (' . date('d/m', strtotime($e['criado_em'])) . ')', $ev)));
    $seg = cerebro_q("SELECT chave, ocorrencias, conversoes FROM cerebro_objecoes WHERE segmento_slug=(SELECT COALESCE(segmento_slug,'') FROM prospects WHERE id=?) ORDER BY conversoes DESC, ocorrencias DESC LIMIT 3", [(int)$id]);
    if ($seg) $linhas[] = 'Objeções comuns neste ramo: ' . implode(', ', array_map(fn($o) => $o['chave'] . ' (' . $o['ocorrencias'] . ', ' . $o['conversoes'] . ' fecharam)', $seg));
    return implode("\n", $linhas);
}

// ============================================================
// ROTINA (cron, 1 vez por dia): atualiza objeções, decide o A/B pela venda, cria perguntas e limpa o velho
// ============================================================
function cerebro_rotina($forcar = false) {
    if (!cerebro_pronto()) return ['ok' => false];
    if (!$forcar && get_config('cerebro_rotina_dia', '') === date('Y-m-d')) return ['ok' => true, 'pulou' => true];
    set_config('cerebro_rotina_dia', date('Y-m-d'));
    global $pdo;
    $feito = [];
    if (cerebro_objecoes_atualizar()) $feito[] = 'objeções';

    // A/B da 1ª mensagem pela venda: texto sem dinheiro → o cérebro aplica sozinho (com registro e desfazer)
    $ab = cerebro_ab_veredito();
    $atual = get_config('prosp_ab_vencedora', '');
    if ($ab['decisao'] && $ab['decisao'] !== $atual && get_config('prosp_ab', '1') === '1') {
        cerebro_aplicar_config('prosp_ab_vencedora', $ab['decisao']);
        cerebro_mudanca('ab_vencedora', 'A 1ª mensagem passou a usar só a versão ' . strtoupper($ab['decisao']) . '. ' . $ab['motivo'],
            ['prosp_ab_vencedora' => $atual], ['prosp_ab_vencedora' => $ab['decisao']]);
        if (function_exists('jarvis_registrar')) jarvis_registrar('cerebro', 'Aprendi: ' . $ab['motivo'] . ' Passei a usar a versão ' . strtoupper($ab['decisao']) . '.');
        $feito[] = 'A/B';
    }

    // Perguntas ao dono (uma por assunto por semana): lacunas que o cérebro enxerga
    $sem = date('o-\WW');
    $pergunta = function ($chave, $texto) use ($pdo, $sem) {
        $marca = "pergunta:$chave:$sem";
        try {
            $ja = $pdo->prepare("SELECT 1 FROM cerebro_mudancas WHERE tipo='pergunta' AND antes->>'marca' = ?"); $ja->execute([$marca]);
            if ($ja->fetchColumn()) return;
        } catch (Throwable $e) { return; }
        cerebro_mudanca('pergunta', $texto, ['marca' => $marca], [], 'pendente');
    };
    $f = cerebro_funil('segmento', 90);
    $semPreco = trim(get_config('mkt_preco', '')) === '';
    if ($semPreco) $pergunta('preco', 'Percebi que o preço não está preenchido em Prospecção → Mensagens. Quando o lead pergunta "quanto custa?", a resposta pronta fica sem valor. Quer preencher?');
    foreach ($f as $l) {
        if ($l['enviados'] >= 20 && $l['responderam'] >= 5 && $l['fecharam'] === 0) {
            $pergunta('seg_' . md5($l['grupo']), 'Percebi que ' . $l['grupo'] . ' responde (' . $l['responderam'] . ' de ' . $l['enviados'] . ') mas ninguém fechou ainda. Vale revisar a oferta para esse ramo ou parar de caçar nele?');
        }
    }
    $teto = (float)str_replace(',', '.', get_config('ia_teto_mensal', '0'));
    if ($teto <= 0 && ia_custo_mes() > 0) $pergunta('teto', 'Percebi que a IA já tem custo este mês e não há teto. Quer definir um teto mensal em Admin → Cérebro?');

    // Retenção: eventos com mais de N meses saem (padrão 18). Só a memória do cérebro; nenhum dado de cliente é apagado.
    $meses = max(6, (int)get_config('cerebro_retencao_meses', '18'));
    try { $n = $pdo->exec("DELETE FROM cerebro_eventos WHERE criado_em < NOW() - INTERVAL '$meses months'"); if ($n) $feito[] = "retenção ($n)"; } catch (Throwable $e) {}
    return ['ok' => true, 'feito' => $feito];
}

// Resumo semanal "o que aprendi" (sem IA), usado no relatório do Jarvis
function cerebro_resumo_semana() {
    if (!cerebro_pronto()) return '';
    $l = [];
    $ev = cerebro_q("SELECT tipo, COUNT(*)::int n, COALESCE(SUM(valor),0) v FROM cerebro_eventos WHERE criado_em > NOW() - INTERVAL '7 days' GROUP BY 1");
    $c = []; foreach ($ev as $e) $c[$e['tipo']] = $e;
    $n = fn($t) => (int)($c[$t]['n'] ?? 0);
    $l[] = "Semana: {$n('msg_enviada')} mensagens, {$n('respondeu')} respostas, {$n('previa_aberta')} prévias abertas, {$n('proposta_enviada')} propostas, {$n('venda')} vendas.";
    if ($n('pagamento')) $l[] = 'Entraram ' . (function_exists('intel_dinheiro') ? intel_dinheiro($c['pagamento']['v']) : 'R$ ' . number_format((float)$c['pagamento']['v'], 2, ',', '.')) . ' em ' . $n('pagamento') . ' pagamento(s).';
    $seg = array_values(array_filter(cerebro_funil('segmento', 90), fn($s) => $s['fecharam'] > 0));
    if ($seg) $l[] = 'O ramo que mais fecha: ' . $seg[0]['grupo'] . ' (' . $seg[0]['fecharam'] . ' de ' . $seg[0]['enviados'] . ').';
    $ab = cerebro_ab_veredito();
    $l[] = 'Teste da 1ª mensagem: ' . $ab['motivo'];
    $mud = cerebro_q("SELECT descricao FROM cerebro_mudancas WHERE status='aplicada' AND origem='cerebro' AND criado_em > NOW() - INTERVAL '7 days' ORDER BY id DESC LIMIT 3");
    foreach ($mud as $m) $l[] = 'Mudei sozinho: ' . $m['descricao'];
    $perg = cerebro_q("SELECT COUNT(*)::int n FROM cerebro_mudancas WHERE status='pendente'");
    if ((int)($perg[0]['n'] ?? 0) > 0) $l[] = 'Tenho ' . (int)$perg[0]['n'] . ' pergunta(s) para você em Admin → Cérebro.';
    $custo = ia_custo_mes();
    if ($custo > 0) $l[] = 'IA no mês: ' . (function_exists('intel_dinheiro') ? intel_dinheiro($custo) : 'R$ ' . number_format($custo, 2, ',', '.')) . ' (estimado).';
    return '🧠 O que aprendi' . "\n" . implode("\n", $l);
}
