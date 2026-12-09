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
