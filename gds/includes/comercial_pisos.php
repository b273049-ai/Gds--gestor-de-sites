<?php
// ============================================================
// PISOS COMERCIAIS — fonte única dos preços mínimos de venda (missão definitiva, fase C, 2026-12-15)
// Decisão do dono: para NOVOS clientes, criação de site ≥ R$ 1.000 e mensalidade ≥ R$ 100.
// • Os pisos ficam aqui no código: configuração, Jarvis ou vendedor podem SUBIR, nunca baixar.
// • Abaixo do piso só com exceção autorizada pelo admin (tabela comercial_excecoes_preco, migração 64),
//   com autor, data, valor anterior, valor novo e motivo. A exceção vale para um lead e expira em 30 dias.
// • Contratos já existentes (empresas com plano de R$ 99,90 etc.) não passam por aqui: nada é reajustado.
// Toda validação é no servidor; a tela só mostra o aviso.
// ============================================================

const GDS_PISO_CRIACAO = 1000.00;
const GDS_PISO_MENSAL = 100.00;

function comercial_num($v) {
    if ($v === null || $v === '') return null;
    if (is_int($v) || is_float($v)) return (float)$v;
    $s = preg_replace('/[^\d,.\-]/', '', (string)$v);
    if (str_contains($s, ',')) $s = str_replace(',', '.', str_replace('.', '', $s)); // 1.000,00 → 1000.00
    elseif (preg_match('/^-?\d{1,3}(\.\d{3})+$/', $s)) $s = str_replace('.', '', $s);  // 1.000 → 1000
    return is_numeric($s) ? (float)$s : null;
}

// Pisos em vigor: os do código, ou maiores se o admin configurou mais alto (vend_taxa_minima / vend_plano_minimo / jarvis_preco_minimo)
function comercial_pisos() {
    $cfg = fn($k) => (float)(comercial_num(function_exists('get_config') ? get_config($k, '') : '') ?? 0);
    return [
        'criacao' => max(GDS_PISO_CRIACAO, $cfg('vend_taxa_minima')),
        'mensal' => max(GDS_PISO_MENSAL, $cfg('vend_plano_minimo'), $cfg('jarvis_preco_minimo')),
    ];
}

// Valor mensal equivalente de um plano (o anual conta por mês)
function comercial_mensal_do_plano($valor, $ciclo = 'mensal') {
    return $ciclo === 'anual' ? round((float)$valor / 12, 2) : (float)$valor;
}

// Exceção autorizada e válida para este lead/tipo/valor? Devolve a linha ou null.
function comercial_excecao_valida($tipo, $valor, $prospectId) {
    global $pdo;
    if (!$prospectId) return null;
    try {
        $st = $pdo->prepare("SELECT * FROM comercial_excecoes_preco WHERE tipo=? AND prospect_id=? AND valor_novo <= ? + 0.001 AND valor_novo >= ? - 0.001
            AND revogada_em IS NULL AND expira_em > NOW() ORDER BY id DESC LIMIT 1");
        $st->execute([$tipo, (int)$prospectId, (float)$valor, (float)$valor]);
        return $st->fetch() ?: null;
    } catch (Throwable $e) { return null; } // tabela ainda não criada: sem exceção (falha segura)
}

// Confere um preço de NOVA venda. tipo: 'criacao' | 'mensal'. Devolve ['ok'=>bool, 'piso'=>float, 'erro'=>string, 'excecao'=>id|null]
function comercial_validar_preco($tipo, $valor, $prospectId = null) {
    $pisos = comercial_pisos();
    if (!isset($pisos[$tipo])) return ['ok' => false, 'piso' => 0, 'erro' => 'Tipo de preço inválido.', 'excecao' => null];
    $piso = $pisos[$tipo];
    $v = comercial_num($valor);
    if ($v === null || $v < 0) return ['ok' => false, 'piso' => $piso, 'erro' => 'Valor inválido.', 'excecao' => null];
    if ($v + 0.001 >= $piso) return ['ok' => true, 'piso' => $piso, 'erro' => '', 'excecao' => null];
    $ex = comercial_excecao_valida($tipo, $v, $prospectId);
    if ($ex) return ['ok' => true, 'piso' => $piso, 'erro' => '', 'excecao' => (int)$ex['id']];
    $nome = $tipo === 'criacao' ? 'A criação do site' : 'A mensalidade';
    return ['ok' => false, 'piso' => $piso, 'excecao' => null,
        'erro' => "$nome não pode ser menor que R$ " . number_format($piso, 2, ',', '.') . ' sem uma exceção autorizada pelo administrador.'];
}

// Registra uma exceção (só admin). Exige motivo. Devolve ['ok'=>bool, 'id'=>int, 'erro'=>string]
function comercial_autorizar_excecao($tipo, $valorNovo, $prospectId, $motivo, $valorAnterior = null) {
    global $pdo;
    if (($_SESSION['role'] ?? '') !== 'admin') return ['ok' => false, 'erro' => 'Só o administrador autoriza preço abaixo do piso.'];
    $pisos = comercial_pisos();
    if (!isset($pisos[$tipo])) return ['ok' => false, 'erro' => 'Tipo de preço inválido.'];
    $v = comercial_num($valorNovo);
    $motivo = trim(mb_substr((string)$motivo, 0, 300));
    if ($v === null || $v < 0) return ['ok' => false, 'erro' => 'Valor inválido.'];
    if (mb_strlen($motivo) < 5) return ['ok' => false, 'erro' => 'Explique o motivo da exceção (pelo menos 5 letras).'];
    if (!(int)$prospectId) return ['ok' => false, 'erro' => 'A exceção precisa ser de um lead específico.'];
    $st = $pdo->prepare("INSERT INTO comercial_excecoes_preco (tipo, prospect_id, valor_piso, valor_anterior, valor_novo, motivo, autor_id) VALUES (?,?,?,?,?,?,?) RETURNING id");
    $st->execute([$tipo, (int)$prospectId, $pisos[$tipo], comercial_num($valorAnterior), $v, $motivo, (int)($_SESSION['usuario_id'] ?? 0) ?: null]);
    $id = (int)$st->fetchColumn();
    // Registro de auditoria das mudanças (mesma trilha do Cérebro: Admin → Cérebro → Mudanças)
    if (function_exists('cerebro_mudanca')) {
        try { cerebro_mudanca('excecao_preco', "Exceção de preço ($tipo) para o lead #" . (int)$prospectId . ': ' . $motivo, ['piso' => $pisos[$tipo]], ['valor' => $v, 'excecao_id' => $id], 'aplicada', 'admin'); } catch (Throwable $e) {}
    }
    return ['ok' => true, 'id' => $id, 'erro' => ''];
}

// Valores em reais escritos num texto de oferta que ficam abaixo dos pisos.
// "R$ 99,90/mês" → mensal abaixo; "criação de R$ 1.000 por R$ 500" → criação abaixo. Devolve a lista de problemas.
function comercial_texto_viola_pisos($texto) {
    $t = mb_strtolower((string)$texto);
    if (!preg_match_all('/r\$\s*([\d.]+(?:,\d{1,2})?)/u', $t, $m, PREG_OFFSET_CAPTURE)) return [];
    $pisos = comercial_pisos();
    $falaCriacao = (bool)preg_match('/cria(c|ç)(a|ã)o|implanta|taxa|entrada|setup/u', $t);
    $probs = [];
    foreach ($m[1] as [$num, $pos]) {
        $v = comercial_num($num);
        if ($v === null || $v <= 0) continue;
        $depois = substr($t, $pos + strlen($num), 22);
        $mensal = (bool)preg_match('/^\s*(\/\s*m(e|ê)s|por m(e|ê)s|ao m(e|ê)s|mensa|\/m\b)/u', $depois);
        $antes = substr($t, max(0, $pos - 24), min(24, $pos));
        if (!$mensal && preg_match('/(m(e|ê)s|mensalidade)[^\d]{0,14}$/u', $antes)) $mensal = true;
        if ($mensal && $v + 0.001 < $pisos['mensal']) $probs[] = 'mensalidade de R$ ' . $num . ' (piso R$ ' . number_format($pisos['mensal'], 2, ',', '.') . ')';
        elseif (!$mensal && $falaCriacao && $v + 0.001 < $pisos['criacao']) $probs[] = 'criação de R$ ' . $num . ' (piso R$ ' . number_format($pisos['criacao'], 0, ',', '.') . ')';
    }
    return $probs;
}
