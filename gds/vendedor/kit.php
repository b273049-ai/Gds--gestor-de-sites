<?php
// ============================================================
// ÁREA DO VENDEDOR — Kit de vendas.
// Roteiros, respostas às objeções, mensagens prontas (preenchidas com um lead
// dele), calculadora de retorno, checklist da visita e metas.
// Lead só com vend_lead() (o vendedor vê apenas os próprios).
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/vendedor_kit.php';
exigir_login('vendedor');
gds_garantir_schema();

$vid = vend_id();
$pronto = vend_pronto();
$cfg = vend_config();
$abas = ['roteiros' => 'Roteiros', 'objecoes' => 'Objeções', 'mensagens' => 'Mensagens', 'calculadora' => 'Calculadora', 'checklist' => 'Checklist', 'metas' => 'Metas'];
$aba = $_GET['aba'] ?? 'roteiros';
if (!isset($abas[$aba])) $aba = 'roteiros';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'meta') {
    vk_salvar_meta($vid, $_POST['vendas'] ?? 0, $_POST['contatos_dia'] ?? 0);
    flash('sucesso', 'Meta salva. Bora bater!');
    header('Location: kit.php?aba=metas', true, 303); exit;
}

$lead = null;
if ($pronto && isset($_GET['lead'])) $lead = vend_lead($vid, (int)$_GET['lead']);
if ($lead && empty($lead['token'])) $lead['token'] = prosp_token($lead);   // gera o link da prévia uma vez só
$meusLeads = $pronto && $aba === 'mensagens' ? vend_leads($vid, 'ativos', 100) : [];
$planos = $pronto ? vend_planos() : [];
$planoRef = $planos ? (float)$planos[0]['valor'] : $cfg['plano_minimo'];
$pct = vend_pct($vid);
?>
<!DOCTYPE html>
<html lang="pt-br">
<head><?= painel_head('Kit de vendas · Área do vendedor') ?>
<style>
.vk-abas { display: flex; gap: 6px; overflow-x: auto; margin: 0 0 18px; padding-bottom: 4px; position: relative; }
.vk-abas a { flex: 0 0 auto; min-height: 44px; display: inline-flex; align-items: center; padding: 0 16px; border-radius: 999px; border: 1px solid var(--border); color: var(--text); text-decoration: none; font-size: 14px; }
.vk-abas a[aria-current="page"] { background: var(--primary); border-color: var(--primary); color: #fff; font-weight: 600; }
.vk-grade { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 320px), 1fr)); gap: 16px; }
.vk-bloco { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 18px 20px; min-width: 0; }
.vk-bloco h2 { font-size: 17px; margin: 0 0 10px; } .vk-bloco > p { color: var(--text-dim); margin: 0 0 12px; font-size: 14px; }
.vk-passos { margin: 0; padding-left: 20px; display: grid; gap: 8px; font-size: 14px; line-height: 1.5; }
.vk-obj { border: 1px solid var(--border); border-radius: 12px; padding: 14px 16px; background: var(--surface); }
.vk-obj summary { cursor: pointer; font-weight: 600; min-height: 32px; display: flex; align-items: center; }
.vk-obj p { margin: 10px 0 0; font-size: 14px; line-height: 1.55; } .vk-obj .vk-seguir { color: var(--text-dim); }
.vk-lista { display: grid; gap: 10px; }
.vk-busca { width: 100%; min-height: 44px; margin-bottom: 14px; }
.vk-msg { border: 1px solid var(--border); border-radius: 12px; padding: 14px 16px; background: var(--surface); min-width: 0; }
.vk-msg h3 { font-size: 15px; margin: 0 0 8px; }
.vk-msg pre { white-space: pre-wrap; word-break: break-word; font: inherit; font-size: 14px; line-height: 1.5; margin: 0 0 12px; background: var(--bg); border-radius: 8px; padding: 10px 12px; }
.vk-botoes { display: flex; gap: 8px; flex-wrap: wrap; }
.vk-botoes .btn { min-height: 44px; }
.vk-campos { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr)); gap: 12px; margin-bottom: 14px; }
.vk-campos label { display: grid; gap: 6px; font-size: 13px; color: var(--text-dim); } .vk-campos input, .vk-campos select { min-height: 44px; }
.vk-res { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 160px), 1fr)); gap: 10px; }
.vk-res div { border-radius: 12px; padding: 12px 14px; border: 1px solid var(--border); }
.vk-res strong { display: block; font-size: 22px; font-variant-numeric: tabular-nums; } .vk-res span { font-size: 13px; color: var(--text-dim); }
.vk-res .ok { border-color: rgba(34,197,94,.45); background: rgba(34,197,94,.07); }
.vk-check { list-style: none; margin: 0; padding: 0; display: grid; gap: 8px; }
.vk-check label { display: flex; gap: 10px; align-items: center; min-height: 44px; padding: 6px 12px; border: 1px solid var(--border); border-radius: 10px; cursor: pointer; font-size: 14px; }
.vk-check input { width: 20px; height: 20px; flex: 0 0 auto; } .vk-check input:checked + span { text-decoration: line-through; color: var(--text-dim); }
.vk-barra { height: 12px; background: var(--bg); border-radius: 999px; overflow: hidden; border: 1px solid var(--border); margin: 8px 0; }
.vk-barra i { display: block; height: 100%; background: linear-gradient(90deg, #22c55e, #3b82f6); }
.vk-lead { display: flex; gap: 10px; align-items: end; flex-wrap: wrap; margin-bottom: 16px; }
.vk-lead label { display: grid; gap: 6px; font-size: 13px; color: var(--text-dim); flex: 1 1 240px; } .vk-lead select { min-height: 44px; }
.vk-copiado { position: fixed; left: 50%; bottom: 24px; transform: translateX(-50%); background: #111827; color: #fff; padding: 10px 16px; border-radius: 999px; font-size: 14px; opacity: 0; pointer-events: none; transition: opacity .2s; }
.vk-copiado.on { opacity: 1; }
@media (prefers-reduced-motion: reduce) { .vk-copiado { transition: none; } }
</style>
</head>
<body>
<div class="layout">
<?php include '_sidebar.php'; ?>
<main class="content">
    <div class="page-header">
        <div><h1>Kit de vendas</h1><p class="subtitulo">Tudo o que ajuda na conversa: o que falar, como responder e o que mandar.</p></div>
        <div class="vk-botoes"><a href="apresentar.php" class="btn"><?= icone('estrela') ?> Modo apresentação</a></div>
    </div>
    <?= flash_render() ?>
    <nav class="vk-abas" aria-label="Partes do kit">
        <?php foreach ($abas as $k => $r): ?><a href="kit.php?aba=<?= e($k) ?><?= $lead ? '&lead=' . (int)$lead['id'] : '' ?>"<?= $k === $aba ? ' aria-current="page"' : '' ?>><?= e($r) ?></a><?php endforeach; ?>
    </nav>

<?php if ($aba === 'roteiros'): ?>
    <div class="vk-grade">
        <?php foreach (vk_roteiros() as $r): ?>
        <section class="vk-bloco"><h2><?= e($r[0]) ?></h2><ol class="vk-passos"><?php foreach ($r[1] as $p): ?><li><?= e($p) ?></li><?php endforeach; ?></ol></section>
        <?php endforeach; ?>
        <section class="vk-bloco"><h2>O que o site faz, por tipo de negócio</h2>
            <?php foreach (vk_modos() as $m => $rot): ?><details class="vk-obj" style="margin-bottom:8px"><summary><?= e($rot) ?></summary>
                <?php foreach (vk_argumentos($m) as $a): ?><p><b><?= e($a[0]) ?>.</b> <?= e($a[1]) ?></p><?php endforeach; ?></details><?php endforeach; ?>
        </section>
    </div>

<?php elseif ($aba === 'objecoes'): ?>
    <label for="vkBusca" class="sr-only">Procurar objeção</label>
    <input type="search" id="vkBusca" class="vk-busca" placeholder="Procurar: caro, pensar, Instagram…" autocomplete="off">
    <div class="vk-lista" id="vkObjecoes">
        <?php foreach (vk_objecoes() as $o): ?>
        <details class="vk-obj" data-busca="<?= e(mb_strtolower($o[1] . ' ' . $o[2])) ?>">
            <summary>“<?= e($o[1]) ?>”</summary>
            <p><?= e($o[2]) ?></p>
            <p class="vk-seguir">Pergunte: <?= e($o[3]) ?></p>
            <div class="vk-botoes" style="margin-top:10px"><button type="button" class="btn btn-ghost btn-sm" data-copiar="<?= e($o[2] . ' ' . $o[3]) ?>">Copiar resposta</button></div>
        </details>
        <?php endforeach; ?>
    </div>
    <p id="vkNada" class="muted" hidden>Nenhuma objeção com essa palavra.</p>

<?php elseif ($aba === 'mensagens'): ?>
    <form method="get" class="vk-lead">
        <input type="hidden" name="aba" value="mensagens">
        <label>Preencher com o lead
            <select name="lead" onchange="this.form.submit()">
                <option value="">— modelo em branco —</option>
                <?php foreach ($meusLeads as $l): ?><option value="<?= (int)$l['id'] ?>"<?= $lead && (int)$lead['id'] === (int)$l['id'] ? ' selected' : '' ?>><?= e($l['nome']) ?></option><?php endforeach; ?>
            </select></label>
        <noscript><button class="btn">Usar</button></noscript>
    </form>
    <?php if ($lead && !preg_replace('/\D/', '', (string)($lead['whatsapp'] ?: $lead['telefone']))): ?><p class="muted">Este lead não tem telefone: copie a mensagem e mande por onde conseguir falar.</p><?php endif; ?>
    <div class="vk-grade">
        <?php foreach (vk_mensagens() as $m): $txt = vk_preencher($m[2], $lead, $_SESSION['nome'] ?? ''); $wa = $lead ? vend_link_whatsapp($lead, $txt) : ''; ?>
        <article class="vk-msg"><h3><?= e($m[1]) ?></h3><pre><?= e($txt) ?></pre>
            <div class="vk-botoes"><button type="button" class="btn btn-ghost btn-sm" data-copiar="<?= e($txt) ?>">Copiar</button>
            <?php if ($wa): ?><a class="btn btn-sm" href="<?= e($wa) ?>" target="_blank" rel="noopener">Abrir no WhatsApp</a><?php endif; ?></div>
        </article>
        <?php endforeach; ?>
    </div>

<?php elseif ($aba === 'calculadora'): ?>
    <section class="vk-bloco" id="vkCalc" data-criacao="<?= e((string)$cfg['taxa_minima']) ?>" data-plano="<?= e((string)$planoRef) ?>">
        <h2>Em quanto tempo o site se paga?</h2>
        <p>Faça a conta junto com o dono, com os números dele. É uma estimativa: o resultado depende do movimento de cada negócio.</p>
        <div class="vk-campos">
            <label>Quanto o cliente gasta em média (R$)<input type="number" id="vkTicket" min="1" step="1" value="50" inputmode="decimal"></label>
            <label>Clientes novos por mês pelo site<input type="number" id="vkNovos" min="0" step="1" value="4" inputmode="numeric"></label>
            <label>Compras de cada cliente no mês<input type="number" id="vkVoltas" min="1" step="1" value="1" inputmode="numeric"></label>
            <label>Criação do site (R$)<input type="number" id="vkCriacao" min="<?= e((string)$cfg['taxa_minima']) ?>" step="50" value="<?= e((string)$cfg['taxa_minima']) ?>" inputmode="decimal"></label>
            <label>Mensalidade (R$)<input type="number" id="vkPlano" min="0" step="0.01" value="<?= e(number_format($planoRef, 2, '.', '')) ?>" inputmode="decimal"></label>
        </div>
        <div class="vk-res" aria-live="polite">
            <div><span>Entra por mês com o site</span><strong id="vkEntra">—</strong></div>
            <div><span>Sobra por mês (já tirando a mensalidade)</span><strong id="vkSobra">—</strong></div>
            <div class="ok"><span>A criação se paga em</span><strong id="vkPayback">—</strong></div>
            <div><span>Em 12 meses</span><strong id="vkAno">—</strong></div>
        </div>
        <p class="muted" style="margin-top:12px">Dica: pergunte "quanto vale um cliente para vocês?" e preencha com a resposta dele. Sua comissão nesta venda: <b id="vkComissao" data-pct="<?= e((string)$pct) ?>">—</b>.</p>
    </section>

<?php elseif ($aba === 'checklist'): ?>
    <section class="vk-bloco">
        <h2>Antes da visita ou da ligação</h2>
        <p>Marque o que já está pronto. Fica salvo só neste aparelho.</p>
        <ul class="vk-check" id="vkCheck">
            <?php foreach (vk_checklist() as $i => $c): ?><li><label><input type="checkbox" data-i="<?= (int)$i ?>"><span><?= e($c) ?></span></label></li><?php endforeach; ?>
        </ul>
        <p style="margin-top:12px"><button type="button" class="btn btn-ghost btn-sm" id="vkLimpar">Desmarcar tudo</button></p>
    </section>

<?php elseif ($aba === 'metas'):
    $meta = vk_meta($vid); $n = vend_numeros($vid); $feitos = vk_contatos_hoje($vid); [$pos, $totalRank, $lider] = vk_ranking($vid);
    $diasMes = (int)date('t'); $hojeDia = (int)date('j'); $restam = max(1, $diasMes - $hojeDia + 1);
    $faltam = max(0, $meta['vendas'] - $n['vendas_mes']);
    $pctMeta = $meta['vendas'] ? min(100, round($n['vendas_mes'] * 100 / $meta['vendas'])) : 0;
    $pctDia = $meta['contatos_dia'] ? min(100, round($feitos * 100 / $meta['contatos_dia'])) : 0; ?>
    <div class="vk-grade">
        <section class="vk-bloco">
            <h2>Minha meta do mês</h2>
            <?php if ($meta['vendas']): ?>
                <p><?= (int)$n['vendas_mes'] ?> de <?= (int)$meta['vendas'] ?> venda(s) · <?= (int)$pctMeta ?>%</p>
                <div class="vk-barra" role="img" aria-label="<?= (int)$pctMeta ?>% da meta"><i style="width:<?= (int)$pctMeta ?>%"></i></div>
                <p class="muted"><?= $faltam ? 'Faltam ' . $faltam . ' em ' . $restam . ' dia(s): cerca de ' . e(number_format($faltam / $restam * 7, 1, ',', '')) . ' por semana. Se bater, você ganha pelo menos ' . e(vend_dinheiro($meta['vendas'] * $cfg['taxa_minima'] * $pct / 100)) . '.' : 'Meta batida! Que tal subir a régua?' ?></p>
            <?php else: ?><p>Defina quantas vendas quer fazer este mês.</p><?php endif; ?>
            <form method="post" class="vk-campos" style="margin-top:12px">
                <?= csrf_campo() ?><input type="hidden" name="acao" value="meta">
                <label>Vendas no mês<input type="number" name="vendas" min="0" max="500" value="<?= (int)$meta['vendas'] ?>" inputmode="numeric"></label>
                <label>Contatos por dia<input type="number" name="contatos_dia" min="0" max="500" value="<?= (int)$meta['contatos_dia'] ?>" inputmode="numeric"></label>
                <div style="display:flex;align-items:end"><button class="btn">Salvar meta</button></div>
            </form>
        </section>
        <section class="vk-bloco">
            <h2>Hoje</h2>
            <p><?= (int)$feitos ?> contato(s) feito(s)<?= $meta['contatos_dia'] ? ' de ' . (int)$meta['contatos_dia'] : '' ?></p>
            <?php if ($meta['contatos_dia']): ?><div class="vk-barra" role="img" aria-label="<?= (int)$pctDia ?>% dos contatos do dia"><i style="width:<?= (int)$pctDia ?>%"></i></div><?php endif; ?>
            <p class="muted"><?= (int)$n['chamar_hoje'] ?> lead(s) esperando contato hoje.</p>
            <p><a class="btn btn-sm" href="leads.php?f=hoje">Chamar agora</a></p>
        </section>
        <section class="vk-bloco">
            <h2>Ranking do mês</h2>
            <?php if ($pos): ?><p>Você está em <b><?= (int)$pos ?>º lugar</b> entre <?= (int)$totalRank ?> vendedor(es) com venda este mês.</p>
                <p class="muted"><?= $pos === 1 ? 'Você lidera! Continue assim.' : 'O primeiro colocado tem ' . (int)$lider . ' venda(s).' ?></p>
            <?php elseif ($totalRank): ?><p>Ainda sem venda este mês. O primeiro colocado tem <?= (int)$lider ?> venda(s) — dá para alcançar.</p>
            <?php else: ?><p>Ninguém vendeu ainda este mês. A primeira venda pode ser sua.</p><?php endif; ?>
            <p class="muted">O ranking não mostra nomes.</p>
        </section>
    </div>
<?php endif; ?>
</main>
</div>
<div class="vk-copiado" id="vkCopiado" role="status" aria-live="polite"></div>
<script>
(function () {
  var aviso = document.getElementById('vkCopiado'), t;
  function avisar(msg) { aviso.textContent = msg; aviso.classList.add('on'); clearTimeout(t); t = setTimeout(function () { aviso.classList.remove('on'); }, 1800); }
  document.querySelectorAll('[data-copiar]').forEach(function (b) {
    b.addEventListener('click', function () {
      var txt = b.getAttribute('data-copiar');
      if (navigator.clipboard) navigator.clipboard.writeText(txt).then(function () { avisar('Copiado!'); }, function () { avisar('Não consegui copiar'); });
      else { var a = document.createElement('textarea'); a.value = txt; document.body.appendChild(a); a.select(); try { document.execCommand('copy'); avisar('Copiado!'); } catch (e) {} a.remove(); }
    });
  });
  var busca = document.getElementById('vkBusca');
  if (busca) busca.addEventListener('input', function () {
    var q = busca.value.trim().toLowerCase(), vis = 0;
    document.querySelectorAll('#vkObjecoes details').forEach(function (d) { var ok = !q || d.dataset.busca.indexOf(q) >= 0; d.hidden = !ok; if (ok) vis++; if (q && ok) d.open = true; });
    document.getElementById('vkNada').hidden = vis > 0;
  });
  var calc = document.getElementById('vkCalc');
  if (calc) {
    var brl = function (v) { return v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }); };
    var num = function (id) { return Math.max(0, parseFloat(document.getElementById(id).value) || 0); };
    var min = parseFloat(calc.dataset.criacao) || 0, comissao = document.getElementById('vkComissao');
    var conta = function () {
      var entra = num('vkTicket') * num('vkNovos') * Math.max(1, num('vkVoltas'));
      var criacao = Math.max(min, num('vkCriacao')), sobra = entra - num('vkPlano');
      document.getElementById('vkEntra').textContent = brl(entra);
      document.getElementById('vkSobra').textContent = brl(sobra);
      document.getElementById('vkPayback').textContent = sobra > 0 ? (Math.ceil(criacao / sobra * 10) / 10).toLocaleString('pt-BR') + ' mês(es)' : 'aumente os números';
      document.getElementById('vkAno').textContent = brl(sobra * 12 - criacao);
      comissao.textContent = brl(criacao * (parseFloat(comissao.dataset.pct) || 0) / 100);
    };
    calc.querySelectorAll('input').forEach(function (i) { i.addEventListener('input', conta); }); conta();
  }
  var check = document.getElementById('vkCheck');
  if (check) {
    var chave = 'gdsVendChecklist', salvo = {};
    try { salvo = JSON.parse(localStorage.getItem(chave) || '{}') || {}; } catch (e) {}
    check.querySelectorAll('input').forEach(function (c) {
      c.checked = !!salvo[c.dataset.i];
      c.addEventListener('change', function () { salvo[c.dataset.i] = c.checked; try { localStorage.setItem(chave, JSON.stringify(salvo)); } catch (e) {} });
    });
    document.getElementById('vkLimpar').addEventListener('click', function () { salvo = {}; try { localStorage.removeItem(chave); } catch (e) {} check.querySelectorAll('input').forEach(function (c) { c.checked = false; }); });
  }
})();
</script>
</body>
</html>
