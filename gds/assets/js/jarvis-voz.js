/* ============================================================
   JARVIS — tela de voz (Admin → Jarvis → Conversa). JS puro, sem bibliotecas.
   - Ativação: o navegador só deixa falar depois de um toque; a tela de ativação faz isso e o Jarvis
     cumprimenta com o resumo do dia (ação "briefing").
   - Ouvir: toque no núcleo ou no microfone, segure ESPAÇO no computador, ou diga o nome dele
     (opcional). Falar: voz do próprio aparelho, frase a frase, com a legenda acompanhando.
   - Conversa contínua: depois de responder ele volta a ouvir; quando ele faz uma pergunta e você
     falou por voz, ele já espera a sua resposta ("sim", "pode", "não").
   - Segurança: tudo o que vem do servidor vai para a tela com textContent; link só de tela do painel.
   ============================================================ */
(function () {
  'use strict';
  var $ = function (id) { return document.getElementById(id); };
  var raiz = $('jvz'); if (!raiz) return;
  var CSRF = document.querySelector('meta[name="csrf-token"]').content;
  var CFG = JSON.parse($('jvCfg').textContent);
  var reduzir = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
  var LINK_OK = /^[a-z_]+\.php([?#][a-zA-Z0-9_=&%#.\-]*)?$/;
  var loc = {
    get: function (k, d) { try { var v = localStorage.getItem('jvz_' + k); return v === null ? d : v; } catch (e) { return d; } },
    set: function (k, v) { try { localStorage.setItem('jvz_' + k, v); } catch (e) {} }
  };
  var ses = {
    get: function (k) { try { return sessionStorage.getItem('jvz_' + k); } catch (e) { return null; } },
    set: function (k, v) { try { sessionStorage.setItem('jvz_' + k, v); } catch (e) {} }
  };

  var estado = 'parado', ocupado = false, ultimaPorVoz = false;
  var vozLigada = loc.get('voz', CFG.voz ? '1' : '0') === '1';
  var continua = loc.get('continua', '0') === '1';
  var acordar = loc.get('acordar', '0') === '1';
  var temFala = 'speechSynthesis' in window;
  var Rec = window.SpeechRecognition || window.webkitSpeechRecognition;

  // ---------- estado visual ----------
  var ROT = { parado: 'EM ESPERA', ouvindo: 'OUVINDO…', pensando: 'PROCESSANDO…', falando: 'FALANDO', vigia: 'DIGA "' + CFG.nome.toUpperCase() + '"' };
  function setEstado(e) { estado = e; raiz.setAttribute('data-estado', e === 'vigia' ? 'parado' : e); $('jvzEstado').textContent = ROT[e] || ''; }

  // ---------- onda ao redor do núcleo (canvas) ----------
  var cv = $('jvzOnda'), cx = cv.getContext('2d'), pulso = 0, ang = 0, N = 120, ruido = new Array(N).fill(0);
  function tamanho() { var r = cv.getBoundingClientRect(), d = Math.min(window.devicePixelRatio || 1, 2); cv.width = r.width * d; cv.height = r.height * d; }
  function desenhar() {
    var w = cv.width, h = cv.height; if (!w) return;
    cx.clearRect(0, 0, w, h);
    var R = w * 0.335, base = w * 0.012;
    var amp = { parado: 0.015, vigia: 0.02, ouvindo: 0.05, pensando: 0.03, falando: 0.03 }[estado] || 0.015;
    if (estado === 'ouvindo' || estado === 'falando') pulso = Math.max(0, pulso * 0.92);
    ang += estado === 'pensando' ? 0.06 : 0.004;
    for (var i = 0; i < N; i++) {
      ruido[i] = ruido[i] * 0.8 + Math.random() * 0.2;
      var a = (i / N) * Math.PI * 2 + ang;
      var foco = estado === 'pensando' ? Math.max(0, Math.cos((i / N) * Math.PI * 2 - ang * 3)) : 1;
      var l = base + w * (amp + pulso * 0.09) * ruido[i] * (estado === 'pensando' ? foco * 2 : 1);
      var x1 = w / 2 + Math.cos(a) * R, y1 = h / 2 + Math.sin(a) * R, x2 = w / 2 + Math.cos(a) * (R + l), y2 = h / 2 + Math.sin(a) * (R + l);
      cx.strokeStyle = estado === 'ouvindo' ? 'rgba(167,139,250,' + (0.35 + ruido[i] * 0.6) + ')' : 'rgba(94,231,255,' + (0.25 + ruido[i] * 0.6 * (estado === 'pensando' ? foco : 1)) + ')';
      cx.lineWidth = w * 0.004; cx.lineCap = 'round';
      cx.beginPath(); cx.moveTo(x1, y1); cx.lineTo(x2, y2); cx.stroke();
    }
  }
  function laco() { if (!document.hidden) desenhar(); requestAnimationFrame(laco); }
  tamanho(); window.addEventListener('resize', function () { tamanho(); if (reduzir) desenhar(); });
  if (reduzir) desenhar(); else requestAnimationFrame(laco);

  // ---------- sons discretos (sintetizados, sem arquivo) ----------
  var actx = null;
  function som(tipo) {
    if (!vozLigada) return;
    try {
      actx = actx || new (window.AudioContext || window.webkitAudioContext)();
      var o = actx.createOscillator(), g = actx.createGain(), t = actx.currentTime;
      var f = { on: [520, 880], off: [760, 420], ok: [660, 990] }[tipo] || [600, 600];
      o.type = 'sine'; o.frequency.setValueAtTime(f[0], t); o.frequency.exponentialRampToValueAtTime(f[1], t + 0.12);
      g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(0.05, t + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, t + 0.18);
      o.connect(g); g.connect(actx.destination); o.start(t); o.stop(t + 0.2);
    } catch (e) {}
  }

  // ---------- registro (chat de apoio) ----------
  var msgs = $('jvzMsgs');
  function addMsg(papel, texto, fonte, cartoes) {
    var d = document.createElement('div'); d.className = 'jvz-m ' + papel; d.textContent = texto;
    (cartoes || []).forEach(function (c) {
      if (!c.itens || !c.itens.length) return;
      var box = document.createElement('div'); box.className = 'card';
      var b = document.createElement('b'); b.textContent = c.titulo || ''; box.appendChild(b);
      var ul = document.createElement('ul');
      c.itens.forEach(function (i) { ul.appendChild(itemLista(i)); });
      box.appendChild(ul); d.appendChild(box);
    });
    if (papel === 'jarvis' && fonte) { var f = document.createElement('span'); f.className = 'fonte'; f.textContent = fonte === 'ia' ? 'respondido com IA' : 'sem IA · dados da plataforma'; d.appendChild(f); }
    msgs.appendChild(d); msgs.scrollTop = msgs.scrollHeight;
  }
  function itemLista(i) {
    var li = document.createElement('li');
    if (i.link && LINK_OK.test(i.link)) { var a = document.createElement('a'); a.href = i.link; a.textContent = i.texto; li.appendChild(a); } else li.textContent = i.texto;
    return li;
  }
  JSON.parse($('jvHist').textContent).forEach(function (m) { addMsg(m.papel === 'dono' ? 'dono' : 'jarvis', m.texto, m.papel === 'jarvis' ? m.fonte : '', m.cartoes); });
  function abrirRegistro(abrir) {
    $('jvzRegistro').classList.toggle('aberto', abrir); $('jvzRegistroBt').setAttribute('aria-expanded', abrir ? 'true' : 'false');
    if (abrir) { msgs.scrollTop = msgs.scrollHeight; $('jvzFechar').focus(); } else $('jvzRegistroBt').focus();
  }
  $('jvzRegistroBt').addEventListener('click', function () { abrirRegistro(!$('jvzRegistro').classList.contains('aberto')); });
  $('jvzFechar').addEventListener('click', function () { abrirRegistro(false); });

  // ---------- painéis holográficos da resposta ----------
  function paineis(cartoes) {
    var dir = $('jvzDir'); dir.textContent = '';
    (cartoes || []).slice(0, 2).forEach(function (c) {
      if (!c.itens || !c.itens.length) return;
      var p = document.createElement('div'); p.className = 'jvz-painel novo';
      var h = document.createElement('h3'); h.textContent = c.titulo || ''; p.appendChild(h);
      var ul = document.createElement('ul'); c.itens.slice(0, 6).forEach(function (i) { ul.appendChild(itemLista(i)); });
      p.appendChild(ul); dir.appendChild(p);
    });
  }

  // ---------- voz de resposta ----------
  var vozes = [], vozEscolhida = loc.get('vozNome', '');
  function carregarVozes() {
    if (!temFala) return;
    try { vozes = speechSynthesis.getVoices().filter(function (v) { return /^pt(-|_)?BR/i.test(v.lang); }); } catch (e) { vozes = []; }
    var sel = $('jvzVozes'), atual = sel.value || vozEscolhida;
    while (sel.options.length > 1) sel.remove(1);
    vozes.forEach(function (v) { var o = document.createElement('option'); o.value = v.name; o.textContent = v.name; sel.appendChild(o); });
    sel.value = vozes.some(function (v) { return v.name === atual; }) ? atual : '';
  }
  function vozAtual() {
    if (!vozes.length) return null;
    var nome = $('jvzVozes').value;
    if (nome) for (var i = 0; i < vozes.length; i++) if (vozes[i].name === nome) return vozes[i];
    return melhorVoz('m') || vozes[0];
  }
  // Vozes naturais (neurais/online) soam bem melhor que as antigas do sistema
  var MASC = /antonio|daniel|donato|fabio|humberto|julio|nicolau|valerio|felipe|male|masculin/i;
  var FEM = /francisca|maria|luciana|leila|thalita|brenda|giovanna|elza|manuela|yara|leticia|vitoria|raquel|camila|female|feminin|google/i;
  function nota(v, gen) {
    var n = 0, nm = v.name;
    if (/natural|neural|online|premium|enhanced|aprimorad|network|wavenet|studio/i.test(nm)) n += 4;
    if (/-local$|compact|espeak/i.test(nm)) n -= 2;
    if (/google/i.test(nm)) n += 2;
    if (!v.localService) n += 1;
    if (gen === 'm' && MASC.test(nm)) n += 3;
    if (gen === 'f' && FEM.test(nm) && !MASC.test(nm)) n += 3;
    return n;
  }
  function melhorVoz(gen) {
    var m = null, mn = -1;
    vozes.forEach(function (v) { var n = nota(v, gen); if (n > mn) { mn = n; m = v; } });
    return m;
  }
  // "troca a voz" / "voz feminina": passa para a próxima voz pt-BR (do gênero pedido, se houver)
  function trocarVoz(gen) {
    if (!vozes.length) return false;
    var atual = vozAtual(), lista = vozes.filter(function (v) { return !gen || (gen === 'm' ? MASC.test(v.name) : FEM.test(v.name) && !MASC.test(v.name)); });
    if (!lista.length) lista = vozes;
    lista = lista.slice().sort(function (a, b) { return nota(b, gen) - nota(a, gen); });
    var i = atual ? lista.indexOf(atual) : -1, nova = lista[(i + 1) % lista.length];
    $('jvzVozes').value = nova.name; loc.set('vozNome', nova.name); return true;
  }
  if (temFala) { carregarVozes(); speechSynthesis.onvoiceschanged = carregarVozes; }
  $('jvzVozes').addEventListener('change', function () { loc.set('vozNome', this.value); falar('Assim fica a minha voz, ' + CFG.tratamento + '.', null, true); });

  var legenda = $('jvzResp'), cursor = document.createElement('span'); cursor.className = 'cursor'; cursor.setAttribute('aria-hidden', 'true');
  var digitando = null;
  function escrever(texto, ate) {
    legenda.textContent = texto.slice(0, ate);
    if (ate < texto.length || estado === 'falando') legenda.appendChild(cursor);
  }
  // Fala frase a frase (o Chrome corta falas longas) e a legenda acompanha palavra a palavra
  // texto = o que se FALA; mostrar = o que aparece na legenda (ex.: fala "99 reais", mostra "R$ 99,80")
  function falar(texto, depois, teste, mostrar) {
    texto = String(texto || '').trim();
    var vis = String(mostrar || texto).trim(), prop = function (n) { return Math.round(n / Math.max(1, texto.length) * vis.length); };
    clearInterval(digitando);
    if (!texto) { if (depois) depois(); return; }
    if (!vozLigada || !temFala) {
      var n = 0; setEstado('falando');
      digitando = setInterval(function () { n += reduzir ? vis.length : 3; escrever(vis, n); if (n >= vis.length) { clearInterval(digitando); setEstado('parado'); escrever(vis, vis.length); if (depois) depois(); } }, 16);
      return;
    }
    try { speechSynthesis.cancel(); } catch (e) {}
    var partes = texto.match(/[^.!?]+[.!?]*\s*/g) || [texto], ofs = 0, idx = 0, v = vozAtual(), mostrado = 0, terminou = false;
    if (!teste) escrever(vis, 0);
    setEstado('falando');
    function fim() { if (terminou) return; terminou = true; clearInterval(digitando); if (!teste) escrever(vis, vis.length); if (estado === 'falando') setEstado('parado'); if (depois) depois(); }
    // se o aparelho não manda o "boundary", a legenda anda por tempo
    digitando = setInterval(function () { if (!teste && mostrado < ofs + (partes[idx] || '').length) { mostrado += 1; escrever(vis, prop(mostrado)); } }, 55);
    function proxima() {
      if (idx >= partes.length) return fim();
      var u = new SpeechSynthesisUtterance(partes[idx]);
      u.lang = 'pt-BR'; u.rate = CFG.velocidade || 1; u.pitch = CFG.tom || 0.92; if (v) u.voice = v;
      u.onboundary = function (ev) { pulso = 1; if (!teste) { mostrado = Math.max(mostrado, ofs + ev.charIndex + (ev.charLength || 0)); escrever(vis, prop(mostrado)); } };
      u.onstart = function () { pulso = 1; };
      var feito = false, vigia;
      var acabou = function () { if (feito) return; feito = true; clearTimeout(vigia); ofs += partes[idx].length; mostrado = Math.max(mostrado, ofs); idx++; proxima(); };
      u.onend = acabou;
      u.onerror = function () { if (feito) return; feito = true; clearTimeout(vigia); fim(); };
      // alguns celulares nunca avisam o fim da fala: segue sozinho depois de um tempo folgado
      vigia = setTimeout(acabou, 2500 + partes[idx].length * 110 / (CFG.velocidade || 1));
      try { speechSynthesis.speak(u); } catch (e) { feito = true; clearTimeout(vigia); fim(); }
    }
    proxima();
    // pulso da onda enquanto fala (para aparelhos sem "boundary")
    var batida = setInterval(function () { if (estado !== 'falando') return clearInterval(batida); pulso = Math.max(pulso, 0.35 + Math.random() * 0.5); }, 140);
  }
  function calar() { try { if (temFala) speechSynthesis.cancel(); } catch (e) {} clearInterval(digitando); if (estado === 'falando') setEstado('parado'); }

  // ---------- conversa com o servidor ----------
  var pendente = null; // pergunta no ar
  function post(dados) {
    var fd = new FormData(); fd.append('csrf_token', CSRF); Object.keys(dados).forEach(function (k) { fd.append(k, dados[k]); });
    return fetch('jarvis.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); }).catch(function () { return { ok: false, erro: 'Perdi a conexão com o servidor. Tente de novo.' }; });
  }
  function enviar(texto, porVoz, chamado) {
    texto = String(texto || '').trim(); if (!texto || ocupado) return;
    pararOuvir(true); calar(); ocupado = true; ultimaPorVoz = !!porVoz;
    $('jvzAcao').hidden = true; pendente = null;
    $('jvzVoce').textContent = texto; legenda.textContent = ''; $('jvzTexto').value = '';
    addMsg('dono', texto); setEstado('pensando');
    post({ acao: 'falar', texto: texto, voz: porVoz ? '1' : '0', chamado: chamado ? '1' : '0' }).then(function (r) {
      ocupado = false;
      if (!r.ok) { setEstado('parado'); responder({ texto: r.erro || 'Algo deu errado.', fala: r.erro || 'Algo deu errado.' }, false); return; }
      addMsg('jarvis', r.texto, r.fonte, r.cartoes);
      responder(r, porVoz);
    });
  }
  var ALIAS = /^(jarvis|jarbas|javis|djarvis|jarvi|jarves|jervis|garvis)$/;
  function aplicarCfg(c) {
    if (!c || typeof c !== 'object') return;
    if (typeof c.velocidade === 'number') CFG.velocidade = Math.max(0.5, Math.min(2, c.velocidade));
    if (typeof c.tom === 'number') CFG.tom = Math.max(0.5, Math.min(1.5, c.tom));
    if (typeof c.voz_sempre === 'boolean') CFG.voz_sempre = c.voz_sempre;
    if (typeof c.hora_chamar === 'boolean') CFG.hora_chamar = c.hora_chamar;
    if (typeof c.voz === 'boolean') definirVoz(c.voz && temFala);
    if (typeof c.nome === 'string' && c.nome.trim()) {
      CFG.nome = c.nome.trim().slice(0, 30); nomeNorm = normalizar(CFG.nome);
      ROT.vigia = 'DIGA "' + CFG.nome.toUpperCase() + '"';
      var tit = $('jvzNome'); if (tit) tit.textContent = CFG.nome;
    }
  }
  // "São 14h32, senhor." — dito quando ele é chamado só pelo nome
  function horaFalada() {
    var d = new Date(), h = d.getHours(), m = d.getMinutes(), mm = m ? (m < 10 ? '0' + m : '' + m) : '';
    var t = h === 0 ? (m ? 'Meia-noite e ' + m : 'Meia-noite') : (h === 12 && !m ? 'Meio-dia' : (h === 1 ? 'É 1h' : 'São ' + h + 'h') + mm);
    return t + ', ' + CFG.tratamento + '.';
  }

  // ---------- GDSOS: ponte do notebook (gdsos-ponte, só em 127.0.0.1) ----------
  // O servidor só descreve a ação ({acao, ...}); a ponte confere o token e aceita apenas a lista fechada dela.
  var PONTE = 'http://127.0.0.1:47800';
  var PC_OK = /^(parear|desparear|status|volume|volume_mais|volume_menos|mudo|brilho|brilho_mais|brilho_menos|print|bloquear|tela_desligar|desligar|reiniciar|suspender|lixeira|wifi|bluetooth|modo_noite|nao_perturbe|midia|pesquisar|abrir|fechar|site|pasta|notificar|janela|digitar|copiar|microfone|tema|energia_modo|app_nome|apps_listar)$/;
  function ponte(cmd) {
    if (!cmd || typeof cmd !== 'object' || !PC_OK.test(String(cmd.acao || ''))) return Promise.resolve({ ok: false, texto: 'Comando do notebook desconhecido.' });
    if (cmd.acao === 'desparear') { loc.set('ponte', ''); return Promise.resolve({ ok: true }); }
    var token = loc.get('ponte', '');
    if (cmd.acao !== 'parear' && !token) return Promise.resolve({ ok: false, texto: 'O notebook ainda não está pareado. No terminal do notebook rode "gdsos-ponte parear" e me diga o código.' });
    var ctl = 'AbortController' in window ? new AbortController() : null, to = ctl ? setTimeout(function () { ctl.abort(); }, 8000) : 0;
    return fetch(PONTE + '/acao', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token }, body: JSON.stringify(cmd), signal: ctl ? ctl.signal : undefined })
      .then(function (r) { return r.json().catch(function () { return { ok: false }; }).then(function (j) { if (r.status === 401) { loc.set('ponte', ''); j = { ok: false, texto: 'O notebook não reconheceu este navegador. Pareie de novo.' }; } return j; }); })
      .then(function (j) {
        clearTimeout(to);
        if (cmd.acao === 'parear' && j && j.ok && typeof j.token === 'string' && /^[a-f0-9]{32,128}$/.test(j.token)) loc.set('ponte', j.token);
        return j && typeof j === 'object' ? j : { ok: false };
      })
      .catch(function () { clearTimeout(to); return { ok: false, texto: 'Não achei a ponte do notebook. Ela só funciona com o Jarvis aberto no próprio notebook, com o gdsos-ponte ligado.' }; });
  }
  window.gdsPonte = ponte; // usado pelo painel montado por voz (quadro "Notebook")

  var timers = [];
  function agendarLembrete(t) {
    var seg = +t.segundos; if (!(seg > 0) || seg > 3 * 3600 || timers.length >= 10) return;
    var txt = String(t.texto || 'Lembrete').slice(0, 300);
    timers.push(setTimeout(function () {
      som('ok'); addMsg('jarvis', txt, '');
      if (!ocupado) { calar(); pararOuvir(true); falar(CFG.tratamento + ', ' + txt, function () { vigiar(); }); }
      try { if ('Notification' in window && Notification.permission === 'granted') new Notification(CFG.nome, { body: txt }); } catch (e) {}
    }, seg * 1000));
    try { if ('Notification' in window && Notification.permission === 'default') Notification.requestPermission(); } catch (e) {}
  }
  function responder(r, porVoz) {
    paineis(r.cartoes);
    // rotina: vários comandos do notebook em sequência (um de cada vez, com uma pausa curta)
    if (Array.isArray(r.pcs) && r.pcs.length && !r.seguir) {
      var lista = r.pcs.slice(0, 8), erros = [];
      (function prox(i) {
        if (i >= lista.length) { if (erros.length) { var m = 'Na rotina, ' + erros.length + ' comando(s) do notebook não funcionaram: ' + erros.join(' ').slice(0, 300); addMsg('jarvis', m, ''); } return; }
        ponte(lista[i]).then(function (j) { if (j && j.ok === false) erros.push(String(j.texto || '')); setTimeout(function () { prox(i + 1); }, 350); });
      })(0);
    }
    // comando do notebook: executa na ponte local; status e pareamento falam o que a ponte respondeu
    if (r.pc && typeof r.pc === 'object' && !r.seguir) {
      var cmd = r.pc, espera = /^(status|parear|app_nome|apps_listar)$/.test(cmd.acao);
      var feito = ponte(cmd);
      if (espera) {
        feito.then(function (j) {
          var txt = String((j && j.texto) || (j && j.ok ? 'Feito.' : 'O notebook não respondeu.')).slice(0, 600);
          addMsg('jarvis', txt, '');
          responder(Object.assign({}, r, { pc: null, texto: txt, fala: txt, legenda: txt }), porVoz);
        });
        legenda.textContent = r.texto || ''; return;
      }
      feito.then(function (j) {
        if (j && j.ok === false) { var txt = String(j.texto || 'O notebook não conseguiu fazer isso.').slice(0, 400); addMsg('jarvis', txt, ''); if (!ocupado) { calar(); falar(txt, function () { vigiar(); }); } }
      });
    }
    if (r.controle === 'silenciar') { calar(); legenda.textContent = r.texto || ''; return; }
    if (r.controle === 'recarregar_cfg') aplicarCfg(r.cfg);
    if (r.controle === 'voz_ligar') definirVoz(temFala);
    if (r.controle === 'voz_melhor') {
      aplicarCfg(r.cfg); definirVoz(temFala);
      var atualV = vozAtual(), melhor = melhorVoz('');
      // se já está na melhor, passa para a próxima mais natural (a pessoa pediu mudança)
      if (melhor && atualV === melhor && vozes.length > 1) trocarVoz('');
      else if (melhor) { $('jvzVozes').value = melhor.name; loc.set('vozNome', melhor.name); }
    }
    if (r.controle === 'voz_trocar') { if (!temFala || !trocarVoz(r.genero === 'f' || r.genero === 'm' ? r.genero : '')) r = Object.assign({}, r, { texto: 'Este aparelho só tem uma voz em português. Instale outras vozes nas configurações do sistema.', fala: 'Este aparelho só tem uma voz em português.' }); }
    if (r.timer && typeof r.timer === 'object') agendarLembrete(r.timer);
    if (r.controle === 'voz_desligar') definirVoz(false);
    var depois = function () {
      if (r.seguir && r.seguir.pergunta) { pendente = r.seguir; $('jvzAcao').hidden = false; }
      if (r.abrir && LINK_OK.test(r.abrir)) { setTimeout(function () { location.href = r.abrir; }, 400); return; }
      if (r.controle === 'encerrar') { definirContinua(false); return; }
      if (Rec && (continua || (pendente && porVoz))) setTimeout(function () { ouvir(); }, 250);
      else vigiar();
    };
    falar(r.fala || r.texto, depois, false, r.legenda || r.fala || r.texto);
  }
  $('jvzSim').addEventListener('click', function () { enviar('sim', false); });
  $('jvzNao').addEventListener('click', function () { enviar('não', false); });

  // ---------- ouvir (reconhecimento de fala do navegador) ----------
  var rec = null, vigiando = false;
  function novoRec(continuo) {
    var r = new Rec(); r.lang = 'pt-BR'; r.interimResults = true; r.maxAlternatives = 3; r.continuous = !!continuo; return r;
  }
  // Entre as alternativas que o navegador ouviu, prefere a que parece um comando do painel
  var PALAVRAS = /\b(leads?|clientes?|empresas?|vendedor\w*|abr\w+|quant[oa]s?|suspend\w*|public\w*|lembr\w*|desfaz\w*|receita|pedidos?|agendamentos?|site|plano|meta|piloto|resumo|whatsapp|comiss\w+|despesas?)\b/i;
  function melhorAlt(res) {
    var m = res[0], mn = -1;
    for (var k = 0; k < res.length; k++) { var a = res[k], n = (a.confidence || 0) + (PALAVRAS.test(a.transcript) ? 0.15 : 0) - k * 0.01; if (n > mn) { mn = n; m = a; } }
    return m.transcript;
  }
  function ouvir() {
    if (!Rec || ocupado) return;
    pararOuvir(true); calar();
    rec = novoRec(false); var final = '', enviado = false;
    rec.onresult = function (e) {
      var t = ''; for (var i = 0; i < e.results.length; i++) t += melhorAlt(e.results[i]);
      pulso = 1; $('jvzVoce').textContent = t;
      if (e.results[e.results.length - 1].isFinal) final = t;
    };
    rec.onerror = function (e) {
      if (e.error === 'not-allowed' || e.error === 'service-not-allowed') { addMsg('jarvis', 'Preciso de permissão para usar o microfone (toque no cadeado da barra de endereço).', ''); legenda.textContent = 'Preciso de permissão para usar o microfone.'; definirAcordar(false); }
    };
    rec.onend = function () {
      $('jvzMic').setAttribute('aria-pressed', 'false');
      if (enviado) return; enviado = true;
      if (final.trim()) { som('ok'); enviar(final, true); }
      else { if (estado === 'ouvindo') setEstado('parado'); vigiar(); }
    };
    try { rec.start(); som('on'); setEstado('ouvindo'); $('jvzMic').setAttribute('aria-pressed', 'true'); $('jvzVoce').textContent = ''; } catch (e) { setEstado('parado'); }
  }
  function pararOuvir(silencioso) {
    if (rec) { var r = rec; rec = null; try { r.onend = silencioso ? null : r.onend; if (silencioso) { r.onresult = null; r.abort(); } else r.stop(); } catch (e) {} }
    vigiando = false; $('jvzMic').setAttribute('aria-pressed', 'false');
    if (silencioso && (estado === 'ouvindo' || estado === 'vigia')) setEstado('parado');
  }
  function alternarOuvir() {
    if (estado === 'falando') { calar(); ouvir(); return; }
    if (rec && !vigiando) { try { rec.stop(); } catch (e) {} return; }
    ouvir();
  }

  // Palavra de ativação: escuta contínua procurando o nome dele
  function normalizar(t) { return String(t).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }
  var nomeNorm = normalizar(CFG.nome);
  // acha o nome dele na frase, tolerando o que o reconhecimento costuma errar ("jarbas", "javis"...)
  function acharNome(n) {
    var p = n.indexOf(nomeNorm); if (p >= 0) return [p, nomeNorm.length];
    var palavras = n.split(/(\s+)/), pos = 0;
    for (var i = 0; i < palavras.length; i++) {
      var w = palavras[i].replace(/[^a-z]/g, '');
      if (w && (ALIAS.test(w) && /^jarvis$/.test(nomeNorm) || parecido(w, nomeNorm))) return [pos, palavras[i].length];
      pos += palavras[i].length;
    }
    return null;
  }
  function parecido(a, b) { // distância de edição até 1 (2 para nomes longos)
    if (b.length < 4 || Math.abs(a.length - b.length) > 2) return false;
    var d = [], i, j; for (i = 0; i <= a.length; i++) { d[i] = [i]; } for (j = 0; j <= b.length; j++) d[0][j] = j;
    for (i = 1; i <= a.length; i++) for (j = 1; j <= b.length; j++) d[i][j] = Math.min(d[i - 1][j] + 1, d[i][j - 1] + 1, d[i - 1][j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
    return d[a.length][b.length] <= (b.length >= 7 ? 2 : 1);
  }
  function vigiar() {
    if (!Rec || !acordar || ocupado || estado === 'falando' || document.hidden || !ativo) return;
    pararOuvir(true);
    var r = novoRec(true); rec = r; vigiando = true; setEstado('vigia');
    r.onresult = function (e) {
      for (var i = e.resultIndex; i < e.results.length; i++) {
        var t = melhorAlt(e.results[i]), n = normalizar(t), ach = acharNome(n);
        if (!ach) continue;
        var resto = t.slice(ach[0] + ach[1]).replace(/^[\s,.!?]+/, '');
        if (e.results[i].isFinal && resto.length >= 3) { pararOuvir(true); som('ok'); enviar(resto, true, true); return; }
        if (!e.results[i].isFinal) continue;
        pararOuvir(true); som('on');
        if (CFG.hora_chamar && vozLigada) { var hh = horaFalada(); legenda.textContent = hh; falar(hh, function () { ouvir(); }); } else ouvir();
        return;
      }
    };
    r.onerror = function (e) { if (e.error === 'not-allowed' || e.error === 'service-not-allowed') definirAcordar(false); };
    r.onend = function () { if (rec === r) { rec = null; vigiando = false; if (estado === 'vigia') setEstado('parado'); setTimeout(vigiar, 400); } };
    try { r.start(); } catch (e) { vigiando = false; rec = null; setEstado('parado'); }
  }
  document.addEventListener('visibilitychange', function () { if (document.hidden) { pararOuvir(true); calar(); } else vigiar(); });

  // ---------- controles ----------
  function definirVoz(v) { vozLigada = v; loc.set('voz', v ? '1' : '0'); $('jvzVoz').setAttribute('aria-pressed', v ? 'true' : 'false'); if (!v) calar(); }
  function definirContinua(v) { continua = v; loc.set('continua', v ? '1' : '0'); $('jvzContinua').setAttribute('aria-pressed', v ? 'true' : 'false'); }
  function definirAcordar(v) { acordar = v; loc.set('acordar', v ? '1' : '0'); $('jvzAcordar').checked = v; if (v) vigiar(); else if (vigiando) pararOuvir(true); }
  definirVoz(vozLigada && temFala); definirContinua(continua); $('jvzAcordar').checked = acordar;
  if (!temFala) $('jvzVoz').disabled = true;
  $('jvzVoz').addEventListener('click', function () { definirVoz(!vozLigada); });
  $('jvzContinua').addEventListener('click', function () { definirContinua(!continua); });
  $('jvzAcordar').addEventListener('change', function () { definirAcordar(this.checked); });
  if (!Rec) {
    $('jvzMic').disabled = true; $('jvzMic').title = 'Este navegador não reconhece voz (use o Chrome)'; $('jvzContinua').disabled = true; $('jvzAcordar').disabled = true;
    $('jvzNucleo').setAttribute('aria-label', CFG.nome + ' (este navegador não reconhece voz; escreva abaixo)');
  }
  $('jvzMic').addEventListener('click', alternarOuvir);
  $('jvzNucleo').addEventListener('click', function () { if (Rec) alternarOuvir(); else $('jvzTexto').focus(); });
  $('jvzForm').addEventListener('submit', function (e) { e.preventDefault(); enviar($('jvzTexto').value, false); });
  [].forEach.call(raiz.querySelectorAll('[data-cmd]'), function (b) { b.addEventListener('click', function () { enviar(b.getAttribute('data-cmd'), false); }); });
  $('jvzTela').addEventListener('click', function () {
    try { if (document.fullscreenElement) document.exitFullscreen(); else raiz.requestFullscreen(); } catch (e) {}
  });
  // Computador: segure ESPAÇO para falar; ESC interrompe
  var segurando = false;
  function digitandoEm(el) { return el && /^(INPUT|TEXTAREA|SELECT|BUTTON|A)$/.test(el.tagName); }
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { calar(); pararOuvir(true); if ($('jvzRegistro').classList.contains('aberto')) abrirRegistro(false); return; }
    if (e.code !== 'Space' || e.repeat || digitandoEm(document.activeElement) || !ativo || !Rec) return;
    e.preventDefault(); segurando = true; calar(); ouvir();
  });
  document.addEventListener('keyup', function (e) { if (e.code === 'Space' && segurando) { segurando = false; if (rec && !vigiando) try { rec.stop(); } catch (x) {} } });

  // ---------- ativação ----------
  var ativo = false, preCmd = null;
  try { preCmd = (new URLSearchParams(location.search).get('cmd') || '').trim().slice(0, 300) || null; } catch (e) {}
  if (preCmd) { $('jvzTexto').value = preCmd; try { history.replaceState(null, '', 'jarvis.php?aba=conversa'); } catch (e) {} }
  var boot = $('jvzBoot'), linhas = ['Núcleo de conversa', 'Dados da plataforma', 'Memória e preferências', 'Voz e microfone'];
  linhas.forEach(function (l, i) {
    var s = document.createElement('span'); s.textContent = l; boot.appendChild(s);
    if (reduzir) s.className = 'ok'; else { s.style.opacity = '0'; setTimeout(function () { s.style.opacity = '1'; setTimeout(function () { s.className = 'ok'; }, 220); }, 250 + i * 260); }
  });
  function ativar(comSom) {
    ativo = true;
    if (!comSom) definirVoz(false);
    if (temFala && vozLigada) { try { var u = new SpeechSynthesisUtterance(' '); u.volume = 0; speechSynthesis.speak(u); } catch (e) {} } // destrava a voz no celular
    som('on');
    $('jvzAtivar').hidden = true;
    if (preCmd) { var c = preCmd; preCmd = null; enviar(c, false); return; } // veio da aba Comandos
    var ultimo = +(ses.get('brief') || 0);
    if (Date.now() - ultimo < 20 * 60 * 1000) {
      var t = 'Pronto, ' + CFG.tratamento + '. Estou ouvindo.'; falar(t, function () { vigiar(); }); return;
    }
    setEstado('pensando');
    post({ acao: 'briefing' }).then(function (r) {
      if (!r.ok) { setEstado('parado'); falar('Sistemas online, ' + CFG.tratamento + '. Como posso ajudar?'); return; }
      ses.set('brief', String(Date.now()));
      addMsg('jarvis', r.texto, r.fonte, r.cartoes);
      responder(r, comSom && !!Rec);
    });
  }
  $('jvzLigar').addEventListener('click', function () { ativar(true); });
  $('jvzMudo').addEventListener('click', function () { ativar(false); });
  $('jvzLigar').focus({ preventScroll: true });
})();
