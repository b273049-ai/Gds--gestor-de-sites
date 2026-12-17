<?php
// ============================================================
// PAINÉIS DO JARVIS (Admin → Jarvis → "cria um painel com a minha agenda")
// Painéis montados por voz: cada um é uma lista de quadros (relógio, agenda, metas, lembretes, caixa…).
// Os dados vêm do servidor (jos_widget_dados) e se atualizam sozinhos a cada minuto.
// O quadro "Notebook" lê o estado do aparelho na ponte local (gdsos-ponte, 127.0.0.1) pelo navegador.
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/jarvis.php';
require_once __DIR__ . '/../includes/jarvis_poderes.php';
require_once __DIR__ . '/../includes/jarvis_os.php';
exigir_login('admin');

$paineis = jos_paineis();
$id = (int)($_GET['id'] ?? 0);
$painel = null;
foreach ($paineis as $p) if ((int)$p['id'] === $id) $painel = $p;
$catalogo = jos_widgets();

// ---------- ações (botões) ----------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $acao = (string)($_POST['acao'] ?? '');
    $pid = (int)($_POST['painel'] ?? 0);
    $w = (string)($_POST['quadro'] ?? '');
    $l = jos_paineis(); $achou = false;
    foreach ($l as $i => &$pp) {
        if ((int)$pp['id'] !== $pid) continue;
        $achou = true;
        if ($acao === 'tirar' && isset($catalogo[$w])) { $pp['widgets'] = array_values(array_diff($pp['widgets'], [$w])) ?: ['relogio']; }
        elseif ($acao === 'por' && isset($catalogo[$w])) { $pp['widgets'] = array_values(array_unique(array_merge($pp['widgets'], [$w]))); }
        elseif ($acao === 'subir' && isset($catalogo[$w]) && ($k = array_search($w, $pp['widgets'], true)) > 0) { [$pp['widgets'][$k - 1], $pp['widgets'][$k]] = [$pp['widgets'][$k], $pp['widgets'][$k - 1]]; }
        elseif ($acao === 'renomear') { $nome = trim(mb_substr((string)($_POST['nome'] ?? ''), 0, 40)); if ($nome !== '') $pp['nome'] = $nome; }
        elseif ($acao === 'apagar') { unset($l[$i]); }
        else { $achou = false; }
    }
    unset($pp);
    if (!$achou && $acao === 'criar') {
        $l[] = ['id' => jos_novo_id($l), 'nome' => 'Painel ' . (count($l) + 1), 'widgets' => ['relogio', 'agenda', 'metas', 'lembretes'], 'criado' => time()];
        $pid = (int)end($l)['id']; $achou = true;
    }
    if ($achou) jos_gravar('jarvis_paineis', $l);
    else { http_response_code(400); exit('Ação inválida.'); }
    header('Location: jarvis_painel.php' . ($acao === 'apagar' ? '' : '?id=' . $pid), true, 303);
    exit;
}

// ---------- dados em JSON para a atualização automática ----------
if ($painel && isset($_GET['dados'])) {
    $out = [];
    foreach ($painel['widgets'] as $w) if (isset($catalogo[$w])) $out[$w] = jos_widget_dados($w);
    responder_json(['ok' => true, 'quadros' => $out, 'agora' => time()]);
}

$p = jarvis_perfil();
$quadros = [];
if ($painel) foreach ($painel['widgets'] as $w) if (isset($catalogo[$w])) $quadros[$w] = jos_widget_dados($w);

function jpn_quadro_html($w, $d) {
    ob_start(); ?>
    <section class="jpn-q jpn-q--<?= e($w) ?>" data-quadro="<?= e($w) ?>" aria-labelledby="q-<?= e($w) ?>">
        <header><h2 id="q-<?= e($w) ?>"><?= e($d['titulo']) ?></h2>
            <?php if (!empty($d['link'])): ?><a class="jpn-ver" href="<?= e(jarvis_link_seguro($d['link'])) ?>">Abrir</a><?php endif; ?></header>
        <div class="jpn-corpo">
        <?php if (!empty($d['relogio'])): ?>
            <p class="jpn-relogio" data-relogio><?= date('H:i') ?></p><p class="jpn-data" data-data><?= e(ucfirst(jos_dia_txt(time()))) ?> · <?= date('d/m/Y') ?></p>
        <?php elseif (!empty($d['notebook'])): ?>
            <div data-notebook><p class="jpn-vazio">Lendo o notebook…</p></div>
        <?php else: ?>
            <?php if (isset($d['grande'])): ?><p class="jpn-grande"><?= e($d['grande']) ?></p><?php if (!empty($d['grande_sub'])): ?><p class="jpn-grande-sub"><?= e($d['grande_sub']) ?></p><?php endif; ?><?php endif; ?>
            <?php if (empty($d['itens']) && !isset($d['grande'])): ?><p class="jpn-vazio"><?= e($d['vazio'] ?? 'Nada por aqui.') ?></p><?php endif; ?>
            <?php if (!empty($d['itens'])): ?><ul class="jpn-lista">
            <?php foreach ($d['itens'] as $i): ?>
                <li><span class="jpn-t"><?= e($i['texto']) ?></span><?php if (isset($i['sub'])): ?><span class="jpn-s"><?= e($i['sub']) ?></span><?php endif; ?>
                <?php if (isset($i['pct'])): ?><span class="jpn-barra" role="progressbar" aria-valuenow="<?= (int)$i['pct'] ?>" aria-valuemin="0" aria-valuemax="100" aria-label="<?= e($i['texto']) ?>"><i style="width:<?= (int)$i['pct'] ?>%"></i><?php if ($i['esperado'] !== null): ?><b style="left:<?= (int)min(100, $i['esperado']) ?>%" title="Onde deveria estar hoje"></b><?php endif; ?></span><span class="jpn-pct"><?= (int)$i['pct'] ?>%<?= $i['esperado'] !== null ? ' · esperado ' . (int)$i['esperado'] . '%' : '' ?></span><?php endif; ?></li>
            <?php endforeach; ?></ul><?php endif; ?>
        <?php endif; ?>
        </div>
    </section>
    <?php return ob_get_clean();
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head><?= painel_head(($painel ? $painel['nome'] : 'Painéis') . ' · ' . $p['nome']) ?>
<style>
.jpn { --c: #5ee7ff; --c3: #a78bfa; --fundo: #050913; --cartao: rgba(12,20,38,.78); --linha: rgba(94,231,255,.2); --txt: #e6f1ff; --suave: #9fb3c8;
  min-height: 100vh; background: radial-gradient(70% 60% at 50% 0%, rgba(59,130,246,.16), transparent 70%), var(--fundo); color: var(--txt); padding: 18px 16px 40px; }
.jpn a { color: var(--c); }
.jpn-topo { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between; max-width: 1400px; margin: 0 auto 16px; }
.jpn-topo h1 { margin: 0; font-size: clamp(20px, 3vw, 28px); letter-spacing: .01em; }
.jpn-topo p { margin: 2px 0 0; color: var(--suave); font-size: 14px; }
.jpn-bt { min-height: 44px; padding: 0 16px; border-radius: 999px; border: 1px solid var(--linha); background: rgba(94,231,255,.08); color: var(--txt); font: 600 14px/1 inherit; font-family: inherit; display: inline-flex; align-items: center; gap: 6px; text-decoration: none; cursor: pointer; }
.jpn-bt:hover { border-color: var(--c); }
.jpn-bt:focus-visible, .jpn a:focus-visible, .jpn button:focus-visible { outline: 3px solid var(--c); outline-offset: 2px; }
.jpn-acoes { display: flex; flex-wrap: wrap; gap: 8px; }
.jpn-grade { display: grid; gap: 14px; grid-template-columns: repeat(auto-fill, minmax(min(100%, 300px), 1fr)); max-width: 1400px; margin: 0 auto; }
.jpn-q { background: var(--cartao); border: 1px solid var(--linha); border-radius: 16px; padding: 16px; position: relative; min-width: 0; box-shadow: 0 0 0 1px rgba(255,255,255,.02) inset; }
.jpn-q header { display: flex; justify-content: space-between; align-items: baseline; gap: 8px; margin-bottom: 10px; }
.jpn-q h2 { margin: 0; font-size: 15px; color: var(--c); font-weight: 600; }
.jpn-ver { font-size: 13px; }
.jpn-q--relogio { text-align: center; }
.jpn-relogio { font-size: clamp(48px, 8vw, 76px); font-weight: 700; margin: 4px 0 0; font-variant-numeric: tabular-nums; letter-spacing: .02em; text-shadow: 0 0 30px rgba(94,231,255,.35); }
.jpn-data { margin: 4px 0 0; color: var(--suave); }
.jpn-grande { font-size: 36px; font-weight: 700; margin: 0; font-variant-numeric: tabular-nums; }
.jpn-grande-sub { margin: 0 0 8px; color: var(--suave); font-size: 14px; }
.jpn-lista { list-style: none; margin: 0; padding: 0; display: grid; gap: 10px; }
.jpn-lista li { display: grid; gap: 3px; padding-bottom: 10px; border-bottom: 1px solid rgba(94,231,255,.08); }
.jpn-lista li:last-child { border-bottom: 0; padding-bottom: 0; }
.jpn-t { font-weight: 500; overflow-wrap: anywhere; }
.jpn-s, .jpn-pct { color: var(--suave); font-size: 13px; }
.jpn-barra { position: relative; display: block; height: 8px; border-radius: 99px; background: rgba(255,255,255,.08); margin-top: 4px; }
.jpn-barra i { position: absolute; inset: 0 auto 0 0; border-radius: 99px; background: linear-gradient(90deg, var(--c), var(--c3)); }
.jpn-barra b { position: absolute; top: -3px; width: 2px; height: 14px; background: #fff; opacity: .7; }
.jpn-vazio { color: var(--suave); margin: 0; }
.jpn-edit { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 12px; }
.jpn-edit form { margin: 0; }
.jpn-mini { min-height: 44px; min-width: 44px; padding: 0 12px; border-radius: 10px; border: 1px solid rgba(94,231,255,.18); background: transparent; color: var(--suave); font: 500 13px/1 inherit; font-family: inherit; cursor: pointer; }
.jpn-mini:hover { color: var(--txt); border-color: var(--c); }
.jpn-por { max-width: 1400px; margin: 22px auto 0; background: var(--cartao); border: 1px dashed var(--linha); border-radius: 16px; padding: 14px 16px; }
.jpn-por h2 { font-size: 15px; margin: 0 0 10px; color: var(--suave); font-weight: 600; }
.jpn-por .jpn-acoes form { margin: 0; }
.jpn-lista-p { list-style: none; padding: 0; margin: 0 auto; max-width: 900px; display: grid; gap: 10px; }
.jpn-lista-p a { display: flex; justify-content: space-between; gap: 10px; padding: 16px; min-height: 44px; border-radius: 14px; background: var(--cartao); border: 1px solid var(--linha); color: var(--txt); text-decoration: none; }
.jpn-lista-p a:hover { border-color: var(--c); }
.jpn-dica { max-width: 900px; margin: 18px auto 0; color: var(--suave); font-size: 14px; }
.jpn-renome { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }
.jpn-renome input { min-height: 44px; border-radius: 10px; border: 1px solid var(--linha); background: rgba(0,0,0,.3); color: var(--txt); padding: 0 12px; font: inherit; max-width: 220px; }
body.jpn-tela .jpn-edit, body.jpn-tela .jpn-por, body.jpn-tela .jpn-acoes .jpn-sec { display: none; }
@media (prefers-reduced-motion: reduce) { .jpn * { transition: none !important; animation: none !important; } }
</style>
</head>
<body class="jpn-body">
<main class="jpn" id="conteudo">
<?php if (!$painel): ?>
    <div class="jpn-topo"><div><h1>Painéis</h1><p>Montados por voz. Diga: “<?= e($p['nome']) ?>, cria um painel com a minha agenda e as metas”.</p></div>
        <div class="jpn-acoes"><a class="jpn-bt" href="jarvis.php">Falar com o <?= e($p['nome']) ?></a>
        <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="criar"><button class="jpn-bt" type="submit">Novo painel</button></form></div></div>
    <?php if ($paineis): ?><ul class="jpn-lista-p"><?php foreach ($paineis as $pp): ?>
        <li><a href="jarvis_painel.php?id=<?= (int)$pp['id'] ?>"><strong><?= e($pp['nome']) ?></strong><span><?= e(implode(' · ', array_map(fn($w) => $catalogo[$w][0] ?? $w, $pp['widgets']))) ?></span></a></li>
    <?php endforeach; ?></ul>
    <?php else: ?><p class="jpn-dica">Nenhum painel ainda. Toque em “Novo painel” ou peça por voz.</p><?php endif; ?>
<?php else: ?>
    <div class="jpn-topo"><div><h1><?= e($painel['nome']) ?></h1><p>Atualiza sozinho a cada minuto.</p></div>
        <div class="jpn-acoes">
            <a class="jpn-bt" href="jarvis.php">Falar com o <?= e($p['nome']) ?></a>
            <button class="jpn-bt" type="button" id="jpnTela">Tela cheia</button>
            <a class="jpn-bt jpn-sec" href="jarvis_painel.php">Todos os painéis</a>
        </div></div>
    <div class="jpn-grade" id="jpnGrade">
    <?php foreach ($quadros as $w => $d): ?>
        <div class="jpn-cel" data-cel="<?= e($w) ?>"><?= jpn_quadro_html($w, $d) ?>
            <div class="jpn-edit">
                <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="subir"><input type="hidden" name="painel" value="<?= (int)$painel['id'] ?>"><input type="hidden" name="quadro" value="<?= e($w) ?>"><button class="jpn-mini" type="submit" aria-label="Mover <?= e($catalogo[$w][0]) ?> para antes">Mover para antes</button></form>
                <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="tirar"><input type="hidden" name="painel" value="<?= (int)$painel['id'] ?>"><input type="hidden" name="quadro" value="<?= e($w) ?>"><button class="jpn-mini" type="submit" aria-label="Tirar <?= e($catalogo[$w][0]) ?> do painel">Tirar</button></form>
            </div></div>
    <?php endforeach; ?>
    </div>
    <section class="jpn-por" aria-labelledby="jpnPorT">
        <h2 id="jpnPorT"><?= count(array_diff(array_keys($catalogo), $painel['widgets'])) ? 'Colocar quadro' : 'Ajustes do painel' ?></h2>
        <div class="jpn-acoes">
        <?php foreach ($catalogo as $w => [$rot]): if (in_array($w, $painel['widgets'], true)) continue; ?>
            <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="por"><input type="hidden" name="painel" value="<?= (int)$painel['id'] ?>"><input type="hidden" name="quadro" value="<?= e($w) ?>"><button class="jpn-bt" type="submit">+ <?= e($rot) ?></button></form>
        <?php endforeach; ?>
        </div>
        <div class="jpn-acoes" style="margin-top:14px;justify-content:space-between">
            <form method="post" class="jpn-renome"><?= csrf_campo() ?><input type="hidden" name="acao" value="renomear"><input type="hidden" name="painel" value="<?= (int)$painel['id'] ?>">
                <label for="jpnNome" class="sr-only">Nome do painel</label><input id="jpnNome" name="nome" maxlength="40" value="<?= e($painel['nome']) ?>"><button class="jpn-mini" type="submit">Renomear</button></form>
            <form method="post" onsubmit="return confirm('Apagar este painel?')"><?= csrf_campo() ?><input type="hidden" name="acao" value="apagar"><input type="hidden" name="painel" value="<?= (int)$painel['id'] ?>"><button class="jpn-mini" type="submit">Apagar painel</button></form>
        </div>
    </section>
<?php endif; ?>
</main>
<?php if ($painel): ?>
<script>
(function () {
  'use strict';
  var id = <?= (int)$painel['id'] ?>;
  // relógio ao vivo
  function relogio() {
    var d = new Date(), h = ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2);
    document.querySelectorAll('[data-relogio]').forEach(function (el) { if (el.textContent !== h) el.textContent = h; });
  }
  setInterval(relogio, 1000);
  // tela cheia (para deixar o painel aberto no notebook)
  var bt = document.getElementById('jpnTela');
  if (bt) bt.addEventListener('click', function () {
    document.body.classList.toggle('jpn-tela');
    try { if (!document.fullscreenElement) document.documentElement.requestFullscreen(); else document.exitFullscreen(); } catch (e) {}
  });
  // atualizar os quadros a cada minuto (texto sempre com textContent)
  function lista(ul, itens) {
    ul.textContent = '';
    itens.forEach(function (i) {
      var li = document.createElement('li'), t = document.createElement('span'); t.className = 'jpn-t'; t.textContent = i.texto; li.appendChild(t);
      if (i.sub != null) { var s = document.createElement('span'); s.className = 'jpn-s'; s.textContent = i.sub; li.appendChild(s); }
      if (i.pct != null) {
        var b = document.createElement('span'); b.className = 'jpn-barra'; b.setAttribute('role', 'progressbar'); b.setAttribute('aria-valuenow', +i.pct); b.setAttribute('aria-valuemin', '0'); b.setAttribute('aria-valuemax', '100'); b.setAttribute('aria-label', i.texto);
        var f = document.createElement('i'); f.style.width = Math.max(0, Math.min(100, +i.pct)) + '%'; b.appendChild(f);
        if (i.esperado != null) { var m = document.createElement('b'); m.style.left = Math.min(100, +i.esperado) + '%'; b.appendChild(m); }
        li.appendChild(b);
        var p = document.createElement('span'); p.className = 'jpn-pct'; p.textContent = (+i.pct) + '%' + (i.esperado != null ? ' · esperado ' + (+i.esperado) + '%' : ''); li.appendChild(p);
      }
      ul.appendChild(li);
    });
  }
  function atualizar() {
    if (document.hidden) return;
    fetch('jarvis_painel.php?id=' + id + '&dados=1', { headers: { 'Accept': 'application/json' } }).then(function (r) { return r.json(); }).then(function (j) {
      if (!j || !j.ok) return;
      Object.keys(j.quadros).forEach(function (w) {
        var q = document.querySelector('[data-quadro="' + w.replace(/[^a-z_]/g, '') + '"]'), d = j.quadros[w]; if (!q || d.relogio || d.notebook) return;
        var g = q.querySelector('.jpn-grande'); if (g && d.grande != null) g.textContent = d.grande;
        var ul = q.querySelector('.jpn-lista');
        if (d.itens && d.itens.length) {
          if (!ul) { ul = document.createElement('ul'); ul.className = 'jpn-lista'; var v = q.querySelector('.jpn-vazio'); if (v) v.remove(); q.querySelector('.jpn-corpo').appendChild(ul); }
          lista(ul, d.itens);
        }
      });
    }).catch(function () {});
  }
  setInterval(atualizar, 60000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) { relogio(); atualizar(); } });

  // quadro "Notebook": estado do aparelho pela ponte local (só no próprio notebook)
  var nb = document.querySelector('[data-notebook]');
  function notebook() {
    if (!nb) return;
    var token = ''; try { token = localStorage.getItem('jvz_ponte') || ''; } catch (e) {}
    function msg(t) { nb.textContent = ''; var p = document.createElement('p'); p.className = 'jpn-vazio'; p.textContent = t; nb.appendChild(p); }
    if (!token) return msg('Notebook não pareado. Na conversa, diga “parear notebook” e o código que o gdsos-ponte mostra.');
    fetch('http://127.0.0.1:47800/acao', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token }, body: JSON.stringify({ acao: 'status', painel: true }) })
      .then(function (r) { return r.json(); }).then(function (j) {
        if (!j || !j.ok || !j.dados) return msg((j && j.texto) || 'O notebook não respondeu.');
        var ul = document.createElement('ul'); ul.className = 'jpn-lista'; nb.textContent = '';
        lista(ul, Object.keys(j.dados).slice(0, 8).map(function (k) { return { texto: String(k).slice(0, 40), sub: String(j.dados[k]).slice(0, 80) }; }));
        nb.appendChild(ul);
      }).catch(function () { msg('Ponte do notebook desligada ou este não é o notebook.'); });
  }
  notebook(); setInterval(notebook, 30000);
})();
</script>
<?php endif; ?>
</body>
</html>
