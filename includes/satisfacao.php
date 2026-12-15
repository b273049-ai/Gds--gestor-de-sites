<?php
// ============================================================
// PESQUISA DE SATISFAÇÃO DOS CLIENTES DO GDS (Missão Mestra, 2026-12-15) — migração 68
// "De 0 a 10, quanto você recomendaria o GDS?" + comentário opcional, pelo link /site/satisfacao.php?t=CÓDIGO.
// DESLIGADA por padrão (sat_ligada = '0'): enquanto o admin não ligar em Admin → Relatórios, nenhum convite sai.
// Com ela ligada, o cron convida no máximo SAT_LOTE empresas por volta, cada uma no máximo a cada SAT_INTERVALO_DIAS,
// só empresas ativas há SAT_CARENCIA_DIAS ou mais. Nota 0–6 = detrator (sinal de risco de cancelamento).
// ============================================================
const SAT_INTERVALO_DIAS = 90;
const SAT_CARENCIA_DIAS = 30;
const SAT_LOTE = 3;

function sat_pronto() {
    global $pdo;
    try { return (bool)$pdo->query("SELECT to_regclass('public.satisfacao_respostas') IS NOT NULL")->fetchColumn(); } catch (Throwable $e) { return false; }
}
function sat_ligada() { return get_config('sat_ligada', '0') === '1'; }
function sat_token_valido($t) { return is_string($t) && preg_match('/^[a-f0-9]{24,40}$/', $t) === 1; }

// Liga/desliga: só pelo admin, com registro de quem e quando (cerebro_mudancas, risco médio)
function sat_definir($ligar, $quem) {
    $antes = get_config('sat_ligada', '0');
    $novo = $ligar ? '1' : '0';
    if ($antes === $novo) return false;
    set_config('sat_ligada', $novo);
    if (is_file(__DIR__ . '/cerebro.php')) {
        require_once __DIR__ . '/cerebro.php';
        $id = cerebro_mudanca('config_satisfacao', ($ligar ? 'Pesquisa de satisfação LIGADA' : 'Pesquisa de satisfação desligada') . ' por ' . mb_substr((string)$quem, 0, 60),
            ['sat_ligada' => $antes], ['sat_ligada' => $novo], 'aplicada', 'admin', 'medio');
        if ($id) { global $pdo; try { $pdo->prepare("UPDATE cerebro_mudancas SET decidido_em=NOW(), decidido_por=?, resultado='Aplicado' WHERE id=?")->execute([mb_substr((string)$quem, 0, 80), $id]); } catch (Throwable $e) {} }
    }
    return true;
}

// Cria o convite (não envia). Devolve o código ou null.
function sat_convite_criar($empresaId) {
    global $pdo;
    $t = bin2hex(random_bytes(12));
    try {
        $pdo->prepare("INSERT INTO satisfacao_respostas (empresa_id, token) VALUES (?, ?)")->execute([(int)$empresaId, $t]);
        return $t;
    } catch (Throwable $e) { error_log('GDS satisfação convite: ' . mb_substr($e->getMessage(), 0, 150)); return null; }
}

// Busca o convite pelo código (sem dados de outras empresas)
function sat_convite($t) {
    if (!sat_token_valido($t)) return null;
    global $pdo;
    $st = $pdo->prepare("SELECT s.id, s.empresa_id, s.nota, s.respondido_em, e.nome FROM satisfacao_respostas s JOIN empresas e ON e.id = s.empresa_id WHERE s.token=?");
    $st->execute([$t]);
    return $st->fetch() ?: null;
}

// Grava a resposta UMA vez (condicional). Devolve ['ok'] ou ['ok'=>false,'erro'].
function sat_responder($t, $nota, $comentario) {
    global $pdo;
    $c = sat_convite($t);
    if (!$c) return ['ok' => false, 'erro' => 'Link inválido.'];
    if (!is_numeric($nota) || (int)$nota != $nota || (int)$nota < 0 || (int)$nota > 10) return ['ok' => false, 'erro' => 'Escolha uma nota de 0 a 10.'];
    $comentario = mb_substr(trim(preg_replace('/\s+/', ' ', (string)$comentario)), 0, 500);
    $up = $pdo->prepare("UPDATE satisfacao_respostas SET nota=?, comentario=?, respondido_em=NOW() WHERE id=? AND respondido_em IS NULL");
    $up->execute([(int)$nota, $comentario !== '' ? $comentario : null, (int)$c['id']]);
    if ($up->rowCount() !== 1) return ['ok' => false, 'erro' => 'Esta pesquisa já foi respondida. Obrigado!'];
    if ((int)$nota <= 6) {
        if (!function_exists('prosp_alertar') && is_file(__DIR__ . '/prospeccao.php')) require_once __DIR__ . '/prospeccao.php';
        if (function_exists('prosp_alertar')) prosp_alertar("😟 {$c['nome']} deu nota " . (int)$nota . " ao GDS na pesquisa de satisfação. Vale ligar para entender (risco de cancelamento).");
    }
    return ['ok' => true];
}

// Resumo: respostas dos últimos 180 dias. null = dados insuficientes (menos de 3 respostas).
function sat_resumo() {
    global $pdo;
    if (!sat_pronto()) return null;
    $r = $pdo->query("SELECT COUNT(*) FILTER (WHERE respondido_em IS NOT NULL) resp, COUNT(*) conv,
        COUNT(*) FILTER (WHERE nota >= 9) prom, COUNT(*) FILTER (WHERE nota <= 6) detr, AVG(nota) media
        FROM satisfacao_respostas WHERE enviado_em > NOW() - INTERVAL '180 days'")->fetch();
    $resp = (int)$r['resp'];
    return ['convites' => (int)$r['conv'], 'respostas' => $resp, 'suficiente' => $resp >= 3,
            'nps' => $resp ? (int)round(100 * ((int)$r['prom'] - (int)$r['detr']) / $resp) : null,
            'media' => $resp ? round((float)$r['media'], 1) : null, 'detratores' => (int)$r['detr']];
}

// Empresas com nota baixa recente (sinal de churn para a Inteligência)
function sat_detratores_recentes() {
    global $pdo;
    if (!sat_pronto()) return [];
    return $pdo->query("SELECT DISTINCT ON (s.empresa_id) s.empresa_id, e.nome, s.nota, s.respondido_em FROM satisfacao_respostas s JOIN empresas e ON e.id = s.empresa_id
        WHERE s.nota <= 6 AND s.respondido_em > NOW() - INTERVAL '90 days' AND e.status IN ('ativo','pendente') ORDER BY s.empresa_id, s.respondido_em DESC")->fetchAll();
}

// Rotina do cron: só faz algo com a pesquisa LIGADA
function sat_rotina() {
    if (!sat_ligada() || !sat_pronto()) return ['satisfacao' => 'desligada'];
    global $pdo;
    require_once __DIR__ . '/whatsapp.php';
    require_once __DIR__ . '/mp_assinaturas.php';
    $st = $pdo->query("SELECT e.id, e.nome, e.whatsapp FROM empresas e
        WHERE e.status='ativo' AND COALESCE(e.whatsapp,'') <> '' AND e.criado_em < NOW() - INTERVAL '" . SAT_CARENCIA_DIAS . " days'
          AND NOT EXISTS (SELECT 1 FROM satisfacao_respostas s WHERE s.empresa_id = e.id AND s.enviado_em > NOW() - INTERVAL '" . SAT_INTERVALO_DIAS . " days')
        ORDER BY e.id LIMIT " . SAT_LOTE);
    $n = 0;
    foreach ($st->fetchAll() as $e) {
        $t = sat_convite_criar((int)$e['id']);
        if (!$t) continue;
        $link = mp_url_base() . '/site/satisfacao.php?t=' . $t;
        $txt = "Olá! Aqui é do GDS. Leva 10 segundos: de 0 a 10, quanto você recomendaria o GDS para outro negócio? Responda aqui: $link\nSua resposta nos ajuda a melhorar o site da {$e['nome']}.";
        if (wa_enfileirar(['id' => null, 'wa_modo' => 'plataforma', 'nome' => 'GDS'], $e['whatsapp'], $txt, 'satisfacao', 'empresa', 'satisfacao', (int)$e['id'])) $n++;
    }
    return ['satisfacao' => "$n convite(s)"];
}
