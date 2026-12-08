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
