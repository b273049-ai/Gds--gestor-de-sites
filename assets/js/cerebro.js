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
  document.addEventListener('keydown', function (ev) {
    if ((ev.ctrlKey || ev.metaKey) && !ev.altKey && (ev.key === 'k' || ev.key === 'K')) {
      ev.preventDefault();
      if (cop && cop.open) fechar(cop); else { abrir(cop); var t = document.getElementById('cbCopTexto'); if (t) t.focus(); rolarLog(); }
    }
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
