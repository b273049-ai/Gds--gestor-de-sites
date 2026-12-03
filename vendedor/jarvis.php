<?php
// ============================================================
// ÁREA DO VENDEDOR — Jarvis (conversa por voz, igual ao do dono, mas só com os dados do vendedor).
// Regras em includes/jarvis_vendedor.php. Sem IA; histórico na sessão do vendedor.
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/jarvis_vendedor.php';
exigir_login('vendedor');
gds_garantir_schema();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['acao'])) {
    $limpar = function ($r) {
        foreach ($r['cartoes'] ?? [] as $k => $c) foreach ($c['itens'] ?? [] as $j => $i) $r['cartoes'][$k]['itens'][$j]['link'] = jarvis_link_seguro($i['link'] ?? '');
        if (isset($r['abrir'])) $r['abrir'] = jarvis_link_seguro($r['abrir']);
        return $r;
    };
    try {
        switch ($_POST['acao']) {
            case 'falar':
                responder_json($limpar(jvend_responder((string)($_POST['texto'] ?? ''), ($_POST['voz'] ?? '') === '1')));
            case 'briefing':
                responder_json($limpar(jvend_briefing()));
            case 'limpar_conversa':
                unset($_SESSION['jv_hist'], $_SESSION['jv_jarvis_seguir']);
                flash('sucesso', 'Conversa apagada.');
                header('Location: jarvis.php', true, 303); exit;
            default:
                responder_json(['ok' => false, 'erro' => 'Ação desconhecida.'], 400);
        }
    } catch (Throwable $e) {
        error_log('GDS Jarvis vendedor: ' . $e->getMessage());
        responder_json(['ok' => false, 'erro' => 'Não consegui responder agora. Tente de novo.'], 500);
    }
}

$p = jarvis_perfil();
$n = vend_numeros(vend_id());
$hud = [
    ['Comissão', vend_dinheiro($n['comissao_mes']), 'este mês'], ['A receber', vend_dinheiro($n['a_receber']), 'liberada'],
    ['Chamar hoje', $n['chamar_hoje'], 'lead(s)'], ['Negociando', $n['negociando'], 'cliente(s)'],
    ['Vendas', $n['vendas_mes'], 'no mês'], ['Taxa mínima', vend_dinheiro($n['taxa_minima']), 'criação'],
];
$jvzChips = ['Como estou?', 'Quem eu chamo hoje?', 'Quanto já ganhei?', 'Quanto ganho se fechar 10 sites?', 'Tabela de preços', 'O cliente achou caro', 'Ajuda'];
$jvzStatus = 'Copiloto de vendas · sem custo';
$cfgJs = ['nome' => $p['nome'], 'tratamento' => $p['tratamento'], 'voz' => (bool)$p['voz'], 'voz_sempre' => false, 'velocidade' => (float)$p['velocidade'], 'tom' => (float)($p['tom'] ?? 0.92)];
$hist = array_map(fn($m) => ['papel' => $m['papel'], 'texto' => (string)$m['texto'], 'fonte' => (string)($m['fonte'] ?? ''),
    'cartoes' => array_map(fn($c) => ['titulo' => (string)($c['titulo'] ?? ''), 'itens' => array_map(fn($i) => ['texto' => (string)($i['texto'] ?? ''), 'link' => jarvis_link_seguro($i['link'] ?? '')], (array)($c['itens'] ?? []))], (array)($m['cartoes'] ?? []))],
    jvend_hist());
?>
<!DOCTYPE html>
<html lang="pt-br">
<head><?= painel_head($p['nome'] . ' · Área do vendedor') ?>
<link rel="stylesheet" href="/assets/css/jarvis-voz.css?v=6">
<style>@media (max-width: 999px) { .page-header .subtitulo { display: none; } .page-header { margin-bottom: 10px; } }</style>
</head>
<body>
<div class="layout">
<?php include '_sidebar.php'; ?>
<main class="content">
    <div class="page-header"><div><h1><?= e($p['nome']) ?></h1><p class="subtitulo">Seu copiloto de vendas: quem chamar, quanto você ganha e como responder o cliente. Fale ou escreva.</p></div></div>
    <?= flash_render() ?>
    <?php include __DIR__ . '/../includes/jarvis_palco.php'; ?>
</main>
</div>
<script type="application/json" id="jvCfg"><?= json_encode($cfgJs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script type="application/json" id="jvHist"><?= json_encode($hist, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="/assets/js/jarvis-voz.js?v=3"></script>
</body>
</html>
