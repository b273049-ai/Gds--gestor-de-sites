<?php
// ============================================================
// ÁREA DO VENDEDOR — Proposta comercial pronta para imprimir, salvar em PDF
// ou mandar no WhatsApp. Valor de criação nunca abaixo da taxa mínima e plano
// só dos que o vendedor pode oferecer (validados aqui, no servidor).
// ?id=LEAD só abre lead do próprio vendedor (vend_lead).
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/vendedor_kit.php';
exigir_login('vendedor');
gds_garantir_schema();

$vid = vend_id();
$pronto = vend_pronto();
$p = $pronto && isset($_GET['id']) ? vend_lead($vid, (int)$_GET['id']) : null;
if (!$p) { flash('erro', 'Escolha um dos seus leads para montar a proposta.'); header('Location: leads.php'); exit; }

$cfg = vend_config();
$planos = vend_planos();
$valor = isset($_GET['valor']) ? valor_decimal($_GET['valor']) : $cfg['taxa_minima'];
$valor = max($cfg['taxa_minima'], min(100000, (float)$valor));
$plano = null;
foreach ($planos as $pl) if ((int)$pl['id'] === (int)($_GET['plano'] ?? 0)) $plano = $pl;
if (!$plano && $planos) $plano = $planos[0];
$modo = vk_modo($p);
$itens = array_slice(vk_argumentos($modo), 0, 6);
$marca = get_config('mkt_marca', '') ?: 'GDS Sites';
$previa = prosp_link_previa($p);
$eu = vend_usuario($vid);
$planoTxt = $plano ? vend_plano_nome($plano['nome']) . ': ' . vend_dinheiro($plano['valor']) . ($plano['ciclo'] === 'anual' ? ' por ano' : ' por mês') : 'Mensalidade a partir de ' . vend_dinheiro($cfg['plano_minimo']) . ' por mês';

$texto = "Proposta — site do {$p['nome']}\n\n"
    . "O que vocês recebem:\n" . implode("\n", array_map(fn($a) => '• ' . $a[0], $itens)) . "\n\n"
    . 'Criação do site (uma vez): ' . vend_dinheiro($valor) . "\n" . $planoTxt . "\n\n"
    . "Prévia: $previa\n\n" . trim(($eu['nome'] ?? '') . ' · ' . $marca);
$wa = vend_link_whatsapp($p, $texto);
?>
<!DOCTYPE html>
<html lang="pt-br">
<head><?= painel_head('Proposta · ' . $p['nome']) ?>
<style>
.pp-controles { display: flex; gap: 12px; flex-wrap: wrap; align-items: end; margin-bottom: 18px; }
.pp-controles label { display: grid; gap: 6px; font-size: 13px; color: var(--text-dim); } .pp-controles input, .pp-controles select { min-height: 44px; }
.pp-controles .btn { min-height: 44px; }
.pp-folha { background: #fff; color: #0f172a; border-radius: 16px; padding: clamp(20px, 5vw, 48px); max-width: 820px; box-shadow: 0 10px 40px rgba(0,0,0,.12); border: 1px solid #e2e8f0; }
.pp-cab { display: flex; justify-content: space-between; gap: 16px; flex-wrap: wrap; border-bottom: 2px solid #0f172a; padding-bottom: 14px; margin-bottom: 22px; }
.pp-cab strong { font-size: 20px; letter-spacing: -.01em; } .pp-cab span { color: #475569; font-size: 14px; }
.pp-folha h1 { font-size: clamp(24px, 4vw, 34px); letter-spacing: -.02em; margin: 0 0 6px; color: #0f172a; }
.pp-folha h2 { font-size: 17px; margin: 26px 0 10px; color: #0f172a; }
.pp-folha p { color: #334155; line-height: 1.6; margin: 0 0 8px; }
.pp-itens { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 240px), 1fr)); gap: 10px; list-style: none; padding: 0; margin: 0; }
.pp-itens li { border: 1px solid #e2e8f0; border-radius: 12px; padding: 12px 14px; font-size: 14px; color: #334155; line-height: 1.5; } .pp-itens b { display: block; color: #0f172a; margin-bottom: 2px; }
.pp-valores { width: 100%; border-collapse: collapse; font-size: 15px; background: transparent; } .pp-valores tr, .pp-valores tr:hover td { background: transparent !important; } .pp-valores td { background: transparent !important; } .pp-valores td { padding: 12px 0; border-bottom: 1px solid #e2e8f0; color: #0f172a; } .pp-valores td:last-child { text-align: right; font-weight: 700; white-space: nowrap; }
.pp-previa { word-break: break-all; color: #1d4ed8; }
.pp-rodape { margin-top: 28px; padding-top: 14px; border-top: 1px solid #e2e8f0; font-size: 14px; color: #475569; }
@media print {
  .sidebar, .sidebar-toggle, .sidebar-overlay, .pp-nao-imprime, .page-header, .alerta, .flash { display: none !important; }
  body, .content, .layout { background: #fff !important; padding: 0 !important; margin: 0 !important; display: block !important; }
  .pp-folha { box-shadow: none; border: 0; max-width: none; padding: 0; }
}
</style>
</head>
<body>
<div class="layout">
<?php include '_sidebar.php'; ?>
<main class="content">
    <div class="page-header pp-nao-imprime">
        <div><h1>Proposta</h1><p class="subtitulo">Ajuste o valor e o plano; depois imprima, salve em PDF ou mande no WhatsApp.</p></div>
    </div>
    <?= flash_render() ?>
    <form method="get" class="pp-controles pp-nao-imprime">
        <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
        <label>Criação (mínimo <?= e(vend_dinheiro($cfg['taxa_minima'])) ?>)<input type="number" name="valor" min="<?= e((string)$cfg['taxa_minima']) ?>" step="50" value="<?= e(number_format($valor, 2, '.', '')) ?>" inputmode="decimal"></label>
        <?php if ($planos): ?><label>Plano<select name="plano"><?php foreach ($planos as $pl): ?><option value="<?= (int)$pl['id'] ?>"<?= $plano && (int)$plano['id'] === (int)$pl['id'] ? ' selected' : '' ?>><?= e(vend_plano_nome($pl['nome']) . ' — ' . vend_dinheiro($pl['valor'])) ?></option><?php endforeach; ?></select></label><?php endif; ?>
        <button class="btn btn-ghost">Atualizar</button>
        <button type="button" class="btn" onclick="window.print()">Imprimir / PDF</button>
        <button type="button" class="btn btn-ghost" id="ppCopiar" data-texto="<?= e($texto) ?>">Copiar texto</button>
        <?php if ($wa): ?><a class="btn btn-ghost" href="<?= e($wa) ?>" target="_blank" rel="noopener">Mandar no WhatsApp</a><?php endif; ?>
        <a class="btn btn-ghost" href="apresentar.php?id=<?= (int)$p['id'] ?>">Apresentar</a>
        <span id="ppAviso" class="muted" role="status" aria-live="polite"></span>
    </form>

    <article class="pp-folha" aria-label="Proposta">
        <div class="pp-cab"><strong><?= e($marca) ?></strong><span><?= e(date('d/m/Y')) ?></span></div>
        <h1>Proposta: site do <?= e($p['nome']) ?></h1>
        <p><?= e(trim(($p['categoria'] ?? '') . (($p['bairro'] ?? '') || ($p['cidade'] ?? '') ? ' · ' . trim(($p['bairro'] ?? '') . ' ' . ($p['cidade'] ?? '')) : ''), ' ·')) ?></p>

        <h2>O que vocês recebem</h2>
        <ul class="pp-itens"><?php foreach ($itens as $a): ?><li><b><?= e($a[0]) ?></b><?= e($a[1]) ?></li><?php endforeach; ?></ul>

        <h2>Investimento</h2>
        <table class="pp-valores">
            <tr><td>Criação do site (pagamento único)</td><td><?= e(vend_dinheiro($valor)) ?></td></tr>
            <tr><td><?= e($plano ? vend_plano_nome($plano['nome']) : 'Mensalidade') ?> — mantém o site no ar, o sistema e as atualizações</td><td><?= e($plano ? vend_dinheiro($plano['valor']) . ($plano['ciclo'] === 'anual' ? '/ano' : '/mês') : 'a partir de ' . vend_dinheiro($cfg['plano_minimo']) . '/mês') ?></td></tr>
        </table>

        <h2>Como funciona</h2>
        <p>1. Vocês aprovam a prévia. 2. Ajustamos com as fotos, os serviços e as informações de vocês. 3. O site entra no ar. 4. Vocês acompanham tudo pelo painel, no celular.</p>

        <h2>Prévia do site</h2>
        <p class="pp-previa"><?= e($previa) ?></p>

        <div class="pp-rodape"><?= e($eu['nome'] ?? '') ?><?= !empty($eu['telefone']) ? ' · ' . e($eu['telefone']) : '' ?><?= !empty($eu['email']) ? ' · ' . e($eu['email']) : '' ?></div>
    </article>
</main>
</div>
<script>
(function () {
  var b = document.getElementById('ppCopiar'), av = document.getElementById('ppAviso');
  b.addEventListener('click', function () {
    var t = b.getAttribute('data-texto');
    if (navigator.clipboard) navigator.clipboard.writeText(t).then(function () { av.textContent = 'Texto copiado.'; }, function () { av.textContent = 'Não consegui copiar.'; });
  });
})();
</script>
</body>
</html>
