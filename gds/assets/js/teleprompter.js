// Teleprompter do Jarvis (admin/teleprompter.php).
// Rola o texto na velocidade escolhida em palavras por minuto, com linha de leitura perto da câmera.
// Gravação opcional pela câmera frontal: tudo fica no aparelho (MediaRecorder → arquivo para baixar).
(function () {
  var dados = JSON.parse(document.getElementById('tpDados').textContent);
  var corpo = document.body, palco = document.getElementById('tpPalco'), texto = document.getElementById('tpTexto');
  var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
  var CHAVE = 'gds-tp', pref = { wpm: 140, fonte: innerWidth < 700 ? 34 : 44, espelho: false, marcas: true, conta: true, guia: 30, largura: 100 };
  try { var s = JSON.parse(localStorage.getItem(CHAVE) || '{}'); for (var k in s) if (k in pref) pref[k] = s[k]; } catch (e) {}
  function gravarPref() { try { localStorage.setItem(CHAVE, JSON.stringify(pref)); } catch (e) {} }

  // ---------- montar o texto (só textContent: o texto vem do banco/IA) ----------
  var palavras = 0;
  function montar(t) {
    texto.textContent = ''; palavras = 0;
    var blocos = String(t || '').replace(/\r/g, '').split(/\n\s*\n/);
    blocos.forEach(function (b) {
      var linhas = b.split('\n'), fala = [];
      linhas.forEach(function (l) {
        if (/^\s*##/.test(l)) {
          if (fala.length) { par(fala.join(' ')); fala = []; }
          var m = document.createElement('div'); m.className = 'tp-marca'; m.textContent = l.replace(/^\s*#+\s*/, ''); texto.appendChild(m);
        } else if (l.trim()) fala.push(l.trim());
      });
      if (fala.length) par(fala.join(' '));
    });
    if (!palavras) { var v = document.createElement('p'); v.className = 'tp-vazio'; v.textContent = 'Este roteiro não tem fala. Toque em "Ajustar texto" para escrever o que você vai dizer.'; texto.appendChild(v); }
    else { var f = document.createElement('p'); f.className = 'tp-fim'; f.textContent = 'Fim do roteiro.'; texto.appendChild(f); }
    medir();
  }
  function par(t) {
    var p = document.createElement('p');
    t.split(/(\[[^\]]{1,200}\])/).forEach(function (pedaco) {
      if (!pedaco) return;
      if (/^\[.*\]$/.test(pedaco)) { var s = document.createElement('span'); s.className = 'tp-lacuna'; s.textContent = pedaco; p.appendChild(s); }
      else p.appendChild(document.createTextNode(pedaco));
    });
    palavras += (t.match(/\S+/g) || []).length;
    texto.appendChild(p);
  }

  // ---------- medidas e rolagem ----------
  var pos = 0, maxPos = 0, pxPorPalavra = 1, rodando = false, ultimo = 0;
  function medir() {
    var alt = 0;
    [].forEach.call(texto.querySelectorAll('p:not(.tp-fim)'), function (p) { alt += p.offsetHeight; });
    pxPorPalavra = palavras ? Math.max(1, alt / palavras) : 1;
    var fim = texto.querySelector('.tp-fim');
    maxPos = fim ? Math.max(0, fim.offsetTop - texto.querySelector(':first-child').offsetTop) : 0;
    if (pos > maxPos) pos = maxPos;
    desenhar();
  }
  function pxPorSeg() { return pref.wpm / 60 * pxPorPalavra; }
  function desenhar() {
    texto.style.transform = 'translate3d(0,' + (-pos).toFixed(1) + 'px,0)';
    document.getElementById('tpProg').style.width = (maxPos ? pos / maxPos * 100 : 0) + '%';
    var resta = Math.max(0, (maxPos - pos) / pxPorSeg()), total = maxPos / pxPorSeg();
    document.getElementById('tpTempo').textContent = palavras ? 'faltam ' + mmss(resta) + ' de ' + mmss(total) : '—';
  }
  function mmss(s) { s = Math.round(s); return Math.floor(s / 60) + ':' + ('0' + s % 60).slice(-2); }
  function quadro(t) {
    if (!rodando) return;
    var dt = ultimo ? Math.min(.1, (t - ultimo) / 1000) : 0; ultimo = t;
    pos += pxPorSeg() * dt;
    if (pos >= maxPos) { pos = maxPos; desenhar(); pausar(); avisar('Chegou ao fim.' + (gravador ? ' Toque em parar para encerrar a gravação.' : '')); return; }
    desenhar(); requestAnimationFrame(quadro);
  }

  // ---------- tocar / pausar ----------
  var contando = null, trava = null, timerBarra = null;
  function tocar(semContagem) {
    if (rodando || contando || !palavras) return;
    if (pos >= maxPos) pos = 0;
    var comecar = function () { rodando = true; ultimo = 0; corpo.classList.add('rodando'); rotuloPlay(); manterAcesa(); esconderBarraDepois(); requestAnimationFrame(quadro); };
    if (!pref.conta || semContagem) return comecar();
    var n = 3, el = document.getElementById('tpContagem'); el.hidden = false; el.textContent = n;
    contando = setInterval(function () { n--; if (n > 0) el.textContent = n; else { clearInterval(contando); contando = null; el.hidden = true; comecar(); } }, 800);
  }
  function pausar() {
    if (contando) { clearInterval(contando); contando = null; document.getElementById('tpContagem').hidden = true; }
    rodando = false; corpo.classList.remove('rodando', 'barra-oculta'); rotuloPlay();
    if (trava) { trava.release().catch(function () {}); trava = null; }
  }
  function alternar() { if (rodando || contando) pausar(); else tocar(); }
  function rotuloPlay() { document.querySelector('.js-tp-play').setAttribute('aria-label', rodando ? 'Pausar (espaço)' : 'Começar a rolar (espaço)'); }
  function manterAcesa() { if ('wakeLock' in navigator && !trava) navigator.wakeLock.request('screen').then(function (l) { trava = l; }).catch(function () {}); }
  document.addEventListener('visibilitychange', function () { if (!document.hidden && rodando) { trava = null; manterAcesa(); } });
  function esconderBarraDepois() { clearTimeout(timerBarra); corpo.classList.remove('barra-oculta'); timerBarra = setTimeout(function () { if (rodando) corpo.classList.add('barra-oculta'); }, 2500); }

  // ---------- preferências aplicadas ----------
  function aplicar() {
    corpo.style.setProperty('--tp-fonte', pref.fonte + 'px');
    corpo.style.setProperty('--tp-guia', pref.guia + 'vh');
    corpo.style.setProperty('--tp-largura', pref.largura + '%');
    palco.classList.toggle('espelho', !!pref.espelho);
    palco.classList.toggle('sem-marcas', !pref.marcas);
    document.getElementById('tpVel').textContent = pref.wpm;
    document.getElementById('tpEspelho').checked = !!pref.espelho;
    document.getElementById('tpMarcas').checked = !!pref.marcas;
    document.getElementById('tpConta').checked = !!pref.conta;
    document.getElementById('tpGuia').value = String(pref.guia);
    document.getElementById('tpLargura').value = String(pref.largura);
    var antes = maxPos ? pos / maxPos : 0;
    requestAnimationFrame(function () { medir(); pos = antes * maxPos; desenhar(); });
  }
  function mudar(k, v) { pref[k] = v; gravarPref(); aplicar(); }

  // ---------- controles ----------
  document.querySelector('.js-tp-play').addEventListener('click', alternar);
  document.querySelector('.js-tp-inicio').addEventListener('click', function () { pausar(); pos = 0; desenhar(); });
  [].forEach.call(document.querySelectorAll('.js-tp-vel'), function (b) { b.addEventListener('click', function () { mudar('wpm', Math.max(60, Math.min(260, pref.wpm + +b.getAttribute('data-d')))); }); });
  [].forEach.call(document.querySelectorAll('.js-tp-fonte'), function (b) { b.addEventListener('click', function () { mudar('fonte', Math.max(22, Math.min(96, pref.fonte + +b.getAttribute('data-d')))); }); });
  document.getElementById('tpEspelho').addEventListener('change', function () { mudar('espelho', this.checked); });
  document.getElementById('tpMarcas').addEventListener('change', function () { mudar('marcas', this.checked); });
  document.getElementById('tpConta').addEventListener('change', function () { mudar('conta', this.checked); });
  document.getElementById('tpGuia').addEventListener('change', function () { mudar('guia', +this.value); });
  document.getElementById('tpLargura').addEventListener('change', function () { mudar('largura', +this.value); });
  document.querySelector('.js-tp-tela-cheia').addEventListener('click', function () {
    if (document.fullscreenElement) document.exitFullscreen(); else if (document.documentElement.requestFullscreen) document.documentElement.requestFullscreen().catch(function () {});
  });
  document.addEventListener('click', function (ev) { var m = document.querySelector('details.tp-mais[open]'); if (m && !m.contains(ev.target)) m.removeAttribute('open'); });

  // toque no palco: pausa/continua; arrastar: ajusta a posição (mesmo rolando)
  var arrasto = null;
  palco.addEventListener('pointerdown', function (ev) { arrasto = { y: ev.clientY, pos: pos, mexeu: false }; palco.setPointerCapture(ev.pointerId); });
  palco.addEventListener('pointermove', function (ev) {
    if (!arrasto) return; var d = arrasto.y - ev.clientY;
    if (Math.abs(d) > 6) arrasto.mexeu = true;
    if (arrasto.mexeu) { pos = Math.max(0, Math.min(maxPos, arrasto.pos + d * (pref.espelho ? 1 : 1))); desenhar(); }
  });
  palco.addEventListener('pointerup', function () { if (arrasto && !arrasto.mexeu) { if (rodando) { if (corpo.classList.contains('barra-oculta')) esconderBarraDepois(); else pausar(); } else tocar(); } arrasto = null; });
  palco.addEventListener('pointercancel', function () { arrasto = null; });
  palco.addEventListener('wheel', function (ev) { ev.preventDefault(); pos = Math.max(0, Math.min(maxPos, pos + ev.deltaY)); desenhar(); }, { passive: false });
  document.getElementById('tpBarra').addEventListener('pointerdown', function () { if (rodando) esconderBarraDepois(); });

  document.addEventListener('keydown', function (ev) {
    if (document.querySelector('dialog[open]') || /INPUT|TEXTAREA|SELECT/.test((ev.target || {}).tagName || '')) return;
    if (ev.key === ' ' || ev.key === 'k') { ev.preventDefault(); alternar(); }
    else if (ev.key === 'ArrowUp') { ev.preventDefault(); mudar('wpm', Math.min(260, pref.wpm + 10)); }
    else if (ev.key === 'ArrowDown') { ev.preventDefault(); mudar('wpm', Math.max(60, pref.wpm - 10)); }
    else if (ev.key === '+' || ev.key === '=') mudar('fonte', Math.min(96, pref.fonte + 4));
    else if (ev.key === '-') mudar('fonte', Math.max(22, pref.fonte - 4));
    else if (ev.key === 'Home') { pausar(); pos = 0; desenhar(); }
    else if (ev.key === 'PageDown') { pos = Math.min(maxPos, pos + palco.clientHeight * .6); desenhar(); }
    else if (ev.key === 'PageUp') { pos = Math.max(0, pos - palco.clientHeight * .6); desenhar(); }
  });
  var tRes; window.addEventListener('resize', function () { clearTimeout(tRes); tRes = setTimeout(function () { var a = maxPos ? pos / maxPos : 0; medir(); pos = a * maxPos; desenhar(); }, 150); });

  // ---------- avisos ----------
  var aviso = document.getElementById('tpAviso'), tAviso;
  function avisar(t) { aviso.textContent = t; aviso.hidden = false; corpo.classList.remove('barra-oculta'); clearTimeout(tAviso); tAviso = setTimeout(function () { aviso.hidden = true; }, 6000); }

  // ---------- ajustar texto ----------
  var dlg = document.getElementById('tpEditar'), area = document.getElementById('tpEditarTexto'), msg = document.getElementById('tpEditarMsg');
  document.querySelector('.js-tp-editar').addEventListener('click', function () { pausar(); area.value = dados.texto; msg.textContent = dados.ajustado ? 'Este texto já foi ajustado por você.' : ''; dlg.showModal(); area.focus(); });
  document.querySelector('.js-tp-fechar').addEventListener('click', function () { dlg.close(); });
  function enviar(acao, t) {
    var fd = new FormData(); fd.append('csrf_token', csrf); fd.append('acao', acao); fd.append('id', dados.id); if (t !== undefined) fd.append('texto', t);
    msg.textContent = 'Salvando…';
    return fetch('teleprompter.php?id=' + dados.id, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (r) {
        if (!r.ok) throw new Error(r.erro || 'erro');
        dados.texto = r.texto; dados.ajustado = r.ajustado; pos = 0; montar(dados.texto); dlg.close();
        avisar(r.ajustado ? 'Texto salvo.' : 'Voltou ao texto do roteiro.');
      })
      .catch(function (e) { msg.textContent = 'Não consegui salvar: ' + (e.message === 'erro' ? 'tente de novo.' : e.message); });
  }
  document.querySelector('.js-tp-salvar').addEventListener('click', function () { enviar('salvar_texto', area.value); });
  document.querySelector('.js-tp-restaurar').addEventListener('click', function () { enviar('restaurar_texto'); });

  // ---------- câmera e gravação (só no aparelho) ----------
  var video = document.getElementById('tpCamera'), btCam = document.querySelector('.js-tp-camera'), btGrav = document.querySelector('.js-tp-gravar');
  var fluxo = null, gravador = null, pedacos = [], inicioRec = 0, tRec = null, urlVideo = null;
  var pol = document.permissionsPolicy || document.featurePolicy;
  var camBloqueada = !!(pol && pol.allowsFeature && !pol.allowsFeature('camera'));
  var semSuporte = !(navigator.mediaDevices && navigator.mediaDevices.getUserMedia && window.MediaRecorder);
  if (camBloqueada || semSuporte) {
    btCam.setAttribute('aria-disabled', 'true'); btCam.classList.add('indisponivel');
    btCam.title = camBloqueada ? 'A câmera está desligada na configuração de segurança do site.' : 'Este navegador não grava vídeo.';
  }
  function tipoVideo() {
    var t = ['video/mp4;codecs=avc1.42E01E,mp4a.40.2', 'video/mp4', 'video/webm;codecs=vp9,opus', 'video/webm;codecs=vp8,opus', 'video/webm'];
    for (var i = 0; i < t.length; i++) if (MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(t[i])) return t[i];
    return '';
  }
  function ligarCamera() {
    if (btCam.getAttribute('aria-disabled') === 'true') { avisar(btCam.title + (camBloqueada ? ' Peça para liberar a câmera nesta página.' : ' Use o Chrome ou o Safari atualizados.')); return; }
    if (fluxo) { desligarCamera(); return; }
    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 1080 }, height: { ideal: 1920 } }, audio: { echoCancellation: true, noiseSuppression: true } })
      .then(function (f) {
        fluxo = f; video.srcObject = f; video.hidden = false; video.play().catch(function () {});
        palco.classList.add('com-camera'); btGrav.hidden = false; btCam.querySelector('span').textContent = 'Desligar câmera'; btCam.setAttribute('aria-label', 'Desligar a câmera');
        if (pref.guia > 30) mudar('guia', 18); // texto perto da lente
        avisar('Câmera ligada. Toque em Gravar: a contagem começa, a gravação e a rolagem andam juntas.');
      })
      .catch(function (e) { avisar(e && e.name === 'NotAllowedError' ? 'Você não permitiu a câmera. Libere nas permissões do navegador e tente de novo.' : 'Não consegui abrir a câmera neste aparelho.'); });
  }
  function desligarCamera() {
    if (gravador) pararGravacao();
    if (fluxo) fluxo.getTracks().forEach(function (t) { t.stop(); });
    fluxo = null; video.srcObject = null; video.hidden = true; palco.classList.remove('com-camera'); btGrav.hidden = true; btCam.querySelector('span').textContent = 'Câmera'; btCam.setAttribute('aria-label', 'Ligar a câmera para gravar');
  }
  function gravar() {
    if (gravador) { pararGravacao(); return; }
    if (!fluxo) return;
    pausar(); pos = 0; desenhar(); pedacos = [];
    var tipo = tipoVideo();
    var origem = fluxoParaGravar();
    try { gravador = tipo ? new MediaRecorder(origem, { mimeType: tipo, videoBitsPerSecond: 6000000 }) : new MediaRecorder(origem); }
    catch (e) { avisar('Este navegador não conseguiu iniciar a gravação.'); gravador = null; return; }
    gravador.ondataavailable = function (ev) { if (ev.data && ev.data.size) pedacos.push(ev.data); };
    gravador.onstop = mostrarVideo;
    var comecar = function () {
      gravador.start(1000); inicioRec = Date.now(); btGrav.classList.add('gravando'); btGrav.querySelector('span').textContent = 'Parar';
      var rec = document.getElementById('tpRec'); rec.hidden = false;
      tRec = setInterval(function () { rec.querySelector('span').textContent = mmss((Date.now() - inicioRec) / 1000); }, 500);
      tocar(true);
    };
    if (pref.conta) { // a contagem fica fora do vídeo
      var n = 3, el = document.getElementById('tpContagem'); el.hidden = false; el.textContent = n;
      contando = setInterval(function () { n--; if (n > 0) el.textContent = n; else { clearInterval(contando); contando = null; el.hidden = true; comecar(); } }, 800);
    } else comecar();
  }
  // Se a câmera entregar a imagem deitada, grava por um canvas cortado em 9:16 para o arquivo sair vertical (Reels/TikTok).
  var desenhoRec = 0;
  function fluxoParaGravar() {
    var vt = fluxo.getVideoTracks()[0], c = vt && vt.getSettings ? vt.getSettings() : {};
    var w = c.width || video.videoWidth, h = c.height || video.videoHeight;
    if (!w || !h || h >= w || !HTMLCanvasElement.prototype.captureStream) return fluxo; // já é vertical: grava direto
    var H = Math.min(h, 1280), W = Math.round(H * 9 / 16), sw = Math.round(h * 9 / 16), sx = Math.round((w - sw) / 2);
    var cv = document.createElement('canvas'); cv.width = W; cv.height = H;
    var cx = cv.getContext('2d');
    (function pinta() { cx.drawImage(video, sx, 0, sw, h, 0, 0, W, H); desenhoRec = requestAnimationFrame(pinta); })();
    var saida = cv.captureStream(30);
    fluxo.getAudioTracks().forEach(function (t) { saida.addTrack(t); });
    return saida;
  }
  function pararGravacao() {
    cancelAnimationFrame(desenhoRec);
    pausar(); clearInterval(tRec); document.getElementById('tpRec').hidden = true;
    btGrav.classList.remove('gravando'); btGrav.querySelector('span').textContent = 'Gravar';
    if (gravador && gravador.state !== 'inactive') gravador.stop(); else gravador = null;
  }
  function mostrarVideo() {
    var tipo = (gravador && gravador.mimeType) || 'video/webm'; gravador = null;
    if (!pedacos.length) { avisar('A gravação ficou vazia. Tente de novo.'); return; }
    if (urlVideo) URL.revokeObjectURL(urlVideo);
    var blob = new Blob(pedacos, { type: tipo }); urlVideo = URL.createObjectURL(blob);
    var d = new Date(), ext = /mp4/.test(tipo) ? 'mp4' : 'webm';
    var nome = 'roteiro-' + dados.id + '-' + d.getFullYear() + ('0' + (d.getMonth() + 1)).slice(-2) + ('0' + d.getDate()).slice(-2) + '-' + ('0' + d.getHours()).slice(-2) + ('0' + d.getMinutes()).slice(-2) + '.' + ext;
    var a = document.getElementById('tpBaixar'); a.href = urlVideo; a.download = nome;
    document.getElementById('tpVideoPrevia').src = urlVideo;
    document.getElementById('tpVideoAviso').hidden = ext !== 'webm';
    arquivoVideo = null;
    try { arquivoVideo = new File([blob], nome, { type: tipo.split(';')[0] }); } catch (e) {}
    document.getElementById('tpCompartilhar').hidden = !(arquivoVideo && navigator.canShare && navigator.canShare({ files: [arquivoVideo] }));
    document.getElementById('tpVideo').showModal();
  }
  var arquivoVideo = null;
  document.getElementById('tpCompartilhar').addEventListener('click', function () {
    if (!arquivoVideo) return;
    navigator.share({ files: [arquivoVideo] }).catch(function (e) { if (e && e.name !== 'AbortError') document.getElementById('tpBaixar').click(); });
  });
  btCam.addEventListener('click', ligarCamera);
  btGrav.addEventListener('click', gravar);
  document.querySelector('.js-tp-video-fechar').addEventListener('click', function () { document.getElementById('tpVideoPrevia').pause(); document.getElementById('tpVideo').close(); pos = 0; desenhar(); });
  window.addEventListener('beforeunload', function (ev) { if (gravador || (urlVideo && document.getElementById('tpVideo').open)) { ev.preventDefault(); ev.returnValue = ''; } });
  window.addEventListener('pagehide', function () { if (fluxo) fluxo.getTracks().forEach(function (t) { t.stop(); }); });

  montar(dados.texto);
  aplicar();
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(medir);
})();
