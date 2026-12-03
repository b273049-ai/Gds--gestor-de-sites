<?php
// ============================================================
// ÁREA DO VENDEDOR — Modo apresentação.
// Slides em tela cheia para mostrar ao dono do negócio (no celular dele, no
// tablet ou no notebook): nota no Google, perguntas, prévia, benefícios do
// ramo, avaliações reais, conta do retorno, preço e próximo passo.
// ?id=LEAD só abre lead do próprio vendedor (vend_lead). Sem id: versão geral.
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/vendedor_kit.php';
exigir_login('vendedor');
gds_garantir_schema();

$vid = vend_id();
$pronto = vend_pronto();
$cfg = vend_config();
$p = $pronto && isset($_GET['id']) ? vend_lead($vid, (int)$_GET['id']) : null;
$modo = $p ? vk_modo($p) : (isset(vk_modos()[$_GET['modo'] ?? '']) ? $_GET['modo'] : 'agenda');
$planos = $pronto ? vend_planos() : [];
$marca = get_config('mkt_marca', '') ?: 'GDS Sites';
$previa = $p ? prosp_link_previa($p) : '';
$avs = $p ? vk_avaliacoes($p) : [];
$conc = '';
if ($p && !empty($p['cidade'])) { try { $conc = (string)(prosp_concorrencia($p)['texto'] ?? ''); } catch (Throwable $e) { $conc = ''; } }
$nome = $p ? (string)$p['nome'] : 'o seu negócio';
$nota = $p ? (float)$p['nota'] : 0;
$nAv = $p ? (int)$p['avaliacoes'] : 0;
$lugar = $p ? trim(($p['bairro'] ?? '') ?: ($p['cidade'] ?? '')) : '';
$args = array_slice(vk_argumentos($modo), 0, 6);
$planoRef = $planos ? (float)$planos[0]['valor'] : $cfg['plano_minimo'];
?>
<!DOCTYPE html>
<html lang="pt-br">
<head><?= painel_head('Apresentação · ' . $nome) ?>
<style>
html, body { height: 100%; }
body.ap { margin: 0; background: #0b1020; color: #f1f5f9; font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; overflow: hidden; }
.ap-topo { position: fixed; top: 0; left: 0; right: 0; background: linear-gradient(#0b1020 60%, rgba(11,16,32,0)); display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 10px 16px; z-index: 5; }
.ap-topo a, .ap-topo button { min-height: 44px; min-width: 44px; display: inline-flex; align-items: center; justify-content: center; gap: 6px; padding: 0 14px; border-radius: 999px; border: 1px solid rgba(255,255,255,.18); background: rgba(255,255,255,.06); color: #f1f5f9; text-decoration: none; font: inherit; font-size: 14px; cursor: pointer; }
.ap-topo a:focus-visible, .ap-topo button:focus-visible, .ap-nav button:focus-visible, .ap a:focus-visible, .ap input:focus-visible { outline: 3px solid #60a5fa; outline-offset: 2px; }
.ap-marca { font-weight: 700; letter-spacing: -.01em; font-size: 14px; opacity: .8; }
.ap-slides { height: 100%; position: relative; overflow: hidden; }
.ap-slide { position: absolute; inset: 0; display: flex; flex-direction: column; justify-content: flex-start; padding: 76px clamp(20px, 6vw, 96px) 96px; overflow-y: auto; opacity: 0; visibility: hidden; transform: translateX(24px); transition: opacity .35s ease, transform .35s ease, visibility 0s linear .35s; }
.ap-slide > :first-child { margin-top: auto; } .ap-slide > :last-child { margin-bottom: auto; }
.ap-slide.on { opacity: 1; visibility: visible; transform: none; transition: opacity .35s ease, transform .35s ease; }
.ap-slide::before { content: ""; position: absolute; inset: 0; z-index: -1; background: radial-gradient(60% 50% at 85% 10%, rgba(59,130,246,.28), transparent 70%), radial-gradient(50% 40% at 0% 100%, rgba(34,197,94,.18), transparent 70%); }
.ap-slide h1, .ap-slide h2 { font-size: clamp(30px, 6vw, 64px); line-height: 1.05; letter-spacing: -.03em; margin: 0 0 18px; max-width: 18ch; }
.ap-slide h2 { font-size: clamp(26px, 4.6vw, 52px); }
.ap-slide p.ap-lead { font-size: clamp(17px, 2.2vw, 24px); color: #cbd5e1; max-width: 46ch; line-height: 1.5; margin: 0 0 14px; }
.ap-grande { font-size: clamp(56px, 12vw, 140px); font-weight: 800; letter-spacing: -.04em; line-height: 1; font-variant-numeric: tabular-nums; }
.ap-estrelas { color: #fbbf24; font-size: clamp(22px, 3vw, 32px); letter-spacing: 2px; }
.ap-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr)); gap: 14px; max-width: 1100px; }
.ap-card { border: 1px solid rgba(255,255,255,.14); background: rgba(255,255,255,.05); border-radius: 16px; padding: 18px; }
.ap-card b { display: block; font-size: 18px; margin-bottom: 6px; } .ap-card span { color: #cbd5e1; font-size: 15px; line-height: 1.5; }
.ap-perg { list-style: none; padding: 0; margin: 0; display: grid; gap: 14px; max-width: 900px; }
.ap-perg li { font-size: clamp(19px, 2.6vw, 28px); line-height: 1.35; padding-left: 22px; border-left: 3px solid #60a5fa; }
.ap-btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 52px; padding: 0 24px; border-radius: 999px; background: #22c55e; color: #052e16; font-weight: 700; font-size: 17px; text-decoration: none; border: 0; cursor: pointer; }
.ap-btn.sec { background: transparent; color: #f1f5f9; border: 1px solid rgba(255,255,255,.3); }
.ap-acoes { display: flex; gap: 12px; flex-wrap: wrap; margin-top: 8px; }
.ap-link { font-size: 14px; color: #94a3b8; word-break: break-all; margin-top: 12px; }
.ap-av { margin: 0; } .ap-av blockquote { margin: 0 0 8px; font-size: 16px; line-height: 1.5; color: #e2e8f0; } .ap-av figcaption { color: #94a3b8; font-size: 14px; }
.ap-conta { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr)); gap: 12px; max-width: 900px; margin-bottom: 16px; }
.ap-conta label { display: grid; gap: 6px; color: #cbd5e1; font-size: 14px; }
.ap-conta input { min-height: 48px; border-radius: 12px; border: 1px solid rgba(255,255,255,.2); background: rgba(255,255,255,.06); color: #fff; font-size: 20px; padding: 0 12px; }
.ap-preco { display: grid; gap: 10px; max-width: 640px; list-style: none; padding: 0; margin: 0; }
.ap-preco li { display: flex; justify-content: space-between; gap: 12px; padding: 14px 16px; border-radius: 14px; border: 1px solid rgba(255,255,255,.14); font-size: 17px; }
.ap-preco li.dest { border-color: rgba(34,197,94,.6); background: rgba(34,197,94,.1); }
.ap-passos { list-style: none; counter-reset: p; padding: 0; margin: 0; display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr)); gap: 14px; max-width: 1100px; }
.ap-passos li { counter-increment: p; border: 1px solid rgba(255,255,255,.14); border-radius: 16px; padding: 18px; font-size: 16px; line-height: 1.5; color: #e2e8f0; }
.ap-passos li::before { content: counter(p); display: inline-grid; place-items: center; width: 34px; height: 34px; border-radius: 50%; background: #3b82f6; color: #fff; font-weight: 700; margin-bottom: 10px; }
.ap-nav { position: fixed; left: 0; right: 0; bottom: 0; background: linear-gradient(rgba(11,16,32,0), #0b1020 40%); display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 12px 16px; z-index: 5; }
.ap-nav button { min-width: 52px; min-height: 52px; border-radius: 50%; border: 1px solid rgba(255,255,255,.2); background: rgba(255,255,255,.08); color: #fff; font-size: 22px; cursor: pointer; }
.ap-nav button:disabled { opacity: .35; cursor: default; }
.ap-pontos { display: flex; gap: 6px; flex-wrap: wrap; justify-content: center; }
.ap-pontos span { width: 8px; height: 8px; border-radius: 50%; background: rgba(255,255,255,.25); } .ap-pontos span.on { background: #fff; width: 22px; border-radius: 999px; }
.ap-gaveta { position: fixed; top: 0; right: 0; bottom: 0; width: min(420px, 100%); background: #111827; border-left: 1px solid rgba(255,255,255,.12); z-index: 10; padding: 16px; overflow-y: auto; transform: translateX(100%); transition: transform .3s ease; }
.ap-gaveta.on { transform: none; }
.ap-gaveta h2 { font-size: 18px; margin: 4px 0 12px; display: flex; justify-content: space-between; align-items: center; }
.ap-gaveta details { border: 1px solid rgba(255,255,255,.12); border-radius: 12px; padding: 10px 12px; margin-bottom: 8px; }
.ap-gaveta summary { cursor: pointer; font-weight: 600; min-height: 32px; display: flex; align-items: center; }
.ap-gaveta p { color: #cbd5e1; font-size: 14px; line-height: 1.5; margin: 8px 0 0; }
.ap-gaveta button { min-height: 44px; min-width: 44px; border-radius: 999px; border: 1px solid rgba(255,255,255,.2); background: transparent; color: #fff; cursor: pointer; }
.ap-escolha { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 12px; }
.ap-escolha a { min-height: 44px; display: inline-flex; align-items: center; padding: 0 14px; border-radius: 999px; border: 1px solid rgba(255,255,255,.2); color: #f1f5f9; text-decoration: none; font-size: 14px; }
.ap-escolha a[aria-current="true"] { background: #fff; color: #0b1020; }
html:not(.ap-js) body.ap { overflow: auto; } html:not(.ap-js) .ap-slides { height: auto; } html:not(.ap-js) .ap-slide { position: relative; opacity: 1; visibility: visible; transform: none; min-height: 100vh; }
html:not(.ap-js) .ap-nav, html:not(.ap-js) #apObjBtn { display: none; }
@media (prefers-reduced-motion: reduce) { .ap-slide, .ap-slide.on, .ap-gaveta { transition: none; transform: none; } }
</style>
<script>document.documentElement.classList.add('ap-js');</script>
</head>
<body class="ap">
<div class="ap-topo">
    <a href="<?= $p ? 'leads.php#l' . (int)$p['id'] : 'kit.php' ?>" aria-label="Sair da apresentação">✕ <span class="sr-only">Sair</span></a>
    <span class="ap-marca"><?= e($marca) ?></span>
    <button type="button" id="apObjBtn" aria-expanded="false" aria-controls="apGaveta">Objeções</button>
</div>
<main class="ap-slides" id="apSlides">
    <section class="ap-slide" aria-label="Capa">
        <p class="ap-lead"><?= $p ? e(trim(($p['categoria'] ?? '') . ($lugar ? ' · ' . $lugar : ''), ' ·')) : 'Apresentação' ?></p>
        <h1>Um site que trabalha para <?= e($nome) ?></h1>
        <p class="ap-lead">Mais clientes encontrando vocês, e menos tempo respondendo as mesmas perguntas.</p>
        <?php if (!$p): ?><div class="ap-escolha" aria-label="Tipo de negócio"><?php foreach (vk_modos() as $m => $r): ?><a href="apresentar.php?modo=<?= e($m) ?>" aria-current="<?= $m === $modo ? 'true' : 'false' ?>"><?= e(explode(' (', $r)[0]) ?></a><?php endforeach; ?></div><?php endif; ?>
    </section>

    <?php if ($p && ($nota > 0 || $nAv > 0)): ?>
    <section class="ap-slide" aria-label="Como os clientes veem vocês">
        <h2>Seus clientes já aprovam vocês</h2>
        <?php if ($nota > 0): ?><div class="ap-grande"><?= e(number_format($nota, 1, ',', '')) ?></div><div class="ap-estrelas" aria-hidden="true"><?= str_repeat('★', (int)round($nota)) . str_repeat('☆', 5 - (int)round($nota)) ?></div><?php endif; ?>
        <p class="ap-lead"><?= $nAv ? e($nAv . ' avaliações no Google.') : '' ?> <?= empty($p['tem_site']) ? 'Mas quem procura no Google não encontra um site de vocês.' : '' ?></p>
        <?php if ($conc): ?><p class="ap-lead"><?= e($conc) ?></p><?php endif; ?>
    </section>
    <?php endif; ?>

    <section class="ap-slide" aria-label="Perguntas">
        <h2>Uma pergunta rápida</h2>
        <ul class="ap-perg"><?php foreach (vk_dores($modo) as $d): ?><li><?= e($d) ?></li><?php endforeach; ?></ul>
    </section>

    <?php if ($p): ?>
    <section class="ap-slide" aria-label="A prévia">
        <h2>Montamos uma prévia com os dados de vocês</h2>
        <p class="ap-lead">Abra no seu celular e veja como ficaria. Cores, fotos e textos podem ser ajustados.</p>
        <div class="ap-acoes"><a class="ap-btn" href="<?= e($previa) ?>" target="_blank" rel="noopener">Ver a prévia</a></div>
        <p class="ap-link"><?= e($previa) ?></p>
    </section>
    <?php endif; ?>

    <section class="ap-slide" aria-label="O que o site faz">
        <h2>O que o site faz por vocês</h2>
        <div class="ap-cards"><?php foreach ($args as $a): ?><div class="ap-card"><b><?= e($a[0]) ?></b><span><?= e($a[1]) ?></span></div><?php endforeach; ?></div>
    </section>

    <?php if ($avs): ?>
    <section class="ap-slide" aria-label="O que os clientes dizem">
        <h2>O que os clientes já dizem</h2>
        <div class="ap-cards"><?php foreach ($avs as $a): ?><figure class="ap-card ap-av"><blockquote>“<?= e($a['texto']) ?>”</blockquote><figcaption><?= e($a['autor']) ?><?= $a['nota'] ? ' · ' . str_repeat('★', $a['nota']) : '' ?></figcaption></figure><?php endforeach; ?></div>
        <p class="ap-lead" style="margin-top:14px">Essas avaliações aparecem no site, para todo cliente novo ver.</p>
    </section>
    <?php endif; ?>

    <section class="ap-slide" aria-label="A conta" id="apConta" data-criacao="<?= e((string)$cfg['taxa_minima']) ?>" data-plano="<?= e((string)$planoRef) ?>">
        <h2>Vamos fazer a conta juntos</h2>
        <div class="ap-conta">
            <label>Quanto um cliente gasta (R$)<input type="number" id="apTicket" min="1" value="<?= $modo === 'pedido' ? 40 : ($modo === 'orcamento' ? 300 : 50) ?>" inputmode="decimal"></label>
            <label>Clientes novos por mês<input type="number" id="apNovos" min="0" value="4" inputmode="numeric"></label>
        </div>
        <p class="ap-lead">Entram <b id="apEntra">—</b> por mês. A criação se paga em <b id="apPaga">—</b>.</p>
        <p class="ap-link">Estimativa com os números que vocês informaram.</p>
    </section>

    <section class="ap-slide" aria-label="Investimento">
        <h2>Investimento</h2>
        <ul class="ap-preco">
            <li class="dest"><span>Criação do site (uma vez)</span><b>a partir de <?= e(vend_dinheiro($cfg['taxa_minima'])) ?></b></li>
            <?php foreach ($planos as $pl): ?><li><span><?= e(vend_plano_nome($pl['nome'])) ?></span><b><?= e(vend_dinheiro($pl['valor'])) ?><?= $pl['ciclo'] === 'anual' ? '/ano' : '/mês' ?></b></li><?php endforeach; ?>
            <?php if (!$planos): ?><li><span>Mensalidade</span><b>a partir de <?= e(vend_dinheiro($cfg['plano_minimo'])) ?>/mês</b></li><?php endif; ?>
        </ul>
        <p class="ap-link">A mensalidade mantém o site no ar, o sistema funcionando e as atualizações.</p>
    </section>

    <section class="ap-slide" aria-label="Como funciona">
        <h2>Como funciona</h2>
        <ol class="ap-passos">
            <li>Vocês aprovam a prévia.</li>
            <li>Ajustamos com as fotos, os serviços e as informações de vocês.</li>
            <li>O site entra no ar com o link de vocês.</li>
            <li>Vocês acompanham tudo pelo painel, no celular.</li>
        </ol>
    </section>

    <section class="ap-slide" aria-label="Próximo passo">
        <h2>Vamos começar?</h2>
        <p class="ap-lead">Faz sentido colocar o site de <?= e($nome) ?> no ar?</p>
        <?php if ($p): ?><div class="ap-acoes"><a class="ap-btn" href="proposta.php?id=<?= (int)$p['id'] ?>">Montar a proposta</a><a class="ap-btn sec" href="leads.php#l<?= (int)$p['id'] ?>">Fechar a venda</a></div>
        <?php else: ?><div class="ap-acoes"><a class="ap-btn" href="leads.php">Escolher um lead</a></div><?php endif; ?>
    </section>
</main>
<nav class="ap-nav" aria-label="Slides">
    <button type="button" id="apAnt" aria-label="Slide anterior">‹</button>
    <div class="ap-pontos" id="apPontos" aria-hidden="true"></div>
    <button type="button" id="apProx" aria-label="Próximo slide">›</button>
</nav>
<aside class="ap-gaveta" id="apGaveta" aria-label="Respostas às objeções" hidden>
    <h2>Se o cliente disser… <button type="button" id="apObjFechar" aria-label="Fechar">✕</button></h2>
    <?php foreach (vk_objecoes() as $o): ?><details><summary>“<?= e($o[1]) ?>”</summary><p><?= e($o[2]) ?></p><p><i>Pergunte:</i> <?= e($o[3]) ?></p></details><?php endforeach; ?>
</aside>
<script>
(function () {
  var s = Array.prototype.slice.call(document.querySelectorAll('.ap-slide')), i = 0;
  var pontos = document.getElementById('apPontos'), ant = document.getElementById('apAnt'), prox = document.getElementById('apProx');
  s.forEach(function () { pontos.appendChild(document.createElement('span')); });
  function ir(n) {
    i = Math.max(0, Math.min(s.length - 1, n));
    s.forEach(function (el, k) { el.classList.toggle('on', k === i); el.setAttribute('aria-hidden', k === i ? 'false' : 'true'); el.inert = k !== i; });
    Array.prototype.forEach.call(pontos.children, function (p, k) { p.classList.toggle('on', k === i); });
    ant.disabled = i === 0; prox.disabled = i === s.length - 1;
  }
  ant.addEventListener('click', function () { ir(i - 1); }); prox.addEventListener('click', function () { ir(i + 1); });
  var gav = document.getElementById('apGaveta'), btn = document.getElementById('apObjBtn');
  function gaveta(abrir) { if (abrir) { gav.hidden = false; requestAnimationFrame(function () { gav.classList.add('on'); }); } else { gav.classList.remove('on'); setTimeout(function () { gav.hidden = true; }, 300); } btn.setAttribute('aria-expanded', abrir ? 'true' : 'false'); }
  btn.addEventListener('click', function () { gaveta(gav.hidden); });
  document.getElementById('apObjFechar').addEventListener('click', function () { gaveta(false); btn.focus(); });
  document.addEventListener('keydown', function (ev) {
    if (/INPUT|TEXTAREA|SELECT/.test(ev.target.tagName)) return;
    if (ev.key === 'ArrowRight' || ev.key === 'PageDown' || ev.key === ' ') { ev.preventDefault(); ir(i + 1); }
    else if (ev.key === 'ArrowLeft' || ev.key === 'PageUp') { ev.preventDefault(); ir(i - 1); }
    else if (ev.key === 'Escape' && !gav.hidden) gaveta(false);
  });
  var x0 = null;
  document.getElementById('apSlides').addEventListener('touchstart', function (ev) { x0 = ev.touches[0].clientX; }, { passive: true });
  document.getElementById('apSlides').addEventListener('touchend', function (ev) { if (x0 === null) return; var dx = ev.changedTouches[0].clientX - x0; if (Math.abs(dx) > 50) ir(i + (dx < 0 ? 1 : -1)); x0 = null; }, { passive: true });
  var conta = document.getElementById('apConta');
  if (conta) {
    var brl = function (v) { return v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }); };
    var c = function () {
      var entra = Math.max(0, parseFloat(document.getElementById('apTicket').value) || 0) * Math.max(0, parseFloat(document.getElementById('apNovos').value) || 0);
      var sobra = entra - (parseFloat(conta.dataset.plano) || 0), cri = parseFloat(conta.dataset.criacao) || 0;
      document.getElementById('apEntra').textContent = brl(entra);
      document.getElementById('apPaga').textContent = sobra > 0 ? (Math.ceil(cri / sobra * 10) / 10).toLocaleString('pt-BR') + ' mês(es)' : '—';
    };
    conta.querySelectorAll('input').forEach(function (el) { el.addEventListener('input', c); }); c();
  }
  ir(0);
})();
</script>
</body>
</html>
