// Cérebro (redesign 2026-12): atualização ao vivo da tela Agora, painéis personalizáveis, copiloto do Jarvis e
// folha de seções do celular. JS puro; texto que vem do servidor entra com textContent. O copiloto conversa com o
// mesmo endpoint da página do Jarvis (admin/jarvis.php, acao=falar): não existe um segundo Jarvis.
(function () {
  'use strict';
  var corpo = document.body;
  if (!corpo || !corpo.classList.contains('cb-app')) return;
  var aba = corpo.getAttribute('data-aba') || '';
  var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
  var CHAVE = 'gds-cb-layout';

  // ---------- Diálogos (copiloto e seções) ----------
  function abrir(d) {
    if (!d) return;
    if (typeof d.showModal === 'function') { if (!d.open) d.showModal(); } else d.setAttribute('open', '');
  }
  function fechar(d) { if (d && d.open) { if (typeof d.close === 'function') d.close(); else d.removeAttribute('open'); } }
  [].forEach.call(document.querySelectorAll('dialog.cb-copiloto, dialog.cb-folha'), function (d) {
    d.addEventListener('click', function (ev) {
      if (ev.target === d) fechar(d); // clique no fundo escurecido
      if (ev.target.closest && ev.target.closest('.js-fechar')) fechar(d);
    });
  });
  var cop = document.getElementById('cbCopiloto'), secoes = document.getElementById('cbSecoes');
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest ? ev.target.closest('.js-copiloto-abrir, .js-secoes-abrir') : null;
    if (!b) return;
    if (b.classList.contains('js-secoes-abrir')) { abrir(secoes); return; }
    fechar(secoes); abrir(cop);
    var t = document.getElementById('cbCopTexto'); if (t) setTimeout(function () { t.focus(); }, 60);
    rolarLog();
  });

  // ---------- Copiloto ----------
  var log = document.getElementById('cbCopLog'), form = document.getElementById('cbCopForm'), caixa = document.getElementById('cbCopTexto');
  function rolarLog() { if (log) log.scrollTop = log.scrollHeight; }
  function msg(papel, texto) {
    var vazio = log.querySelector('.js-cop-vazio'); if (vazio) vazio.remove();
    var d = document.createElement('div'); d.className = 'cb-msg'; d.setAttribute('data-papel', papel); d.textContent = texto;
    log.appendChild(d); rolarLog(); return d;
  }
  function linkSeguro(href) {
    try { var u = new URL(String(href || ''), location.href); return u.origin === location.origin ? u.href : null; } catch (e) { return null; }
  }
  function enviar(texto) {
    texto = String(texto || '').trim().slice(0, 2000);
    if (!texto || !log) return;
    msg('dono', texto);
    var st = msg('status', 'Enviando para o Jarvis…');
    var botao = form.querySelector('button[type="submit"]'); botao.disabled = true;
    var fd = new FormData(); fd.append('csrf_token', csrf); fd.append('acao', 'falar'); fd.append('texto', texto);
    fetch('/admin/jarvis.php', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
      .then(function (r) { if (!r.ok) throw new Error('http ' + r.status); return r.json(); })
      .then(function (r) {
        st.remove();
        if (!r || r.ok === false) { msg('erro', (r && r.erro) || 'O Jarvis não respondeu. Tente de novo.'); return; }
        var d = msg('jarvis', r.texto || 'Feito.');
        var links = [];
        (r.cartoes || []).forEach(function (c) {
          (c.itens || []).forEach(function (i) { var h = linkSeguro(i.link); if (h && i.texto) links.push({ t: i.texto, h: h, g: c.titulo }); });
        });
        var abrirH = r.abrir ? linkSeguro(r.abrir) : null;
        if (abrirH) links.unshift({ t: 'Abrir', h: abrirH });
        if (links.length) {
          var box = document.createElement('div'); box.className = 'cb-msg-links';
          links.slice(0, 8).forEach(function (l) { var a = document.createElement('a'); a.href = l.h; a.textContent = l.t; box.appendChild(a); });
          d.appendChild(box);
        }
        rolarLog();
      })
      .catch(function () { st.remove(); msg('erro', 'Sem resposta do servidor. Confira a conexão e tente de novo.'); })
      .then(function () { botao.disabled = false; if (caixa) caixa.focus(); });
  }
  if (form && caixa) {
    form.addEventListener('submit', function (ev) { ev.preventDefault(); var t = caixa.value; caixa.value = ''; crescer(); enviar(t); });
    caixa.addEventListener('keydown', function (ev) {
      if (ev.key === 'Enter' && !ev.shiftKey && !ev.isComposing) { ev.preventDefault(); form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit')); }
    });
    var crescer = function () { caixa.style.height = 'auto'; caixa.style.height = Math.min(160, caixa.scrollHeight) + 'px'; };
    caixa.addEventListener('input', crescer);
    [].forEach.call(document.querySelectorAll('.cb-chip[data-texto]'), function (c) {
      c.addEventListener('click', function () { enviar(c.getAttribute('data-texto')); });
    });
  }

  // ---------- Tela Agora: painéis personalizáveis ----------
  var vivo = document.getElementById('cbAgora');
  if (!vivo) return;
  function ler() {
    try { var p = JSON.parse(localStorage.getItem(CHAVE) || '{}'); return { ordem: p.ordem || [], ocultos: p.ocultos || [], dobrados: p.dobrados || [] }; }
    catch (e) { return { ordem: [], ocultos: [], dobrados: [] }; }
  }
  function gravar(p) { try { localStorage.setItem(CHAVE, JSON.stringify(p)); } catch (e) {} }
  var editando = false;
  function paineis() { var g = document.getElementById('cbGrade'); return g ? [].slice.call(g.querySelectorAll(':scope > .cb-w')) : []; }
  function nomeDe(w) { var h = w.querySelector('h3'); return h ? h.textContent : w.getAttribute('data-w'); }
  function aplicar() {
    var g = document.getElementById('cbGrade'); if (!g) return;
    var p = ler(), ws = paineis(), porId = {};
    ws.forEach(function (w) { porId[w.getAttribute('data-w')] = w; });
    // ordem guardada primeiro; painel novo (que não estava na ordem) vai para o fim na posição padrão
    var ids = p.ordem.filter(function (id) { return porId[id]; });
    ws.forEach(function (w) { var id = w.getAttribute('data-w'); if (ids.indexOf(id) < 0) ids.push(id); });
    ids.forEach(function (id) { g.appendChild(porId[id]); }); // reordena o DOM (a ordem de leitura e de Tab acompanha)
    var visiveis = [];
    ids.forEach(function (id) {
      var w = porId[id], oculto = p.ocultos.indexOf(id) >= 0, dob = p.dobrados.indexOf(id) >= 0;
      w.hidden = oculto; if (!oculto) visiveis.push(w);
      if (dob) w.setAttribute('data-dobrado', ''); else w.removeAttribute('data-dobrado');
      var b = w.querySelector('.cb-w-dobrar');
      if (b) { b.setAttribute('aria-expanded', dob ? 'false' : 'true'); b.setAttribute('aria-label', (dob ? 'Expandir ' : 'Recolher ') + nomeDe(w)); }
      var ed = w.querySelector('.cb-w-edita'); if (ed) ed.hidden = !editando;
    });
    visiveis.forEach(function (w, i) {
      var s = w.querySelector('[data-w-mover="-1"]'), d = w.querySelector('[data-w-mover="1"]');
      if (s) s.disabled = i === 0; if (d) d.disabled = i === visiveis.length - 1;
    });
    var lista = document.getElementById('cbOcultos');
    if (lista) {
      lista.textContent = '';
      p.ocultos.forEach(function (id) {
        if (!porId[id]) return;
        var b = document.createElement('button'); b.type = 'button'; b.className = 'cb-chip'; b.setAttribute('data-w-mostrar', id);
        b.textContent = 'Mostrar ' + nomeDe(porId[id]); lista.appendChild(b);
      });
    }
  }
  function ordemAtual() { return paineis().map(function (w) { return w.getAttribute('data-w'); }); }
  vivo.addEventListener('click', function (ev) {
    var t = ev.target.closest ? ev.target : null; if (!t) return;
    var w = t.closest('.cb-w'); if (!w) return;
    var id = w.getAttribute('data-w'), p = ler();
    if (t.closest('.cb-w-dobrar')) {
      var i = p.dobrados.indexOf(id); if (i >= 0) p.dobrados.splice(i, 1); else p.dobrados.push(id);
      gravar(p); aplicar(); return;
    }
    var mv = t.closest('[data-w-mover]');
    if (mv) {
      var dir = +mv.getAttribute('data-w-mover'), ord = ordemAtual().filter(function (x) { return p.ocultos.indexOf(x) < 0; });
      var pos = ord.indexOf(id), alvo = pos + dir;
      if (alvo < 0 || alvo >= ord.length) return;
      ord.splice(pos, 1); ord.splice(alvo, 0, id);
      p.ordem = ord.concat(p.ocultos); gravar(p); aplicar();
      var mesmo = w.querySelector('[data-w-mover="' + dir + '"]'); (mesmo && !mesmo.disabled ? mesmo : w.querySelector('[data-w-mover="' + (-dir) + '"]')).focus();
      return;
    }
    if (t.closest('[data-w-ocultar]')) {
      if (p.ocultos.indexOf(id) < 0) p.ocultos.push(id);
      p.ordem = ordemAtual(); gravar(p); aplicar();
      var prox = document.querySelector('#cbOcultos [data-w-mostrar="' + id + '"]'); if (prox) prox.focus();
    }
  });
  var painelEd = document.getElementById('cbPersonalizar');
  if (painelEd) painelEd.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-w-mostrar]');
    if (b) { var p = ler(), id = b.getAttribute('data-w-mostrar'); p.ocultos = p.ocultos.filter(function (x) { return x !== id; }); gravar(p); aplicar(); return; }
    if (ev.target.closest('.js-layout-padrao')) { try { localStorage.removeItem(CHAVE); } catch (e) {} location.reload(); }
    if (ev.target.closest('.js-personalizar-fim')) modoEdicao(false);
  });
  var botaoEd = document.querySelector('.js-personalizar');
  function modoEdicao(on) {
    editando = on; corpo.classList.toggle('cb-editando', on);
    if (botaoEd) botaoEd.setAttribute('aria-pressed', on ? 'true' : 'false');
    if (painelEd) painelEd.hidden = !on;
    aplicar(); estadoVivo();
    if (!on && botaoEd) botaoEd.focus();
  }
  if (botaoEd) botaoEd.addEventListener('click', function () { modoEdicao(!editando); });
  aplicar();

  // ---------- Tela Agora: atualização ao vivo (a cada 30 s, só com a aba visível) ----------
  var selo = document.querySelector('.js-vivo'), seloTxt = document.querySelector('.js-vivo-txt');
  var INTERVALO = 30000, timer = null, falhas = 0, ultimaHora = '';
  function hhmm(d) { return ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2); }
  function estadoVivo(est, txt) {
    if (!selo) return;
    if (editando) { est = 'pausado'; txt = 'Atualização pausada enquanto você arruma'; }
    else if (document.hidden) { est = 'pausado'; txt = 'Pausado (aba em segundo plano)'; }
    selo.setAttribute('data-estado', est || 'ok');
    seloTxt.textContent = txt || (ultimaHora ? 'Ao vivo, atualizado às ' + ultimaHora : 'Ao vivo');
  }
  function topo() {
    var raiz = vivo.querySelector('.cb-agora-vivo'); if (!raiz) return;
    var ponto = document.querySelector('.cb-marca-ponto'), e1 = document.querySelector('.js-estado'), e2 = document.querySelector('.js-ciclo');
    if (ponto) ponto.setAttribute('data-saude', raiz.getAttribute('data-saude') || 'sem');
    if (e1) e1.textContent = raiz.getAttribute('data-rotulo') || '';
    if (e2 && raiz.hasAttribute('data-min')) e2.textContent = 'último ciclo há ' + raiz.getAttribute('data-min') + ' min';
  }
  function ocupado() {
    var a = document.activeElement;
    return editando || (a && a !== document.body && vivo.contains(a) && /INPUT|TEXTAREA|SELECT/.test(a.tagName));
  }
  function atualizar() {
    clearTimeout(timer);
    if (document.hidden || ocupado()) { estadoVivo(); agendar(); return; }
    estadoVivo('buscando', 'Atualizando…');
    var antes = {}; [].forEach.call(vivo.querySelectorAll('.cb-fluxo li[data-k]'), function (li) { antes[li.getAttribute('data-k')] = 1; });
    fetch('cerebro.php?aba=agora&parcial=1', { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) {
        if (r.redirected || !r.ok) throw new Error('sessão ou servidor');
        return r.text();
      })
      .then(function (html) {
        if (html.indexOf('cb-agora-vivo') < 0) throw new Error('resposta inesperada');
        var foco = document.activeElement, focoSel = null;
        if (foco && vivo.contains(foco)) {
          var w = foco.closest('.cb-w');
          if (w) focoSel = '.cb-w[data-w="' + w.getAttribute('data-w') + '"] .cb-w-dobrar';
        }
        vivo.innerHTML = html; // HTML gerado pela própria plataforma, já escapado no servidor
        aplicar(); topo();
        var n = 0;
        [].forEach.call(vivo.querySelectorAll('.cb-fluxo li[data-k]'), function (li) {
          if (Object.keys(antes).length && !antes[li.getAttribute('data-k')]) { li.classList.add('cb-novo'); n++; setTimeout(function () { li.classList.remove('cb-novo'); }, 2400); }
        });
        if (focoSel) { var f = vivo.querySelector(focoSel); if (f) f.focus({ preventScroll: true }); }
        falhas = 0; ultimaHora = hhmm(new Date());
        estadoVivo('ok', n ? n + ' evento(s) novo(s), atualizado às ' + ultimaHora : null);
      })
      .catch(function () { falhas++; estadoVivo('erro', 'Sem conexão com o servidor, tentando de novo'); })
      .then(agendar);
  }
  function agendar() { clearTimeout(timer); timer = setTimeout(atualizar, falhas ? Math.min(120000, INTERVALO * (falhas + 1)) : INTERVALO); }
  document.addEventListener('visibilitychange', function () { if (!document.hidden) atualizar(); else estadoVivo(); });
  ultimaHora = hhmm(new Date()); estadoVivo('ok');
  agendar();
})();

// ---------- Núcleo vivo (tela Agora) ----------
// Esfera de rede desenhada em canvas. O comportamento vem SÓ do estado real que o servidor pôs em
// data-atividade (ocioso, executando, aprendendo, aguardando, erro, parado): não simula "pensamento".
// A atualização ao vivo troca o HTML; o laço reencontra o canvas novo sozinho. Pausa com a aba oculta;
// com "reduzir movimento" desenha um quadro parado.
(function () {
  var PERFIS = {
    ocioso:     { cor: [120, 190, 255], vel: .0018, brilho: .85, pulsos: 0,  faisca: 0 },
    executando: { cor: [120, 175, 255], vel: .0042, brilho: 1,   pulsos: 9,  faisca: 0 },
    aprendendo: { cor: [110, 220, 255], vel: .0028, brilho: .9,  pulsos: 3,  faisca: .05 },
    aguardando: { cor: [233, 190, 110], vel: .0016, brilho: .7,  pulsos: 0,  faisca: 0 },
    erro:       { cor: [242, 120, 115], vel: .0014, brilho: .7,  pulsos: 0,  faisca: 0 },
    parado:     { cor: [130, 142, 165], vel: 0,     brilho: .35, pulsos: 0,  faisca: 0 }
  };
  var reduzir = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
  var N = 110, pts = [], arestas = [], i, j;
  for (i = 0; i < N; i++) { // distribuição de Fibonacci na esfera
    var y = 1 - (i / (N - 1)) * 2, r = Math.sqrt(1 - y * y), th = i * 2.399963;
    pts.push({ x: Math.cos(th) * r, y: y, z: Math.sin(th) * r, luz: 0 });
  }
  for (i = 0; i < N; i++) for (j = i + 1; j < N; j++) {
    var dx = pts[i].x - pts[j].x, dy = pts[i].y - pts[j].y, dz = pts[i].z - pts[j].z;
    if (dx * dx + dy * dy + dz * dz < .085) arestas.push([i, j]);
  }
  var tela = null, ctx = null, fig = null, ang = 0, t = 0, pulsos = [], lado = 0, dpr = 1, rodando = false;
  function ligar() {
    var c = document.querySelector('.cb-nucleo-tela');
    if (c === tela) return !!c;
    tela = c; if (!c) return false;
    fig = c.closest('.cb-nucleo'); ctx = c.getContext('2d');
    dpr = Math.min(2, window.devicePixelRatio || 1); lado = c.clientWidth || 300;
    c.width = Math.round(lado * dpr); c.height = Math.round(lado * dpr);
    return true;
  }
  function rgba(c, a) { return 'rgba(' + c[0] + ',' + c[1] + ',' + c[2] + ',' + a.toFixed(3) + ')'; }
  function quadro() {
    var p = PERFIS[(fig && fig.getAttribute('data-atividade')) || 'ocioso'] || PERFIS.ocioso;
    var W = lado, cx = W / 2, cy = W / 2, R = W * .33, c = p.cor;
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0); ctx.clearRect(0, 0, W, W);
    t++; ang += p.vel;
    // halo
    var respira = p === PERFIS.aguardando ? .75 + .25 * Math.sin(t / 40) : 1;
    var g = ctx.createRadialGradient(cx, cy, R * .1, cx, cy, R * 1.55);
    g.addColorStop(0, rgba(c, .32 * p.brilho * respira)); g.addColorStop(.55, rgba(c, .08 * p.brilho)); g.addColorStop(1, rgba(c, 0));
    ctx.fillStyle = g; ctx.fillRect(0, 0, W, W);
    // órbitas
    ctx.lineWidth = 1;
    [[1.38, .3, .35], [1.6, .22, -.5]].forEach(function (o, k) {
      ctx.save(); ctx.translate(cx, cy); ctx.rotate(o[2]);
      ctx.beginPath(); ctx.ellipse(0, 0, R * o[0], R * o[0] * o[1], 0, 0, Math.PI * 2);
      ctx.strokeStyle = rgba(c, .18 * p.brilho); ctx.stroke();
      if (p.vel) { var a = ang * (k ? -2.2 : 3) + k * 2; ctx.beginPath(); ctx.arc(Math.cos(a) * R * o[0], Math.sin(a) * R * o[0] * o[1], 2.2, 0, 7); ctx.fillStyle = rgba(c, .9); ctx.fill(); }
      ctx.restore();
    });
    // projeção
    var ca = Math.cos(ang), sa = Math.sin(ang), inc = .38, ci = Math.cos(inc), si = Math.sin(inc), pr = [];
    for (i = 0; i < N; i++) {
      var q = pts[i], x = q.x * ca + q.z * sa, z = -q.x * sa + q.z * ca, y2 = q.y * ci - z * si, z2 = q.y * si + z * ci;
      var esc = 1 / (1.9 - z2 * .55);
      pr.push({ x: cx + x * R * esc * 1.5, y: cy + y2 * R * esc * 1.5, z: z2 });
      if (p.faisca && Math.random() < p.faisca * .08) q.luz = 1;
      q.luz *= .96;
    }
    ctx.lineWidth = .7;
    arestas.forEach(function (e) {
      var a = pr[e[0]], b = pr[e[1]], prof = (a.z + b.z) / 2;
      ctx.strokeStyle = rgba(c, (.08 + .32 * (prof + 1) / 2) * p.brilho);
      ctx.beginPath(); ctx.moveTo(a.x, a.y); ctx.lineTo(b.x, b.y); ctx.stroke();
    });
    for (i = 0; i < N; i++) {
      var s = pr[i], f = (s.z + 1) / 2, l = pts[i].luz;
      ctx.beginPath(); ctx.arc(s.x, s.y, .7 + f * 1.5 + l * 2.2, 0, 7);
      ctx.fillStyle = l > .05 ? rgba([235, 250, 255], .5 + l * .5) : rgba(c, Math.min(1, (.35 + .75 * f) * p.brilho));
      ctx.fill();
    }
    // pulsos correndo pelas ligações (só quando há tarefa executando de verdade)
    while (pulsos.length < p.pulsos) pulsos.push({ e: arestas[(Math.random() * arestas.length) | 0], k: 0, v: .012 + Math.random() * .02 });
    if (pulsos.length > p.pulsos) pulsos.length = p.pulsos;
    pulsos.forEach(function (u, n) {
      u.k += u.v; if (u.k >= 1) { pulsos[n] = { e: arestas[(Math.random() * arestas.length) | 0], k: 0, v: u.v }; return; }
      var a = pr[u.e[0]], b = pr[u.e[1]], x = a.x + (b.x - a.x) * u.k, y = a.y + (b.y - a.y) * u.k;
      var gg = ctx.createRadialGradient(x, y, 0, x, y, 7); gg.addColorStop(0, 'rgba(240,250,255,.95)'); gg.addColorStop(1, rgba(c, 0));
      ctx.fillStyle = gg; ctx.beginPath(); ctx.arc(x, y, 7, 0, 7); ctx.fill();
    });
  }
  function laco() {
    if (document.hidden) { rodando = false; return; }
    if (ligar()) quadro();
    requestAnimationFrame(laco);
  }
  function iniciar() {
    if (reduzir) { if (ligar()) quadro(); return; }
    if (!rodando) { rodando = true; requestAnimationFrame(laco); }
  }
  document.addEventListener('visibilitychange', function () { if (!document.hidden) iniciar(); });
  if (reduzir) { // sem laço: redesenha quando a atualização ao vivo troca o canvas
    var alvo = document.getElementById('cbAgora') || document.body;
    new MutationObserver(function () { if (ligar()) quadro(); }).observe(alvo, { childList: true, subtree: true });
  }
  if (document.querySelector('.cb-nucleo-tela')) iniciar();
})();

// Fechar vendas: copiar a resposta sugerida (o texto vem do campo; nada é montado com innerHTML)
document.addEventListener('click', function (ev) {
  var b = ev.target.closest && ev.target.closest('[data-copiar]');
  if (!b) return;
  var campo = document.getElementById(b.getAttribute('data-copiar'));
  if (!campo) return;
  var txt = campo.value, antes = b.textContent;
  var ok = function () { b.textContent = 'Copiado'; setTimeout(function () { b.textContent = antes; }, 1600); };
  if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(txt).then(ok, function () { campo.select(); document.execCommand('copy'); ok(); });
  else { campo.select(); document.execCommand('copy'); ok(); }
});
