// App do painel (celular/Android): registra o service worker da plataforma (/gds-sw.js), que só mostra
// um aviso amigável quando falta internet — ele NÃO guarda páginas do painel (nenhum dado fica no aparelho).
(function () {
  if ('serviceWorker' in navigator && location.protocol === 'https:') {
    window.addEventListener('load', function () { navigator.serviceWorker.register('/gds-sw.js', { scope: '/' }).catch(function () {}); });
  }
  // Dentro do app instalado: marca o <html> para o CSS (ex.: respeitar a área do entalhe da tela)
  var app = (window.matchMedia && matchMedia('(display-mode: standalone)').matches) || document.referrer.indexOf('android-app://') === 0;
  if (app) document.documentElement.classList.add('gds-app');
})();
// Barra lateral recolhida no computador: preferência do aparelho (localStorage); o <head> aplica antes de desenhar.
(function () {
  var raiz = document.documentElement;
  function marcar() {
    var rec = raiz.classList.contains('sidebar-recolhida');
    [].forEach.call(document.querySelectorAll('.js-sidebar-recolher'), function (b) {
      b.setAttribute('aria-pressed', rec ? 'true' : 'false');
      var t = rec ? 'Expandir menu lateral' : 'Recolher menu lateral';
      b.setAttribute('aria-label', t); b.title = t;
    });
  }
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest && ev.target.closest('.js-sidebar-recolher');
    if (!b) return;
    var rec = !raiz.classList.contains('sidebar-recolhida');
    raiz.classList.toggle('sidebar-recolhida', rec);
    try { localStorage.setItem('gds-sidebar', rec ? '1' : '0'); } catch (e) {}
    marcar();
  });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', marcar); else marcar();
})();
// Paleta de comandos (Ctrl+K ou a busca da barra superior): lista as telas do menu do próprio papel e algumas
// ações. Só navega para links que já estão no menu desta sessão. Busca sem acento; teclado completo.
(function () {
  var d = document.getElementById('gdsPaleta'); if (!d) return;
  var campo = document.getElementById('gdsPaletaBusca'), lista = document.getElementById('gdsPaletaLista');
  var itens = [], sel = 0;
  function norm(t) { return String(t || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); }
  function montar() {
    itens = []; var grupo = '';
    [].forEach.call(document.querySelectorAll('.sidebar nav > *'), function (el) {
      if (el.classList.contains('sidebar-grupo')) { grupo = el.textContent.trim(); return; }
      var links = el.tagName === 'A' ? [el] : [].slice.call(el.querySelectorAll('a[href]'));
      links.forEach(function (a) {
        var t = (a.textContent || a.title || '').trim(); if (!t) return;
        itens.push({ t: t, g: grupo, href: a.getAttribute('href'), ico: a.querySelector('svg') ? a.querySelector('svg').outerHTML : '' });
      });
    });
    var j = document.querySelector('.js-topo-jarvis');
    if (j) itens.push({ t: 'Perguntar ao ' + j.textContent.trim(), g: 'Ação', acao: 'jarvis', href: j.getAttribute('href'), ico: j.querySelector('svg') ? j.querySelector('svg').outerHTML : '' });
    itens.push({ t: 'Recolher ou expandir o menu lateral', g: 'Ação', acao: 'recolher' });
    itens.push({ t: 'Sair da conta', g: 'Ação', href: '/logout.php' });
  }
  function filtrados() {
    var q = norm(campo.value).trim();
    if (!q) return itens;
    return itens.filter(function (i) { return norm(i.t + ' ' + i.g).indexOf(q) >= 0; })
      .sort(function (a, b) { return norm(a.t).indexOf(q) - norm(b.t).indexOf(q); });
  }
  function desenhar() {
    var fs = filtrados(); lista.textContent = ''; if (sel >= fs.length) sel = Math.max(0, fs.length - 1);
    if (!fs.length) { var v = document.createElement('li'); v.className = 'paleta-vazio'; v.textContent = 'Nada encontrado. Tente outro nome de tela.'; lista.appendChild(v); return; }
    fs.forEach(function (i, k) {
      var li = document.createElement('li'), el = document.createElement(i.acao ? 'button' : 'a');
      if (!i.acao) el.href = i.href; else el.type = 'button';
      el.id = 'gdsP' + k; el.setAttribute('role', 'option'); el.setAttribute('aria-selected', k === sel ? 'true' : 'false'); el.tabIndex = -1;
      if (i.ico) el.insertAdjacentHTML('beforeend', i.ico); // SVG do próprio menu (marcação da plataforma)
      var s = document.createElement('span'); s.textContent = i.t; el.appendChild(s);
      if (i.g) { var g = document.createElement('small'); g.textContent = i.g; el.appendChild(g); }
      el.addEventListener('click', function (ev) { if (i.acao) { ev.preventDefault(); executar(i); } });
      el.addEventListener('mousemove', function () { if (sel !== k) { sel = k; marcar(); } });
      li.appendChild(el); lista.appendChild(li);
    });
    campo.setAttribute('aria-activedescendant', 'gdsP' + sel);
  }
  function marcar() {
    [].forEach.call(lista.querySelectorAll('[role="option"]'), function (o, k) { o.setAttribute('aria-selected', k === sel ? 'true' : 'false'); if (k === sel) o.scrollIntoView({ block: 'nearest' }); });
    campo.setAttribute('aria-activedescendant', 'gdsP' + sel);
  }
  function executar(i) {
    if (i.acao === 'recolher') { fechar(); var b = document.querySelector('.js-sidebar-recolher'); if (b && getComputedStyle(b).display !== 'none') b.click(); else document.body.classList.toggle('sidebar-aberta'); return; }
    if (i.acao === 'jarvis') {
      var cop = document.getElementById('cbCopiloto'); // no Cérebro, abre a conversa ali mesmo
      if (cop && cop.showModal) { fechar(); cop.showModal(); var t = document.getElementById('cbCopTexto'); if (t) t.focus(); return; }
    }
    if (i.href) location.href = i.href;
  }
  function abrir() { montar(); campo.value = ''; sel = 0; desenhar(); if (!d.open) d.showModal(); campo.focus(); }
  function fechar() { if (d.open) d.close(); }
  campo.addEventListener('input', function () { sel = 0; desenhar(); });
  campo.addEventListener('keydown', function (ev) {
    var n = lista.querySelectorAll('[role="option"]').length;
    if (ev.key === 'ArrowDown') { ev.preventDefault(); sel = n ? (sel + 1) % n : 0; marcar(); }
    else if (ev.key === 'ArrowUp') { ev.preventDefault(); sel = n ? (sel - 1 + n) % n : 0; marcar(); }
    else if (ev.key === 'Enter') { ev.preventDefault(); var i = filtrados()[sel]; if (i) executar(i); }
  });
  d.addEventListener('click', function (ev) { if (ev.target === d) fechar(); });
  document.addEventListener('click', function (ev) { if (ev.target.closest && ev.target.closest('.js-paleta-abrir')) abrir(); });
  document.addEventListener('keydown', function (ev) {
    if ((ev.ctrlKey || ev.metaKey) && !ev.altKey && (ev.key === 'k' || ev.key === 'K')) { ev.preventDefault(); if (d.open) fechar(); else abrir(); }
  });
  // página fora do menu (ex.: editar empresa): a barra superior usa o título da aba
  var pg = document.querySelector('.js-topo-pagina');
  if (pg && !pg.textContent.trim()) pg.textContent = (document.title.split(/\s[-·|]\s/)[0] || '').trim();
  // menu da conta fecha ao clicar fora
  document.addEventListener('click', function (ev) { [].forEach.call(document.querySelectorAll('details.topo-menu[open]'), function (m) { if (!m.contains(ev.target)) m.removeAttribute('open'); }); });
})();
// Tabela com rolagem lateral precisa receber foco pelo teclado (para rolar com as setas)
(function () {
  function marcar() {
    [].forEach.call(document.querySelectorAll('.tabela-wrap'), function (w) {
      if (w.scrollWidth > w.clientWidth + 1) { if (!w.hasAttribute('tabindex')) { w.tabIndex = 0; w.setAttribute('role', 'region'); w.setAttribute('aria-label', 'Tabela (role para o lado para ver tudo)'); } }
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', marcar); else marcar();
  window.addEventListener('resize', function () { clearTimeout(marcar.t); marcar.t = setTimeout(marcar, 200); });
})();
