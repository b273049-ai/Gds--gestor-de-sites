<?php
// ============================================================
// VENDEDORES (migração 58) — a equipe que vende sites para o dono da plataforma.
// • Cada vendedor entra com o próprio login (papel 'vendedor') e só vê os leads dele
//   (prospects.vendedor_id) e as vendas dele (vendas_vendedor).
// • Comissão: % da TAXA DE CRIAÇÃO (padrão 50%). As mensalidades ficam com a plataforma.
// • Preços que o vendedor precisa respeitar: taxa mínima de criação (padrão R$ 500)
//   e plano mínimo (padrão R$ 69,90). Validados aqui, no servidor.
// • O vendedor não vê o financeiro da plataforma: só os números dele.
// ============================================================
require_once __DIR__ . '/prospeccao.php';
require_once __DIR__ . '/comercial_pisos.php';

const VEND_STATUS_LEAD = ['novo' => 'Novo', 'contatado' => 'Chamei', 'respondeu' => 'Respondeu', 'negociando' => 'Negociando', 'fechado' => 'Fechado', 'descartado' => 'Descartado'];
const VEND_STATUS_VENDA = ['aguardando' => 'Aguardando o cliente pagar', 'pago' => 'Comissão a receber', 'comissao_paga' => 'Comissão recebida', 'cancelada' => 'Cancelada'];

function vend_config() {
    $n = fn($chave, $padrao) => ($v = (float)str_replace(',', '.', (string)get_config($chave, ''))) > 0 ? $v : $padrao;
    return [
        // Nunca abaixo dos pisos comerciais (R$ 1.000 de criação e R$ 100/mês): a configuração só pode subir
        'taxa_minima' => comercial_pisos()['criacao'],
        'plano_minimo' => comercial_pisos()['mensal'],
        'comissao_pct' => min(100, $n('vend_comissao_pct', 50.0)),
        'buscas_dia' => (int)$n('vend_buscas_dia', 15),
    ];
}

// A migração já rodou? (o código novo não pode quebrar antes dela)
function vend_pronto() {
    static $ok = null;
    if ($ok !== null) return $ok;
    global $pdo;
    try { return $ok = (bool)$pdo->query("SELECT to_regclass('public.vendas_vendedor') IS NOT NULL AND EXISTS (SELECT 1 FROM information_schema.columns WHERE table_name='prospects' AND column_name='vendedor_id')")->fetchColumn(); }
    catch (PDOException $e) { return $ok = false; }
}

// Filtro para o piloto automático e as listas do dono: lead que é de um vendedor não é chamado pela plataforma
function vend_filtro_livre($alias = '') {
    return vend_pronto() ? ' AND ' . ($alias ? $alias . '.' : '') . 'vendedor_id IS NULL' : '';
}

function vend_id() { return ($_SESSION['role'] ?? '') === 'vendedor' ? (int)$_SESSION['usuario_id'] : 0; }

function vend_usuario($id) {
    global $pdo;
    $st = $pdo->prepare("SELECT id, nome, email, telefone, comissao_pct, ativo, ultimo_login, criado_em FROM usuarios WHERE id=? AND role='vendedor'");
    $st->execute([(int)$id]);
    return $st->fetch() ?: null;
}

function vend_pct($vendedorId) {
    $u = vend_usuario($vendedorId);
    return $u && (float)$u['comissao_pct'] > 0 ? min(100, (float)$u['comissao_pct']) : vend_config()['comissao_pct'];
}

// "Básico" → "Plano Básico"; "Plano Premium" fica como está
function vend_plano_nome($nome) { $nome = trim((string)$nome); return preg_match('/^plano\b/iu', $nome) ? $nome : 'Plano ' . $nome; }

function vend_dinheiro($v) { return 'R$ ' . number_format((float)$v, 2, ',', '.'); }

// Planos que o vendedor pode oferecer (os ativos, a partir do plano mínimo)
function vend_planos() {
    global $pdo;
    $min = vend_config()['plano_minimo'];
    try {
        $st = $pdo->prepare("SELECT id, nome, valor, ciclo FROM planos WHERE ativo = true AND valor >= ? ORDER BY valor, id");
        $st->execute([$min - 0.001]);
        return $st->fetchAll();
    } catch (PDOException $e) { return []; }
}

// Lead do vendedor (sempre conferindo o dono)
function vend_lead($vendedorId, $leadId) {
    global $pdo;
    $st = $pdo->prepare("SELECT * FROM prospects WHERE id=? AND vendedor_id=?");
    $st->execute([(int)$leadId, (int)$vendedorId]);
    return $st->fetch() ?: null;
}

function vend_leads($vendedorId, $filtro = 'ativos', $limite = 200) {
    global $pdo;
    $w = ['vendedor_id = ?'];
    if ($filtro === 'ativos') $w[] = "status NOT IN ('fechado','descartado')";
    elseif ($filtro === 'hoje') $w[] = "status NOT IN ('fechado','descartado') AND (contatado_em IS NULL OR proximo_contato <= CURRENT_DATE)";
    elseif (array_key_exists($filtro, VEND_STATUS_LEAD)) $w[] = 'status = ' . $pdo->quote($filtro);
    $st = $pdo->prepare("SELECT id, nome, categoria, cidade, bairro, telefone, whatsapp, nota, avaliacoes, pontuacao, status, passo, observacoes,
            contatado_em, proximo_contato, previa_aberta_em, maps_url, token, empresa_id
        FROM prospects WHERE " . implode(' AND ', $w) . "
        ORDER BY (status='negociando') DESC, (status='respondeu') DESC, (previa_aberta_em IS NOT NULL) DESC,
            (proximo_contato IS NOT NULL AND proximo_contato <= CURRENT_DATE) DESC, pontuacao DESC, id DESC LIMIT " . (int)$limite);
    $st->execute([(int)$vendedorId]);
    return $st->fetchAll();
}

// ---------- números do vendedor (só dele; nada do financeiro da plataforma) ----------
function vend_numeros($vendedorId) {
    global $pdo;
    $vid = (int)$vendedorId; $cfg = vend_config(); $pct = vend_pct($vid);
    $z = ['vendas_mes' => 0, 'criacao_mes' => 0.0, 'comissao_mes' => 0.0, 'aguardando' => 0.0, 'aguardando_n' => 0, 'a_receber' => 0.0, 'a_receber_n' => 0,
          'recebido_total' => 0.0, 'recebido_mes' => 0.0, 'vendas_total' => 0, 'leads_ativos' => 0, 'negociando' => 0, 'respondeu' => 0, 'chamar_hoje' => 0,
          'abriram_previa' => 0, 'pct' => $pct, 'taxa_minima' => $cfg['taxa_minima'], 'plano_minimo' => $cfg['plano_minimo']];
    if (!vend_pronto() || !$vid) return $z;
    $st = $pdo->prepare("SELECT
            COUNT(*) FILTER (WHERE status<>'cancelada' AND date_trunc('month', criado_em) = date_trunc('month', NOW())) AS vendas_mes,
            COALESCE(SUM(valor_criacao) FILTER (WHERE status<>'cancelada' AND date_trunc('month', criado_em) = date_trunc('month', NOW())), 0) AS criacao_mes,
            COALESCE(SUM(comissao) FILTER (WHERE status<>'cancelada' AND date_trunc('month', criado_em) = date_trunc('month', NOW())), 0) AS comissao_mes,
            COALESCE(SUM(comissao) FILTER (WHERE status='aguardando'), 0) AS aguardando, COUNT(*) FILTER (WHERE status='aguardando') AS aguardando_n,
            COALESCE(SUM(comissao) FILTER (WHERE status='pago'), 0) AS a_receber, COUNT(*) FILTER (WHERE status='pago') AS a_receber_n,
            COALESCE(SUM(comissao) FILTER (WHERE status='comissao_paga'), 0) AS recebido_total,
            COALESCE(SUM(comissao) FILTER (WHERE status='comissao_paga' AND date_trunc('month', comissao_paga_em) = date_trunc('month', NOW())), 0) AS recebido_mes,
            COUNT(*) FILTER (WHERE status<>'cancelada') AS vendas_total
        FROM vendas_vendedor WHERE vendedor_id=?");
    $st->execute([$vid]);
    $v = $st->fetch() ?: [];
    $st = $pdo->prepare("SELECT COUNT(*) FILTER (WHERE status NOT IN ('fechado','descartado')) AS leads_ativos,
            COUNT(*) FILTER (WHERE status='negociando') AS negociando, COUNT(*) FILTER (WHERE status='respondeu') AS respondeu,
            COUNT(*) FILTER (WHERE status NOT IN ('fechado','descartado') AND (contatado_em IS NULL OR proximo_contato <= CURRENT_DATE)) AS chamar_hoje,
            COUNT(*) FILTER (WHERE status NOT IN ('fechado','descartado') AND previa_aberta_em IS NOT NULL) AS abriram_previa
        FROM prospects WHERE vendedor_id=?");
    $st->execute([$vid]);
    $l = $st->fetch() ?: [];
    foreach ($z as $k => $padrao) {
        if (isset($v[$k])) $z[$k] = is_float($padrao) ? (float)$v[$k] : (int)$v[$k];
        if (isset($l[$k])) $z[$k] = (int)$l[$k];
    }
    // Previsão simples e honesta: quem está negociando, pelo valor mínimo
    $z['previsao_comissao'] = round(($z['negociando'] + $z['respondeu'] * 0.3) * $cfg['taxa_minima'] * $pct / 100, 2);
    return $z;
}

// Quanto o vendedor ganha (para o simulador e o Jarvis)
function vend_simular($vendedorId, $sites, $valor = null) {
    $cfg = vend_config();
    $valor = max($cfg['taxa_minima'], (float)($valor ?: $cfg['taxa_minima']));
    $sites = max(0, min(1000, (int)$sites));
    $pct = vend_pct($vendedorId);
    return ['sites' => $sites, 'valor' => $valor, 'pct' => $pct, 'por_site' => round($valor * $pct / 100, 2), 'total' => round($sites * $valor * $pct / 100, 2)];
}

function vend_vendas($vendedorId, $limite = 50) {
    global $pdo;
    if (!vend_pronto()) return [];
    $st = $pdo->prepare("SELECT v.id, v.cliente_nome, v.valor_criacao, v.valor_plano, v.comissao, v.comissao_pct, v.status, v.criado_em, v.pago_em, v.comissao_paga_em,
            p.nome AS plano_nome, e.slug
        FROM vendas_vendedor v LEFT JOIN planos p ON p.id = v.plano_id LEFT JOIN empresas e ON e.id = v.empresa_id
        WHERE v.vendedor_id=? ORDER BY v.id DESC LIMIT " . (int)$limite);
    $st->execute([(int)$vendedorId]);
    return $st->fetchAll();
}

// ---------- buscar negócios sem site (cada lead novo fica com quem achou) ----------
function vend_buscas_hoje($vendedorId) {
    return (int)get_config('vend_buscas_' . (int)$vendedorId . '_' . date('Ymd'), '0');
}

function vend_buscar($vendedorId, $termo, $cidade) {
    global $pdo;
    $vid = (int)$vendedorId;
    $termo = mb_substr(trim(strip_tags((string)$termo)), 0, 60);
    $cidade = mb_substr(trim(strip_tags((string)$cidade)), 0, 80);
    if (mb_strlen($termo) < 3 || mb_strlen($cidade) < 3) return ['ok' => false, 'erro' => 'Diga o tipo de negócio e a cidade (ou bairro e cidade).'];
    $limite = vend_config()['buscas_dia'];
    $feitas = vend_buscas_hoje($vid);
    if ($feitas >= $limite) return ['ok' => false, 'erro' => "Você já fez as $limite buscas de hoje. Amanhã libera de novo — enquanto isso, chame os leads que já estão na sua lista."];
    set_config('vend_buscas_' . $vid . '_' . date('Ymd'), (string)($feitas + 1));
    $fonte = prosp_fonte_efetiva('auto');
    $r = $fonte === 'google' ? prosp_buscar_google($termo, $cidade, 1) : prosp_buscar_osm($termo, $cidade);
    if (!$r['ok']) return $r;
    prosp_salvar_lista($r['lista'], mb_substr("$termo · $cidade", 0, 200), $cidade, prosp_slug_termo($termo));
    $ids = array_values(array_filter(array_map(fn($p) => (string)$p['origem_id'], $r['lista'])));
    if (!$ids) return ['ok' => true, 'encontrados' => 0, 'novos' => 0, 'de_outros' => 0];
    $marc = implode(',', array_fill(0, count($ids), '?'));
    // Fica com o vendedor só quem ninguém chamou ainda: sem site, sem dono, sem contato, não é cliente nem pediu para parar
    $up = $pdo->prepare("UPDATE prospects SET vendedor_id=?, vendedor_em=NOW(), atualizado_em=NOW()
        WHERE origem_id IN ($marc) AND vendedor_id IS NULL AND status='novo' AND NOT tem_site AND empresa_id IS NULL
          AND contatado_em IS NULL AND COALESCE(passo,0)=0 AND optout_em IS NULL AND COALESCE(whatsapp, telefone, '') <> ''");
    $up->execute(array_merge([$vid], $ids));
    $novos = $up->rowCount();
    $outros = $pdo->prepare("SELECT COUNT(*) FROM prospects WHERE origem_id IN ($marc) AND vendedor_id IS NOT NULL AND vendedor_id <> ?");
    $outros->execute(array_merge($ids, [$vid]));
    return ['ok' => true, 'encontrados' => count($r['lista']), 'novos' => $novos, 'de_outros' => (int)$outros->fetchColumn(),
            'fonte' => $fonte === 'google' ? 'Google Maps' : 'OpenStreetMap', 'restam' => max(0, $limite - $feitas - 1)];
}

// ---------- mensagens (com o nome do vendedor, não o do dono) ----------
function vend_mensagem($p, $passo, $nomeVendedor) {
    $nome = trim(explode(' ', trim((string)$nomeVendedor))[0]);
    $marca = get_config('mkt_marca', '') ?: 'GDS Sites';
    $modelo = $passo === 'previa' ? prosp_resposta_modelo('link') : prosp_modelo($passo === 1 && prosp_variante($p) === 'b' ? '1b' : (int)$passo);
    $modelo = strtr($modelo, ['{vendedor_txt}' => $nome !== '' ? "Aqui é $nome, da $marca.\n" : '', '{vendedor_nome}' => $nome !== '' ? $nome : 'eu']);
    return prosp_aplicar($modelo, $p);
}

function vend_link_whatsapp($p, $texto) {
    $num = preg_replace('/\D/', '', (string)($p['whatsapp'] ?: $p['telefone']));
    if ($num === '') return '';
    if (strlen($num) <= 11) $num = '55' . $num;
    return 'https://wa.me/' . $num . '?text=' . rawurlencode($texto);
}

// ---------- fechar a venda: cria o cliente (mesmo fluxo de "Virar cliente") e registra a comissão ----------
function vend_fechar($vendedorId, $leadId, $valorCriacao, $planoId, $email = '') {
    global $pdo;
    $vid = (int)$vendedorId;
    $p = vend_lead($vid, $leadId);
    if (!$p) return ['ok' => false, 'erro' => 'Lead não encontrado na sua lista.'];
    $cfg = vend_config();
    $valor = round((float)$valorCriacao, 2);
    if ($valor < $cfg['taxa_minima']) return ['ok' => false, 'erro' => 'A taxa de criação mínima é ' . vend_dinheiro($cfg['taxa_minima']) . '.'];
    if ($valor > 100000) return ['ok' => false, 'erro' => 'Confira o valor da criação.'];
    $plano = null;
    foreach (vend_planos() as $pl) if ((int)$pl['id'] === (int)$planoId) $plano = $pl;
    if (!$plano) return ['ok' => false, 'erro' => 'Escolha um plano (a partir de ' . vend_dinheiro($cfg['plano_minimo']) . ' por mês).'];
    $ja = $pdo->prepare("SELECT id FROM vendas_vendedor WHERE prospect_id=? AND status<>'cancelada'");
    $ja->execute([(int)$p['id']]);
    if ($ja->fetchColumn()) return ['ok' => false, 'erro' => 'Esta venda já foi registrada.'];

    require_once __DIR__ . '/prospeccao_cliente.php';
    $rv = prosp_virar_cliente((int)$p['id'], ['email' => (string)$email, 'plano_id' => (int)$plano['id'], 'publicar' => true]);
    if (empty($rv['ok'])) return ['ok' => false, 'erro' => (string)($rv['erro'] ?? 'Não consegui criar o cliente.')];
    $pct = vend_pct($vid);
    $pdo->prepare("INSERT INTO vendas_vendedor (vendedor_id, prospect_id, empresa_id, cliente_nome, valor_criacao, plano_id, valor_plano, comissao_pct, comissao)
        VALUES (?,?,?,?,?,?,?,?,?)")
        ->execute([$vid, (int)$p['id'], (int)$rv['empresa_id'], mb_substr((string)$p['nome'], 0, 200), $valor, (int)$plano['id'], (float)$plano['valor'], $pct, round($valor * $pct / 100, 2)]);
    $u = vend_usuario($vid);
    if (function_exists('prosp_alertar')) {
        try { prosp_alertar('💼 Venda nova de ' . ($u['nome'] ?? 'vendedor') . ': ' . $p['nome'] . ' · criação ' . vend_dinheiro($valor) . ' + plano ' . $plano['nome'] . ' (' . vend_dinheiro($plano['valor']) . '/mês). Confirme o pagamento em Admin → Vendedores.'); } catch (Throwable $e) {}
    }
    return $rv + ['comissao' => round($valor * $pct / 100, 2), 'valor_criacao' => $valor, 'plano' => $plano['nome'], 'valor_plano' => (float)$plano['valor']];
}
