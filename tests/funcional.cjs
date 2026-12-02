// Suíte FUNCIONAL / REGRESSÃO do GDS: todas as telas abrem sem erro de PHP, fluxos públicos gravam no banco,
// suspensão/reativação, prévia e o seletor do Estúdio IA (postMessage) funcionando, responsividade básica.
// Uso: tests/ambiente/subir.sh && node tests/funcional.cjs
const L = require('./lib.cjs');
const { FIX, sql, teste, exigir, sessao, csrfDe, paginas, BASE } = L;
const A = FIX.A, B = FIX.B;
const ERRO_PHP = /(Fatal error|Parse error|Warning: |Notice: |Deprecated: |Uncaught |SQLSTATE)/;
const agoraMenos = s => String(Math.floor(Date.now() / 1000) - s);

(async () => {
  console.log('== Telas do painel ==');
  for (const [papel, email, dir, extra] of [['admin', FIX.admin.email, 'admin', `?empresa_id=${A.empresa_id}`], ['empresa A (agendamento)', A.email, 'empresa', ''], ['empresa B (delivery)', B.email, 'empresa', '']]) {
    await teste('telas', `${papel}: todas as telas de ${dir}/ abrem sem erro de PHP`, async () => {
      const c = await sessao(email); const ruins = [];
      // APIs (só POST) e telas de impressão (exigem ?id=) respondem 404/405 sem parâmetro: é o esperado
      const especiais = { 'ia_endpoint.php': [405], 'ia_estudio_api.php': [404, 405], 'comanda_imprimir.php': [404], 'pedido_imprimir.php': [404] };
      for (const p of paginas(dir)) {
        const r = await c.get(`/${dir}/${p}${extra}`); const t = await r.text();
        if ((especiais[p] || []).includes(r.status())) continue;
        // 302 é aceitável (módulo desligado para o ramo, ou tela que só redireciona); 200 não pode ter erro
        if (r.status() >= 400 && r.status() !== 403) ruins.push(`${p}=${r.status()}`);
        else if (ERRO_PHP.test(t)) ruins.push(`${p}: ${(t.match(ERRO_PHP) || [])[0]} ${(t.match(/(?:Warning|Notice|Fatal error|Deprecated)[^<]{0,160}/) || [''])[0]}`);
      }
      exigir(!ruins.length, ruins.join(' | '));
      return { detalhe: paginas(dir).length + ' telas' };
    });
  }

  await teste('telas', 'impressão de pedido da própria empresa abre (controle positivo do 404)', async () => {
    const c = await sessao(B.email); const r = await c.get(`/empresa/pedido_imprimir.php?id=${B.pedido_id}`);
    exigir(r.status() === 200 && /SEGREDO_B/.test(await r.text()), 'a empresa não abriu o próprio pedido: ' + r.status());
  });

  console.log('== Site público e fluxos ==');
  await teste('site', 'sites A e B abrem (200) sem erro de PHP; slug inexistente dá 404', async () => {
    const c = await L.request.newContext({ baseURL: BASE });
    for (const s of [A.slug, B.slug]) { const r = await c.get('/' + s); exigir(r.status() === 200 && !ERRO_PHP.test(await r.text()), s + ' falhou ' + r.status()); }
    exigir((await c.get('/nao-existe-xyz')).status() === 404, 'slug inexistente não deu 404');
  });
  await teste('site', 'contato pelo site grava o lead da empresa certa', async () => {
    const c = await L.request.newContext({ baseURL: BASE, maxRedirects: 0 });
    const antes = +sql(`SELECT count(*) FROM leads WHERE empresa_id=${B.empresa_id}`);
    const r = await c.post('/' + B.slug, { form: { enviar_lead: 1, nome: 'Cliente Funcional', mensagem: 'Quero pedir', telefone: '11966665555', gds_t: agoraMenos(30) } });
    exigir(r.status() === 303, 'sem redirecionamento PRG: ' + r.status());
    exigir(+sql(`SELECT count(*) FROM leads WHERE empresa_id=${B.empresa_id}`) === antes + 1, 'lead não gravado');
    exigir(sql(`SELECT count(*) FROM leads WHERE empresa_id=${A.empresa_id} AND nome='Cliente Funcional'`) === '0', 'lead caiu na empresa errada');
  });
  await teste('site', 'anti-spam: campo invisível preenchido finge sucesso e não grava', async () => {
    const c = await L.request.newContext({ baseURL: BASE, maxRedirects: 0 });
    const antes = sql(`SELECT count(*) FROM leads WHERE empresa_id=${B.empresa_id}`);
    await c.post('/' + B.slug, { form: { enviar_lead: 1, nome: 'Robo', mensagem: 'spam', telefone: '11966665555', site_url_confirm: 'http://spam', gds_t: agoraMenos(30) } });
    exigir(sql(`SELECT count(*) FROM leads WHERE empresa_id=${B.empresa_id}`) === antes, 'robô gravou lead');
  });
  await teste('site', 'horários livres (JSON) respondem para a empresa de agendamento', async () => {
    const c = await L.request.newContext({ baseURL: BASE });
    const d = new Date(Date.now() + 2 * 864e5).toISOString().slice(0, 10);
    const r = await c.get(`/site/horarios.php?e=${A.empresa_id}&data=${d}&duracao=30`); const j = await r.json();
    exigir(Array.isArray(j.livres) && Array.isArray(j.ocupados), 'formato inesperado ' + JSON.stringify(j).slice(0, 120));
  });
  await teste('site', 'robots.txt bloqueia painel e sitemap.xml lista os sites publicados', async () => {
    const c = await L.request.newContext({ baseURL: BASE });
    const rb = await (await c.get('/robots.txt')).text(); exigir(/Disallow: \/admin\//.test(rb) && /Disallow: \/empresa\//.test(rb), 'robots sem bloqueio');
    const sm = await (await c.get('/sitemap.xml')).text(); exigir(sm.includes(A.slug) && sm.includes(B.slug), 'sitemap sem os sites');
  });

  console.log('== Administração de clientes ==');
  await teste('admin', 'suspender a empresa tira o site do ar; reativar volta', async () => {
    const c = await L.request.newContext({ baseURL: BASE });
    sql(`UPDATE empresas SET status='suspenso' WHERE id=${B.empresa_id}`);
    try { const t = await (await c.get('/' + B.slug)).text(); exigir(!/Empresa B Teste<\/h1>|SEGREDO_B/.test(t) || /indispon|suspens|fora do ar/i.test(t), 'site suspenso continuou no ar'); }
    finally { sql(`UPDATE empresas SET status='ativo' WHERE id=${B.empresa_id}`); }
    exigir((await c.get('/' + B.slug)).status() === 200, 'site não voltou após reativar');
  });
  await teste('admin', 'admin edita empresa (status/plano) pelo formulário e grava', async () => {
    const ad = await sessao(FIX.admin.email); const t = await csrfDe(ad, `/admin/empresa_editar.php?id=${B.empresa_id}`);
    const plano = sql('SELECT id FROM planos LIMIT 1');
    const r = await ad.post(`/admin/empresa_editar.php?id=${B.empresa_id}`, { form: { csrf_token: t, salvar: 1, nome: 'Empresa B Teste', email: 'empresab@teste.local', slug: B.slug, status: 'ativo', plano_id: plano, vencimento: '2027-01-31', telefone: '', whatsapp: '11999990002', endereco: '' } });
    exigir(r.status() < 400, 'POST falhou ' + r.status());
    exigir(sql(`SELECT vencimento FROM empresas WHERE id=${B.empresa_id}`) === '2027-01-31', 'vencimento não gravou');
  });

  console.log('== Jarvis (sem IA) ==');
  const jv = async (c, t, texto) => (await c.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'falar', texto }, headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
  await teste('jarvis', 'tela abre e comandos do negócio respondem sem IA com dados reais', async () => {
    sql("INSERT INTO configuracoes (chave, valor) VALUES ('jarvis_perfil', '{\"ia\":\"nunca\"}') ON CONFLICT (chave) DO UPDATE SET valor='{\"ia\":\"nunca\"}'");
    const ad = await sessao(FIX.admin.email); const r0 = await ad.get('/admin/jarvis.php'); const h = await r0.text();
    exigir(r0.status() === 200 && !ERRO_PHP.test(h), 'tela não abriu ' + r0.status());
    const t = await csrfDe(ad, '/admin/jarvis.php');
    for (const [frase, intencao] of [['Como estamos?', 'resumo'], ['quem eu preciso cobrar', 'cobrar'], ['leads quentes', 'leads'], ['quanto entrou este mês?', 'dinheiro'], ['clientes em risco', 'risco'], ['ajuda', 'ajuda'], ['oi jarvis', 'saudacao']]) {
      const r = await jv(ad, t, frase);
      exigir(r.ok && r.intencao === intencao && r.fonte === 'regra' && r.texto, `"${frase}" → ${JSON.stringify(r).slice(0, 160)}`);
    }
    exigir(sql("SELECT count(*) FROM jarvis_mensagens") >= 14, 'conversa não foi guardada');
  });
  await teste('jarvis', 'memória ("lembre-se que…"), ajuste de tratamento ("me chame de…") e IA desligada respondem com honestidade', async () => {
    const ad = await sessao(FIX.admin.email); const t = await csrfDe(ad, '/admin/jarvis.php');
    let r = await jv(ad, t, 'lembre-se que meu público é barbearia e pet shop');
    exigir(r.intencao === 'lembrar' && sql("SELECT texto FROM jarvis_memoria ORDER BY id DESC LIMIT 1") === 'meu público é barbearia e pet shop', 'memória não gravou o texto original: ' + sql("SELECT texto FROM jarvis_memoria ORDER BY id DESC LIMIT 1"));
    r = await jv(ad, t, 'o que você sabe sobre mim?'); exigir(JSON.stringify(r.cartoes).includes('barbearia'), 'memória não voltou');
    r = await jv(ad, t, 'me chame de Chefe'); exigir(JSON.parse(sql("SELECT valor FROM configuracoes WHERE chave='jarvis_perfil'")).tratamento === 'Chefe', 'tratamento não mudou');
    r = await jv(ad, t, 'escreva um poema sobre vendas'); exigir(r.ok && r.fonte === 'regra' && /IA est. desligada/.test(r.texto), 'IA desligada não foi respeitada: ' + r.texto);
    exigir(+sql("SELECT COALESCE(SUM(chamadas),0) FROM jarvis_uso_ia") === 0, 'gastou IA com a IA desligada');
  });
  await teste('jarvis', 'ajustes salvam nome, personalidade e limites (com validação)', async () => {
    const ad = await sessao(FIX.admin.email); const t = await csrfDe(ad, '/admin/jarvis.php?aba=ajustes');
    await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'ajustes', nome: 'Sexta-Feira<b>', tratamento: 'Patrão', personalidade: 'invalida', voz: '1', velocidade: '9', ia: 'auto', limite_ia_dia: '99999' } });
    const p = JSON.parse(sql("SELECT valor FROM configuracoes WHERE chave='jarvis_perfil'"));
    exigir(p.nome === 'Sexta-Feira' && p.tratamento === 'Patrão' && p.velocidade === 1.4 && p.limite_ia_dia === 500 && ['homem_de_ferro', 'parceiro', 'consultor'].includes(p.personalidade), JSON.stringify(p));
    exigir((await (await ad.get('/admin/index.php')).text()).includes('Sexta-Feira'), 'menu não usa o nome configurado');
    sql("DELETE FROM configuracoes WHERE chave='jarvis_perfil'");
  });

  console.log('== Prévia e Estúdio IA ==');
  const br = await L.chromium.launch();
  const login = async (ctx, email) => { const pg = await ctx.newPage(); await pg.goto(BASE + '/login.php'); await pg.fill('input[name=email]', email); await pg.fill('input[name=senha]', FIX.senha); await Promise.all([pg.waitForNavigation(), pg.click('button[type=submit]')]); return pg; };
  await teste('estudio', 'seletor de elemento do Estúdio funciona por postMessage com a prévia em sandbox', async () => {
    sql(`UPDATE sites SET html_gerado=$q$<!DOCTYPE html><html><head><title>A</title></head><body><main><section id="sobre"><h2>Sobre nós</h2><p id="alvo">Texto alvo</p></section>{{AGENDAMENTO}}</main></body></html>$q$, ia_modo_total=true WHERE empresa_id=${A.empresa_id}`);
    const ctx = await br.newContext({ viewport: { width: 1366, height: 900 } }); const pg = await login(ctx, FIX.admin.email);
    const erros = []; pg.on('pageerror', e => erros.push(e.message));
    await pg.goto(`${BASE}/admin/ia_estudio.php?empresa_id=${A.empresa_id}`); await pg.waitForTimeout(1500);
    exigir(await pg.$('#btnSelecionar'), 'botão Selecionar elemento não existe');
    await pg.click('#btnSelecionar'); await pg.waitForTimeout(400);
    const fr = pg.frames().find(f => /preview\.php/.test(f.url())); exigir(fr, 'prévia não carregou');
    await fr.click('#alvo'); await pg.waitForTimeout(500);
    const anexo = await pg.evaluate(() => document.body.innerText.includes('Texto alvo'));
    await ctx.close();
    exigir(!erros.length, 'erro de JS: ' + erros.join(' | '));
    exigir(anexo, 'o elemento clicado não chegou ao Estúdio');
  });
  await teste('responsivo', 'site A sem rolagem lateral em 390px e 1366px', async () => {
    for (const w of [390, 1366]) {
      const ctx = await br.newContext({ viewport: { width: w, height: 844 } }); const pg = await ctx.newPage();
      await pg.goto(`${BASE}/${B.slug}`); await pg.waitForTimeout(500);
      const lateral = await pg.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1); await ctx.close();
      exigir(!lateral, `rolagem lateral em ${w}px`);
    }
  });
  await teste('responsivo', 'painel da empresa sem rolagem lateral no celular (390px)', async () => {
    const ctx = await br.newContext({ viewport: { width: 390, height: 844 } }); const pg = await login(ctx, A.email); const ruins = [];
    for (const u of ['/empresa/index.php', '/empresa/agenda.php', '/empresa/servicos.php', '/empresa/clientes.php', '/empresa/configuracoes.php']) {
      await pg.goto(BASE + u); await pg.waitForTimeout(300);
      if (await pg.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1)) ruins.push(u);
    }
    await ctx.close(); exigir(!ruins.length, 'rolagem lateral: ' + ruins.join(', '));
  });
  await br.close();

  const r = L.salvar('funcional');
  process.exit(r.reprovado ? 1 : 0);
})();
