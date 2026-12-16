// Suíte FUNCIONAL / REGRESSÃO do GDS: todas as telas abrem sem erro de PHP, fluxos públicos gravam no banco,
// suspensão/reativação, prévia e o seletor do Estúdio IA (postMessage) funcionando, responsividade básica.
// Uso: tests/ambiente/subir.sh && node tests/funcional.cjs
const L = require('./lib.cjs');
const { FIX, sql, teste, exigir, aguardar, sessao, csrfDe, paginas, BASE } = L;
const A = FIX.A, B = FIX.B;
const ERRO_PHP = /(Fatal error|Parse error|Warning: |Notice: |Deprecated: |Uncaught |SQLSTATE)/;
const agoraMenos = s => String(Math.floor(Date.now() / 1000) - s);

(async () => {
  console.log('== Telas do painel ==');
  for (const [papel, email, dir, extra] of [['admin', FIX.admin.email, 'admin', `?empresa_id=${A.empresa_id}`], ['empresa A (agendamento)', A.email, 'empresa', ''], ['empresa B (delivery)', B.email, 'empresa', ''], ['vendedor', FIX.V1.email, 'vendedor', '']]) {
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

  await teste('admin', 'financeiro: baixa manual em dobro não empurra o vencimento duas vezes, grava evento e a conciliação aparece', async () => {
    const pid = sql(`INSERT INTO pagamentos_assinaturas (empresa_id, valor, vencimento, status) VALUES (${B.empresa_id}, 149.90, CURRENT_DATE - 10, 'atrasado') RETURNING id`).split('\n')[0].trim();
    const ad = await sessao(FIX.admin.email);
    const h = await (await ad.get('/admin/financeiro.php')).text();
    exigir(/id="conciliacao"/.test(h), 'quadro de conciliação não apareceu com cobrança vencida');
    const t = await csrfDe(ad, '/admin/financeiro.php');
    const f = { csrf_token: t, marcar_pago: 1, pagamento_id: pid };
    await ad.post('/admin/financeiro.php', { form: f });
    const v1 = sql(`SELECT vencimento FROM empresas WHERE id=${B.empresa_id}`);
    const r2 = await ad.post('/admin/financeiro.php', { form: f, maxRedirects: 5 });
    const v2 = sql(`SELECT vencimento FROM empresas WHERE id=${B.empresa_id}`);
    exigir(v1 === v2, `vencimento andou duas vezes: ${v1} → ${v2}`);
    exigir(/já estava paga/.test(await r2.text()), 'segunda baixa não avisou que já estava paga');
    exigir(sql(`SELECT COUNT(*) FROM pagamentos_eventos WHERE tipo='baixa_manual' AND pagamento_id=${pid}`) === '1', 'evento de baixa manual não gravou exatamente 1 vez');
  });

  await teste('concorrencia', 'ponta a ponta: indicado com venda de vendedor recebe 3 "Marcar pago" AO MESMO TEMPO → 1 baixa, 1 próxima cobrança, prêmio e comissão uma vez só', async () => {
    const suf = String(Date.now()).slice(-6);
    const quem = sql(`INSERT INTO empresas (nome, slug, email, status, vencimento) VALUES ('Indicadora Conc', 'conc-ind-${suf}', 'concind${suf}@teste.local', 'ativo', CURRENT_DATE + 10) RETURNING id`).split('\n')[0].trim();
    const ind = sql(`INSERT INTO empresas (nome, slug, email, status, plano_id, vencimento) VALUES ('Indicado Conc', 'conc-cli-${suf}', 'conccli${suf}@teste.local', 'pendente', ${FIX.plano_basico}, CURRENT_DATE) RETURNING id`).split('\n')[0].trim();
    sql(`INSERT INTO prospects (nome, whatsapp, cidade, status, fonte, indicado_por, indica_validacao, empresa_id) VALUES ('Indicado Conc', '5511977${suf}', 'Teste', 'fechado', 'indicacao', ${quem}, 'valida', ${ind})`);
    const vid = sql(`INSERT INTO vendas_vendedor (vendedor_id, empresa_id, cliente_nome, valor_criacao, plano_id, valor_plano, comissao_pct, comissao) VALUES (${FIX.V1.id}, ${ind}, 'Indicado Conc', 1000, ${FIX.plano_basico}, 119.90, 50, 500) RETURNING id`).split('\n')[0].trim();
    const pid = sql(`INSERT INTO pagamentos_assinaturas (empresa_id, plano_id, valor, vencimento, status) VALUES (${ind}, ${FIX.plano_basico}, 1119.90, CURRENT_DATE, 'pendente') RETURNING id`).split('\n')[0].trim();
    const vQuem = sql(`SELECT vencimento FROM empresas WHERE id=${quem}`);
    const ad = await sessao(FIX.admin.email);
    const t = await csrfDe(ad, '/admin/financeiro.php');
    const f = { csrf_token: t, marcar_pago: '1', pagamento_id: pid, metodo: 'pix', gerar_proxima: '1' };
    const rs = await Promise.all([1, 2, 3].map(() => ad.post('/admin/financeiro.php', { form: f, maxRedirects: 0 })));
    exigir(rs.every(r => r.status() === 302 || r.status() === 303), 'algum clique falhou: ' + rs.map(r => r.status()));
    exigir(sql(`SELECT COUNT(*) FROM pagamentos_eventos WHERE tipo='baixa_manual' AND pagamento_id=${pid}`) === '1', 'evento de baixa não ficou único');
    exigir(sql(`SELECT COUNT(*) FROM pagamentos_assinaturas WHERE empresa_id=${ind} AND status='pendente'`) === '1', 'gerou mais de uma próxima cobrança: ' + sql(`SELECT COUNT(*) FROM pagamentos_assinaturas WHERE empresa_id=${ind} AND status='pendente'`));
    exigir(sql(`SELECT vencimento = CURRENT_DATE + INTERVAL '1 month' FROM empresas WHERE id=${ind}`) === 't', 'vencimento do cliente andou mais de um ciclo: ' + sql(`SELECT vencimento FROM empresas WHERE id=${ind}`));
    exigir(sql(`SELECT status FROM empresas WHERE id=${ind}`) === 'ativo', 'cliente não ficou ativo');
    exigir(sql(`SELECT (vencimento - '${vQuem}'::date) FROM empresas WHERE id=${quem}`) === '30', 'prêmio da indicação não foi de exatamente 30 dias: ' + sql(`SELECT vencimento FROM empresas WHERE id=${quem}`));
    exigir(sql(`SELECT status FROM vendas_vendedor WHERE id=${vid}`) === 'pago', 'comissão não foi liberada pela baixa');
    // cancelamento depois do pagamento: a comissão liberada não volta sozinha e a venda cancelada não é liberada de novo
    const ta = await csrfDe(ad, '/admin/vendedores.php');
    await ad.post('/admin/vendedores.php', { form: { csrf_token: ta, acao: 'venda', id: vid, para: 'cancelada' } });
    exigir(sql(`SELECT status FROM vendas_vendedor WHERE id=${vid}`) === 'cancelada', 'não cancelou a venda');
    const p2 = sql(`SELECT id FROM pagamentos_assinaturas WHERE empresa_id=${ind} AND status='pendente'`);
    await ad.post('/admin/financeiro.php', { form: { csrf_token: t, marcar_pago: '1', pagamento_id: p2, metodo: 'pix' } });
    exigir(sql(`SELECT status FROM vendas_vendedor WHERE id=${vid}`) === 'cancelada', 'nova baixa reabriu comissão de venda cancelada');
    exigir(sql(`SELECT (vencimento - '${vQuem}'::date) FROM empresas WHERE id=${quem}`) === '30', 'segundo pagamento deu outro prêmio de indicação');
    // limpa o lead (senão ele entra no ranking da caçada automática, que conta os leads por cidade)
    sql(`DELETE FROM vendas_vendedor WHERE id=${vid}`); sql(`DELETE FROM prospects WHERE whatsapp='5511977${suf}'`);
  });

  await teste('concorrencia', 'cron chamado duas vezes AO MESMO TEMPO: no máximo uma execução roda as rotinas, a outra pula, e a trava é solta no fim', async () => {
    sql("INSERT INTO configuracoes (chave, valor) VALUES ('cron_chave', 'chave-teste-cron') ON CONFLICT (chave) DO UPDATE SET valor=EXCLUDED.valor");
    sql("INSERT INTO configuracoes (chave, valor) VALUES ('cron_trava', '') ON CONFLICT (chave) DO UPDATE SET valor=EXCLUDED.valor");
    const ctx = await L.request.newContext({ baseURL: BASE });
    const rs = await Promise.all([1, 2].map(() => ctx.get('/cron.php?chave=chave-teste-cron')));
    const corpos = await Promise.all(rs.map(r => r.text()));
    exigir(corpos.every(c => !ERRO_PHP.test(c)), 'erro de PHP no cron: ' + corpos.join(' | ').slice(0, 300));
    const js = corpos.map(c => JSON.parse(c));
    const rodaram = js.filter(j => !j.pulou).length, pularam = js.filter(j => /outra execução/.test(j.pulou || '')).length;
    exigir(rodaram >= 1 && rodaram + pularam === 2, 'resultado inesperado: ' + JSON.stringify(js).slice(0, 300));
    // As duas só rodam se uma terminou antes de a outra começar (sem sobreposição); o normal aqui é 1 roda e 1 pula.
    console.log(`      (cron em paralelo: ${rodaram} rodou, ${pularam} pulou)`);
    exigir(sql("SELECT valor FROM configuracoes WHERE chave='cron_trava'") === '', 'trava ficou presa depois do cron');
  });

  await teste('admin', 'painel central: as 5 áreas aparecem com dado real ou "dados insuficientes"; empresa não vê', async () => {
    const ad = await sessao(FIX.admin.email);
    const h = await (await ad.get('/admin/index.php')).text();
    exigir(!ERRO_PHP.test(h), 'erro de PHP no painel');
    for (const s of ['Painel central', 'Vendas (30 dias)', 'Dinheiro', 'Clientes', 'Saúde da operação', 'Aprovações pendentes'])
      exigir(h.includes(s), 'faltou no painel central: ' + s);
    exigir(/dados insuficientes/.test(h), 'sem despesas lançadas o lucro deveria aparecer como "dados insuficientes"');
    const emp = await sessao(A.email);
    const r = await emp.get('/admin/index.php', { maxRedirects: 0 });
    exigir(r.status() !== 200 || !(await r.text()).includes('Painel central'), 'empresa abriu o painel central do admin');
  });

  await teste('api', 'saúde pública: 200 com cron em dia, 503 com cron atrasado, só ok/falha e nada de POST', async () => {
    const c = await L.request.newContext({ baseURL: BASE });
    const antes = sql(`SELECT valor FROM configuracoes WHERE chave='cron_ultimo'`);
    const gravar = (q) => sql(`INSERT INTO configuracoes (chave, valor) VALUES ('cron_ultimo', '{"quando":${q}}') ON CONFLICT (chave) DO UPDATE SET valor=EXCLUDED.valor`);
    try {
      gravar(Math.floor(Date.now() / 1000) - 60);
      const r1 = await c.get('/api/saude.php');
      const j1 = await r1.json();
      exigir(r1.status() === 200 && j1.ok === true && j1.cron === 'em_dia', `em dia: ${r1.status()} ${JSON.stringify(j1)}`);
      exigir(JSON.stringify(Object.keys(j1).sort()) === '["banco","cron","ok"]', 'a saúde pública devolveu campos a mais: ' + Object.keys(j1));
      gravar(Math.floor(Date.now() / 1000) - 3600);
      const r2 = await c.get('/api/saude.php');
      exigir(r2.status() === 503 && (await r2.json()).cron === 'atrasado', `cron atrasado deveria dar 503: ${r2.status()}`);
      exigir((await c.post('/api/saude.php')).status() === 405, 'POST deveria dar 405');
    } finally {
      if (antes) sql(`UPDATE configuracoes SET valor='${antes.replace(/'/g, "''")}' WHERE chave='cron_ultimo'`); else sql(`DELETE FROM configuracoes WHERE chave='cron_ultimo'`);
    }
  });

  await teste('satisfacao', 'pesquisa: link inválido 404, demonstração não grava, convite grava uma vez, ligar exige admin + CSRF', async () => {
    const c = await L.request.newContext({ baseURL: BASE });
    exigir((await c.get('/site/satisfacao.php?t=zzz')).status() === 404, 'link inválido deveria dar 404');
    exigir((await c.get('/site/satisfacao.php?t=' + 'a'.repeat(24))).status() === 404, 'código inexistente deveria dar 404');
    const d = await c.get('/site/satisfacao.php?demo=1'); const hd = await d.text();
    exigir(d.status() === 200 && !ERRO_PHP.test(hd) && /name="nota"/.test(hd), 'demonstração não abriu ' + d.status());
    exigir(/content-security-policy/i.test(Object.keys(d.headers()).join(' ')), 'página pública sem CSP');
    const n0 = Number(sql('SELECT count(*) FROM satisfacao_respostas'));
    await c.post('/site/satisfacao.php?demo=1', { form: { nota: '8' } });
    exigir(Number(sql('SELECT count(*) FROM satisfacao_respostas')) === n0, 'a demonstração gravou resposta');
    const tok = 'b'.repeat(24);
    sql(`INSERT INTO satisfacao_respostas (empresa_id, token) VALUES (${A.empresa_id}, '${tok}')`);
    try {
      const r1 = await c.post('/site/satisfacao.php?t=' + tok, { form: { nota: '10', comentario: '<script>x</script>' } });
      exigir(r1.status() === 200 && !ERRO_PHP.test(await r1.text()), 'resposta deu erro');
      await c.post('/site/satisfacao.php?t=' + tok, { form: { nota: '0' } });
      exigir(sql(`SELECT nota FROM satisfacao_respostas WHERE token='${tok}'`) == 10, 'a segunda resposta sobrescreveu a primeira');
      const h2 = await (await c.get('/site/satisfacao.php?t=' + tok)).text();
      exigir(!h2.includes('<script>x</script>'), 'comentário saiu sem escapar');
    } finally { sql(`DELETE FROM satisfacao_respostas WHERE token='${tok}'`); }
    const emp = await sessao(A.email);
    const re = await emp.post('/admin/relatorios.php', { form: { sat_ligar: '1', csrf_token: await csrfDe(emp, '/empresa/index.php') }, maxRedirects: 0 });
    exigir(sql("SELECT COALESCE((SELECT valor FROM configuracoes WHERE chave='sat_ligada'),'0')") === '0', 'empresa conseguiu ligar a pesquisa (status ' + re.status() + ')');
    const ad = await sessao(FIX.admin.email);
    const sem = await ad.post('/admin/relatorios.php', { form: { sat_ligar: '1' }, maxRedirects: 0 });
    exigir([302, 303, 419].includes(sem.status()) && sql("SELECT COALESCE((SELECT valor FROM configuracoes WHERE chave='sat_ligada'),'0')") === '0', 'ligou sem CSRF: ' + sem.status());
    const hr = await (await ad.get('/admin/relatorios.php')).text();
    exigir(!ERRO_PHP.test(hr) && /id="satisfacao"/.test(hr) && /Dados insuficientes/.test(hr), 'seção de satisfação não apareceu nos relatórios');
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
  await teste('jarvis', 'conversa por voz: apresentação, "sim" faz o que ele sugeriu, "não" encerra, conversa social e fala natural', async () => {
    sql("INSERT INTO configuracoes (chave, valor) VALUES ('jarvis_perfil', '{\"ia\":\"nunca\",\"tratamento\":\"Breno\"}') ON CONFLICT (chave) DO UPDATE SET valor=EXCLUDED.valor");
    sql("DELETE FROM configuracoes WHERE chave='jarvis_seguir'");
    const ad = await sessao(FIX.admin.email); const t = await csrfDe(ad, '/admin/jarvis.php');
    const h = await (await ad.get('/admin/jarvis.php')).text();
    exigir(/id="jvzNucleo"/.test(h) && /jarvis-voz\.js\?v=\d+/.test(h) && /jarvis-voz\.css\?v=\d+/.test(h), 'tela de voz não montou');
    const b = await (await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'briefing' }, headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
    exigir(b.ok && b.intencao === 'briefing' && /Breno/.test(b.texto) && b.seguir && b.seguir.pergunta && b.fala && b.legenda, 'apresentação: ' + JSON.stringify(b).slice(0, 200));
    exigir(!/R\$|\(s\)|[•*#]/.test(b.fala) && /reais/.test(b.fala), 'fala com símbolos: ' + b.fala);
    exigir(/R\$/.test(b.legenda), 'legenda deveria mostrar R$: ' + b.legenda);
    let r = await jv(ad, t, 'oi jarvis'); exigir(r.intencao === 'saudacao' && r.seguir && r.seguir.comando === 'como estamos', 'saudação sem próximo passo: ' + JSON.stringify(r.seguir));
    r = await jv(ad, t, 'pode'); exigir(r.intencao === 'resumo', '"pode" não fez o resumo: ' + r.intencao);
    r = await jv(ad, t, 'lista do dia'); exigir(r.seguir && r.seguir.abrir === 'jarvis.php?aba=vendas', 'lista do dia sem sugestão de abrir');
    r = await jv(ad, t, 'sim'); exigir(r.intencao === 'abrir' && r.abrir === 'jarvis.php?aba=vendas', '"sim" não abriu: ' + JSON.stringify(r).slice(0, 160));
    r = await jv(ad, t, 'sim'); exigir(r.intencao === 'sim' && !r.abrir, '"sim" sem pergunta no ar não pode agir');
    r = await jv(ad, t, 'oi jarvis'); r = await jv(ad, t, 'agora não'); exigir(r.intencao === 'nao', '"agora não" não encerrou');
    r = await jv(ad, t, 'sim'); exigir(r.intencao === 'sim', 'depois do "não", o "sim" não pode repetir a sugestão');
    for (const [frase, extra] of [['obrigado jarvis', ''], ['tudo bem?', ''], ['quem é você', ''], ['que horas são', ''], ['tchau', 'encerrar'], ['silêncio', 'silenciar']]) {
      r = await jv(ad, t, frase); exigir(r.intencao === 'social' && r.fonte === 'regra' && r.texto && (r.controle || '') === extra, `"${frase}" → ${JSON.stringify(r).slice(0, 160)}`);
    }
    exigir(!/\(s\)|\(ões\)/.test(sql("SELECT string_agg(texto, ' ') FROM jarvis_mensagens WHERE papel='jarvis' AND criado_em > NOW() - INTERVAL '5 minutes'")), 'plural "(s)" ficou no texto');
    exigir(+sql("SELECT COALESCE(SUM(chamadas),0) FROM jarvis_uso_ia") === 0, 'conversa social gastou IA');
    sql("DELETE FROM configuracoes WHERE chave='jarvis_seguir'");
    sql("UPDATE configuracoes SET valor='{\"ia\":\"nunca\"}' WHERE chave='jarvis_perfil'"); // devolve como o teste anterior deixou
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
  await teste('jarvis', 'Jarvis Pro: consultas, ação com confirmação + desfazer, ajustes nele mesmo, utilitários e aba Comandos (sem IA)', async () => {
    sql("INSERT INTO configuracoes (chave, valor) VALUES ('jarvis_perfil', '{\"ia\":\"nunca\"}') ON CONFLICT (chave) DO UPDATE SET valor=EXCLUDED.valor");
    sql("DELETE FROM configuracoes WHERE chave IN ('jarvis_seguir','jarvis_desfazer','jarvis_atalhos','jarvis_lembretes')");
    const ad = await sessao(FIX.admin.email); const t = await csrfDe(ad, '/admin/jarvis.php');
    const h = await (await ad.get('/admin/jarvis.php?aba=comandos')).text();
    const total = +((h.match(/class="jc-total">([\d.]+)</) || [])[1] || '0').replace(/\./g, '');
    exigir(total >= 5000 && !/Warning|Fatal error|Notice/.test(h), 'aba Comandos: total ' + total);
    // consultas
    for (const [f, re] of [['leads novos por cidade nos últimos 30 dias', /Campinas|cidade/i], ['receita do mês passado por plano', /mês passado/], ['clientes novos mês a mês este ano', /mês a mês|Não houve/], ['compare os pedidos desta semana com a passada', /semana/]]) {
      const r = await jv(ad, t, f); exigir(r.intencao === 'consulta' && re.test(r.texto), `consulta "${f}": ${r.intencao} ${r.texto}`);
    }
    // ação: pede confirmação, executa no "sim", desfaz
    const venc = () => sql(`SELECT COALESCE(vencimento::text,'') FROM empresas WHERE id=${FIX.A.empresa_id}`);
    const v0 = venc();
    let r = await jv(ad, t, 'prorroga o vencimento da Empresa A Teste em 10 dias'); exigir(r.intencao === 'confirmar' && venc() === v0, 'não pediu confirmação: ' + r.intencao);
    r = await jv(ad, t, 'sim'); exigir(venc() !== v0, '"sim" não prorrogou: ' + r.texto);
    r = await jv(ad, t, 'desfazer'); exigir(venc() === v0 && /Desfeito/.test(r.texto), 'desfazer não voltou: ' + venc());
    // navegação e ajustes nele mesmo
    r = await jv(ad, t, 'abrir o financeiro'); exigir(r.abrir === 'financeiro.php', 'não abriu o financeiro');
    r = await jv(ad, t, 'voz mais grave'); exigir(r.controle === 'recarregar_cfg' && r.cfg.tom < 0.92, 'tom não mudou');
    r = await jv(ad, t, 'seu nome agora é Sexta-feira'); exigir(JSON.parse(sql("SELECT valor FROM configuracoes WHERE chave='jarvis_perfil'")).nome === 'Sexta-feira', 'nome não mudou');
    r = await jv(ad, t, 'quando eu disser bom dia equipe, faça resumo'); r = await jv(ad, t, 'bom dia equipe'); exigir(r.intencao === 'resumo', 'atalho não rodou: ' + r.intencao);
    r = await jv(ad, t, 'me lembra em 30 minutos de ligar para o João'); exigir(r.timer && r.timer.segundos > 1700 && JSON.parse(sql("SELECT valor FROM configuracoes WHERE chave='jarvis_lembretes'")).length === 1, 'lembrete não agendou');
    // utilitários
    for (const [f, re] of [['quanto é 15% de 300?', /45/], ['converter 5 km em milhas', /3,11/], ['(250 + 80) * 3', /990/], ['valida o CPF 529.982.247-25', /válido/], ['1000 em 12x com 2% ao mês', /94,56/]]) {
      r = await jv(ad, t, f); exigir(r.intencao === 'utilitario' && re.test(r.texto), `utilitário "${f}": ${r.texto}`);
    }
    exigir(+sql("SELECT COALESCE(SUM(chamadas),0) FROM jarvis_uso_ia") === 0, 'Jarvis Pro gastou IA');
    sql("DELETE FROM configuracoes WHERE chave IN ('jarvis_perfil','jarvis_seguir','jarvis_desfazer','jarvis_atalhos','jarvis_lembretes')");
    return { detalhe: total + ' capacidades sem IA' };
  });
  await teste('jarvis', 'entende a intenção, não a frase decorada: jeitos diferentes de pedir, "você quis dizer…?" e aprende no "sim"', async () => {
    sql("INSERT INTO configuracoes (chave, valor) VALUES ('jarvis_perfil', '{\"ia\":\"nunca\"}') ON CONFLICT (chave) DO UPDATE SET valor=EXCLUDED.valor");
    sql("DELETE FROM configuracoes WHERE chave IN ('jarvis_seguir','jarvis_desfazer','jarvis_atalhos')");
    const ad = await sessao(FIX.admin.email); const t = await csrfDe(ad, '/admin/jarvis.php');
    const casos = [
      ['pedi pra melhorar a voz', r => r.controle === 'voz_melhor'], ['sua voz tá muito robótica', r => r.controle === 'voz_melhor'], ['deixa a voz mais natural', r => r.controle === 'voz_melhor'],
      ['arruma essa voz', r => r.controle === 'voz_melhor'], ['coloca uma voz de homem', r => r.controle === 'voz_trocar' && r.genero === 'm'], ['engrossa essa voz', r => r.controle === 'recarregar_cfg' && r.cfg.tom < 1],
      ['tá falando muito rápido', r => /Velocidade/.test(r.texto) && r.cfg.velocidade < 1], ['como anda o negócio', r => r.intencao === 'resumo'], ['como tá a grana', r => r.intencao === 'dinheiro'],
      ['tem algum interessado pra eu chamar?', r => r.intencao === 'leads'], ['algum cliente insatisfeito?', r => r.intencao === 'risco'], ['quem tá me devendo', r => r.intencao === 'cobrar'],
      ['leva eu pro financeiro', r => r.abrir === 'financeiro.php'], ['me mostra o financeiro', r => r.abrir === 'financeiro.php'], ['abre aí a tela do whatsapp', r => r.abrir === 'whatsapp.php'],
      ['tem algum feriado chegando?', r => r.intencao === 'utilitario'], ['para de enrolar', r => r.intencao === 'poder'], ['quais são suas funções', r => r.intencao === 'ajuda'],
      ['bloqueia a Empresa A Teste', r => r.intencao === 'confirmar'], ['não', r => /Cancelado/.test(r.texto)],
      ['estende o prazo da Empresa A Teste em 5 dias', r => r.intencao === 'confirmar'], ['não', r => /Cancelado/.test(r.texto)],
      ['abacaxi voador', r => r.intencao === 'conversa'],
    ];
    const falhas = [];
    for (const [f, ok] of casos) { const r = await jv(ad, t, f); if (!ok(r)) falhas.push(`${f} → ${r.intencao} ${(r.texto || '').slice(0, 80)}`); }
    exigir(!falhas.length, falhas.join(' | '));
    // dúvida: pergunta, "sim" faz e aprende; da próxima vez faz direto
    let r = await jv(ad, t, 'quais os melhores contatos pra hoje'); exigir(r.intencao === 'sugestao' && /quis dizer "leads quentes"/.test(r.texto), 'não perguntou: ' + r.intencao + ' ' + r.texto);
    r = await jv(ad, t, 'sim'); exigir(r.intencao === 'leads', '"sim" não fez o que sugeriu: ' + r.intencao);
    r = await jv(ad, t, 'quais os melhores contatos pra hoje'); exigir(r.intencao === 'leads', 'não aprendeu a frase: ' + r.intencao);
    r = await jv(ad, t, 'quero ver a tela de vendedores'); exigir(r.abrir === 'vendedores.php', 'não abriu vendedores');
    // ação nunca roda direto pela semelhança: continua pedindo o "sim" da ação
    exigir(sql(`SELECT status FROM empresas WHERE id=${FIX.A.empresa_id}`) === 'ativo', 'empresa mudou sem confirmação');
    exigir(+sql("SELECT COALESCE(SUM(chamadas),0) FROM jarvis_uso_ia") === 0, 'gastou IA');
    sql("DELETE FROM configuracoes WHERE chave IN ('jarvis_perfil','jarvis_seguir','jarvis_desfazer','jarvis_atalhos')");
    return { detalhe: casos.length + ' jeitos de pedir' };
  });

  console.log('== Jarvis: radar de tendências (fontes simuladas) ==');
  await teste('jarvis', 'radar coleta as fontes gratuitas, ranqueia por nicho (sem IA) e responde ao comando "radar"', async () => {
    sql("INSERT INTO configuracoes (chave, valor) VALUES ('jarvis_youtube_key', 'AIzaTESTE_chave_de_teste_123456') ON CONFLICT (chave) DO UPDATE SET valor=EXCLUDED.valor");
    const ad = await sessao(FIX.admin.email); const t = await csrfDe(ad, '/admin/jarvis.php?aba=radar');
    const r = await (await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'radar_atualizar' }, headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
    exigir(r.ok && r.itens >= 8, 'coleta falhou: ' + JSON.stringify(r).slice(0, 200));
    exigir(r.fontes.trends_BR >= 3 && r.fontes.trends_US >= 3 && r.fontes.noticias >= 2 && r.fontes.youtube === 1 && r.fontes.formatos === 5 && r.fontes.hn === undefined, 'fontes: ' + JSON.stringify(r.fontes));
    // radar VIRAL: o que já viraliza e o que o público geral sente (golpe no WhatsApp) fica acima do bastidor (OpenAI lançou modelo)
    const pts = (like) => +sql(`SELECT pontos FROM jarvis_trends WHERE titulo LIKE '${like}' LIMIT 1`);
    const top = sql("SELECT titulo || ' | ' || COALESCE(nicho,'-') FROM jarvis_trends ORDER BY pontos DESC LIMIT 1");
    exigir(/viralizar no TikTok/.test(top), 'o vídeo já viralizando deveria liderar: ' + top);
    exigir(pts('Golpe novo no WhatsApp%') > pts('novo algoritmo do instagram%') - 30 && pts('Golpe novo no WhatsApp%') > pts('OpenAI lança%') + 40, 'golpe no WhatsApp deveria ficar bem acima do lançamento da OpenAI');
    exigir(pts('OpenAI lança%') < pts('Barbearias usam%') + 10 && /bastidor/.test(sql("SELECT ideia FROM jarvis_trends WHERE titulo LIKE 'OpenAI lança%'")), 'lançamento da OpenAI deveria cair e vir marcado como bastidor');
    const ideia = sql("SELECT ideia FROM jarvis_trends WHERE titulo LIKE 'Golpe novo no WhatsApp%'");
    exigir(/^Ângulo: Cuidado: Golpe novo no WhatsApp/.test(ideia) && /Formato: Reels/.test(ideia) && /Por que pode viralizar: .*(whatsapp|golpe)/i.test(ideia), 'ideia de vídeo viral incompleta: ' + ideia);
    exigir(+sql("SELECT count(*) FROM jarvis_trends WHERE fonte='formato' AND ideia LIKE 'Ângulo:%'") === 5, 'formatos que viralizam não entraram');
    exigir(+sql("SELECT pontos FROM jarvis_trends WHERE titulo LIKE 'final do campeonato%'") < pts('novo algoritmo do instagram%'), 'assunto fora de tecnologia não pode passar do de tecnologia');
    exigir(sql("SELECT COALESCE(nicho,'-') FROM jarvis_trends WHERE titulo LIKE 'final do campeonato%'") === '-', 'futebol não deveria cair num nicho');
    exigir(sql("SELECT count(*) FROM jarvis_trends WHERE link LIKE 'javascript%'") === '0', 'link javascript: gravado');
    exigir(sql("SELECT count(*) FROM jarvis_trends WHERE titulo = 'Pequenos negócios apostam em vendas pelo WhatsApp'") === '1', 'nome do jornal (com hífen) ficou no título');
    exigir(!/root:/.test(sql("SELECT string_agg(titulo, ' ') FROM jarvis_trends")), 'XXE: arquivo do servidor entrou no título');
    const c = await (await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'falar', texto: 'o que está em alta hoje?' }, headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
    exigir(c.intencao === 'radar' && c.fonte === 'regra' && /Radar de hoje — vídeos de tecnologia com mais chance de viralizar/.test(c.texto) && c.cartoes.length >= 1 && !/OpenAI lança/.test(c.texto), 'comando radar: ' + JSON.stringify(c).slice(0, 300));
    exigir(/^jarvis\.php\?aba=roteiros&trend=\d+&tema=/.test(c.cartoes[0].itens[0].link), 'o cartão do radar não leva ao roteiro do vídeo: ' + c.cartoes[0].itens[0].link);
    const h = await (await ad.get('/admin/jarvis.php?aba=radar')).text();
    exigir(!ERRO_PHP.test(h) && /novo algoritmo do instagram/.test(h) && /Radar de tendências virais/.test(h) && /Criar roteiro deste vídeo/.test(h) && /tema=Cuidado%3A%20Golpe/.test(h), 'aba Radar não mostrou as ideias virais');
    // roteiro por modelo segue a estrutura viral (gancho sem apresentação, demonstração, pedido de compartilhamento)
    await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'roteiro_criar', tema: 'Cuidado: golpe novo no WhatsApp', formato: 'reels', duracao: '30-60' } });
    const rot = JSON.parse(sql('SELECT conteudo FROM jarvis_roteiros ORDER BY id DESC LIMIT 1'));
    exigir(rot.cenas[0].tempo === '0-2s' && /sem "oi, gente"/.test(rot.cenas[0].visual) && /manda esse vídeo para quem precisa ver/i.test(rot.cta) && rot.hashtags.includes('#viral') && !rot.hashtags.includes('#empreendedorismo'), 'roteiro não seguiu a estrutura viral: ' + JSON.stringify(rot).slice(0, 300));
  });
  await teste('cron', 'backup diário: a 1ª execução do dia (depois das 3h) faz só o backup conferido; a seguinte roda as rotinas', async () => {
    sql("INSERT INTO configuracoes (chave, valor) VALUES ('cron_chave', 'chave-teste-cron') ON CONFLICT (chave) DO UPDATE SET valor=EXCLUDED.valor");
    sql("INSERT INTO configuracoes (chave, valor) VALUES ('backup_pasta', '/tmp/gds_bkp_funcional') ON CONFLICT (chave) DO UPDATE SET valor=EXCLUDED.valor");
    sql("DELETE FROM configuracoes WHERE chave IN ('backup_dia','cron_trava')");
    const ctx = await L.request.newContext({ baseURL: BASE });
    const cron = async () => JSON.parse(await (await ctx.get('/cron.php?chave=chave-teste-cron')).text());
    const hora = +sql("SELECT extract(hour from now() at time zone 'America/Sao_Paulo')::int");
    const r1 = await cron();
    if (hora >= 3) {
      exigir(r1.backup === 'ok' && r1.backup_linhas > 0 && !('jarvis_radar' in r1), '1ª execução: ' + JSON.stringify(r1));
      exigir(/"verificado":true/.test(sql("SELECT valor FROM configuracoes WHERE chave='backup_ultimo'")), 'backup sem conferência');
    }
    const r2 = await cron();
    exigir(!('backup' in r2) && ('cerebro_tarefas' in r2), '2ª execução não rodou as rotinas: ' + JSON.stringify(Object.keys(r2)));
    return { detalhe: hora >= 3 ? `backup de ${r1.backup_linhas} registros` : 'antes das 3h: só conferida a execução normal' };
  });
  await teste('jarvis', 'rotina da manhã: respeita o horário, roda uma vez por dia e guarda o resumo na conversa', async () => {
    sql("DELETE FROM configuracoes WHERE chave IN ('jarvis_radar_dia')");
    sql(`INSERT INTO configuracoes (chave, valor) VALUES ('jarvis_perfil', '{"radar":true,"radar_hora":"23:59","radar_whatsapp":false}') ON CONFLICT (chave) DO UPDATE SET valor=EXCLUDED.valor`);
    sql("INSERT INTO configuracoes (chave, valor) VALUES ('cron_chave', 'chave-teste-cron') ON CONFLICT (chave) DO UPDATE SET valor=EXCLUDED.valor");
    const ctx = await L.request.newContext({ baseURL: BASE });
    const cron = async () => JSON.parse(await (await ctx.get('/cron.php?chave=chave-teste-cron')).text()).jarvis_radar;
    const agora = new Date(); const hhmm = n => String(n).padStart(2, '0');
    let r = await cron(); exigir(typeof r === 'string' && /aguardando/.test(r), 'rodou antes do horário: ' + JSON.stringify(r));
    sql(`UPDATE configuracoes SET valor='{"radar":true,"radar_hora":"00:00","radar_whatsapp":false}' WHERE chave='jarvis_perfil'`);
    const antes = +sql("SELECT count(*) FROM jarvis_mensagens WHERE intencao='radar'");
    r = await cron(); exigir(r && r.itens >= 8, 'não rodou no horário: ' + JSON.stringify(r));
    exigir(+sql("SELECT count(*) FROM jarvis_mensagens WHERE intencao='radar'") === antes + 1, 'resumo não foi para a conversa');
    r = await cron(); exigir(r === 'feito hoje', 'rodou duas vezes no mesmo dia: ' + JSON.stringify(r));
    sql("DELETE FROM configuracoes WHERE chave='jarvis_perfil'");
  });
  await teste('jarvis', 'ajustes do radar: horário, nichos por botões e chave do YouTube mascarada', async () => {
    const ad = await sessao(FIX.admin.email); const t = await csrfDe(ad, '/admin/jarvis.php?aba=ajustes');
    await ad.post('/admin/jarvis.php', { multipart: { csrf_token: t, acao: 'ajustes', nome: 'Jarvis', tratamento: 'chefe', personalidade: 'parceiro', radar: '1', radar_hora: '06:45', radar_whatsapp: '1', velocidade: '1', ia: 'auto', limite_ia_dia: '10',
      'nicho_nome[]': 'Moda feminina', 'nicho_palavras[]': 'moda, vestido, look do dia', jarvis_youtube_key: 'AIzaNOVA_chave_teste_9876543210' } });
    const p = JSON.parse(sql("SELECT valor FROM configuracoes WHERE chave='jarvis_perfil'"));
    exigir(p.radar_hora === '06:45' && p.radar === true && p.nichos && p.nichos[0].nome === 'Moda feminina' && /look do dia/.test(p.nichos[0].palavras), JSON.stringify(p));
    exigir(sql("SELECT valor FROM configuracoes WHERE chave='jarvis_youtube_key'") === 'AIzaNOVA_chave_teste_9876543210', 'chave não salvou');
    const h = await (await ad.get('/admin/jarvis.php?aba=ajustes')).text();
    exigir(!h.includes('AIzaNOVA_chave_teste_9876543210') && /AIza••••••••3210/.test(h), 'chave do YouTube apareceu inteira na tela');
    sql("DELETE FROM configuracoes WHERE chave IN ('jarvis_perfil','jarvis_youtube_key')");
  });

  console.log('== Jarvis: roteiros ==');
  await teste('jarvis', 'roteiro pelo comando (formato e tema detectados, sem IA) e pelo formulário, com pacote completo', async () => {
    const ad = await sessao(FIX.admin.email); const t = await csrfDe(ad, '/admin/jarvis.php');
    const r = await (await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'falar', texto: 'Jarvis, faz um roteiro de carrossel sobre agendamento online para barbearias' }, headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
    exigir(r.intencao === 'roteiro' && r.fonte === 'regra' && /SLIDES:/.test(r.texto) && /GANCHOS:/.test(r.texto), 'comando: ' + JSON.stringify(r).slice(0, 220));
    const row = sql("SELECT formato || '|' || tema FROM jarvis_roteiros ORDER BY id DESC LIMIT 1");
    exigir(row === 'carrossel|agendamento online para barbearias', 'formato/tema: ' + row);
    await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'roteiro_criar', tema: 'Vendas pelo WhatsApp em 2027', formato: 'reels', duracao: '60-90' } });
    const c = JSON.parse(sql("SELECT conteudo FROM jarvis_roteiros ORDER BY id DESC LIMIT 1"));
    exigir(c.ganchos.length === 3 && c.cenas.length >= 6 && c.legenda && c.hashtags.length >= 3 && c.capa.titulo && c.audio && /QUERO|Comenta/.test(c.cta), 'pacote incompleto: ' + JSON.stringify(c).slice(0, 200));
    for (const f of ['stories', 'youtube']) {
      await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'roteiro_criar', tema: 'Tema de teste ' + f, formato: f } });
      const k = JSON.parse(sql("SELECT conteudo FROM jarvis_roteiros ORDER BY id DESC LIMIT 1"));
      exigir(f === 'stories' ? k.stories.length === 5 : k.capitulos.length >= 5, 'formato ' + f + ' incompleto');
    }
    const h = await (await ad.get('/admin/jarvis.php?aba=roteiros')).text(); exigir(!ERRO_PHP.test(h) && /Vendas pelo WhatsApp em 2027/.test(h), 'aba Roteiros');
  });
  await teste('jarvis', 'aprovar põe o roteiro PRONTO no plano de marketing (sem gastar IA); não aprova duas vezes; recusar funciona', async () => {
    const ad = await sessao(FIX.admin.email); const t = await csrfDe(ad, '/admin/jarvis.php?aba=roteiros');
    const id = sql("SELECT id FROM jarvis_roteiros WHERE formato='reels' AND status='rascunho' ORDER BY id DESC LIMIT 1");
    await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'roteiro_aprovar', id } });
    // "amanhã" no fuso da plataforma (São Paulo); o psql do teste roda em UTC e, entre 21h e 0h, o CURRENT_DATE dele já é o dia seguinte
    const item = sql(`SELECT i.status || '|' || i.tipo || '|' || p.nome || '|' || (i.data > (NOW() AT TIME ZONE 'America/Sao_Paulo')::date)::text FROM jarvis_roteiros r JOIN marketing_itens i ON i.id = r.marketing_item_id JOIN marketing_planos p ON p.id = i.plano_id WHERE r.id = ${id}`);
    exigir(item === 'pronto|reels|Roteiros do Jarvis|true', 'item no plano: ' + item);
    const post = JSON.parse(sql(`SELECT post FROM marketing_itens i JOIN jarvis_roteiros r ON r.marketing_item_id = i.id WHERE r.id = ${id}`));
    exigir(post.legenda && post.roteiro.length >= 5 && post.origem === 'jarvis', 'post incompleto');
    const n = sql('SELECT count(*) FROM marketing_itens');
    await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'roteiro_aprovar', id } });
    exigir(sql('SELECT count(*) FROM marketing_itens') === n, 'aprovou duas vezes');
    const id2 = sql("SELECT id FROM jarvis_roteiros WHERE status='rascunho' ORDER BY id DESC LIMIT 1");
    await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'roteiro_recusar', id: id2 } });
    exigir(sql(`SELECT status FROM jarvis_roteiros WHERE id=${id2}`) === 'recusado', 'recusar não funcionou');
    exigir(+sql("SELECT COALESCE(SUM(chamadas),0) FROM jarvis_uso_ia") === 0, 'gastou IA sem IA configurada');
  });

  console.log('== Jarvis: ações com aprovação ==');
  await teste('jarvis', 'sugere cobrança, lead quente e site em rascunho pelos dados reais, sem duplicar', async () => {
    sql(`INSERT INTO pagamentos_assinaturas (empresa_id, valor, vencimento, status) VALUES (${B.empresa_id}, 49.90, CURRENT_DATE - 5, 'atrasado')`);
    // pré-condições explícitas: a suíte de segurança (que roda antes no mesmo banco) mexe no cadastro da Empresa A
    sql(`UPDATE empresas SET status='ativo', whatsapp='11999990001' WHERE id=${A.empresa_id}`);
    sql(`UPDATE sites SET publicado=false WHERE empresa_id=${A.empresa_id}`);
    sql("INSERT INTO prospects (nome, categoria, cidade, whatsapp, status, quer_site_em, origem_id) VALUES ('Padaria Lead Quente', 'Padaria', 'Jundiaí', '11955554444', 'novo', NOW(), 'g:lead-quente')");
    const ad = await sessao(FIX.admin.email); const t = await csrfDe(ad, '/admin/jarvis.php?aba=aprovacoes');
    await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'acoes_gerar' } });
    const tipos = sql("SELECT string_agg(DISTINCT tipo, ',' ORDER BY tipo) FROM jarvis_acoes WHERE status='aguardando'");
    exigir(/cobranca/.test(tipos) && /lead/.test(tipos) && /rascunho/.test(tipos), 'tipos sugeridos: ' + tipos);
    const n = sql('SELECT count(*) FROM jarvis_acoes');
    await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'acoes_gerar' } });
    exigir(sql('SELECT count(*) FROM jarvis_acoes') === n, 'duplicou sugestões');
    const c = await (await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'falar', texto: 'o que tem para aprovar?' }, headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
    exigir(c.intencao === 'aprovacoes' && c.cartoes[0].itens.length >= 3, 'comando: ' + JSON.stringify(c).slice(0, 200));
    const h = await (await ad.get('/admin/jarvis.php?aba=aprovacoes')).text(); exigir(!ERRO_PHP.test(h) && /Padaria Lead Quente/.test(h) && /Aprovações \(\d+\)/.test(h), 'aba Aprovações');
  });
  await teste('jarvis', 'aprovar (mensagem editada, sem WhatsApp → link pronto), lead marcado como contatado, sem envio duplo; recusar', async () => {
    const ad = await sessao(FIX.admin.email); const t = await csrfDe(ad, '/admin/jarvis.php?aba=aprovacoes');
    const id = sql("SELECT id FROM jarvis_acoes WHERE tipo='lead' AND status='aguardando' AND alvo_nome='Padaria Lead Quente' LIMIT 1");
    await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'acao_aprovar', id, mensagem: 'Oi! Mensagem editada pelo dono.' } });
    const row = sql(`SELECT status || '|' || mensagem || '|' || resultado FROM jarvis_acoes WHERE id=${id}`);
    exigir(row.startsWith('manual|Oi! Mensagem editada pelo dono.|https://wa.me/5511955554444?text='), 'aprovação: ' + row);
    exigir(sql("SELECT status FROM prospects WHERE origem_id='g:lead-quente'") === 'contatado' && sql("SELECT (contatado_em IS NOT NULL)::text FROM prospects WHERE origem_id='g:lead-quente'") === 'true', 'lead não foi marcado');
    await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'acao_aprovar', id } });
    exigir(sql(`SELECT mensagem FROM jarvis_acoes WHERE id=${id}`) === 'Oi! Mensagem editada pelo dono.', 'reprocessou uma ação já decidida');
    const h = await (await ad.get('/admin/jarvis.php?aba=aprovacoes')).text(); exigir(/Abrir no WhatsApp/.test(h), 'botão do link pronto não apareceu');
    const id2 = sql("SELECT id FROM jarvis_acoes WHERE status='aguardando' LIMIT 1");
    await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'acao_recusar', id: id2 } });
    exigir(sql(`SELECT status FROM jarvis_acoes WHERE id=${id2}`) === 'recusada', 'recusar falhou');
  });

  console.log('== Jarvis: aprendizado e resultados ==');
  await teste('jarvis', 'aprendizado: aprovar sobe o nicho no radar, recusar desce (sem IA)', async () => {
    const ad = await sessao(FIX.admin.email); const t = await csrfDe(ad, '/admin/jarvis.php?aba=radar');
    await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'radar_atualizar' }, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
    const antes = +sql("SELECT pontos FROM jarvis_trends WHERE titulo LIKE 'Barbearias usam agendamento%'");
    const trendRamo = sql("SELECT id FROM jarvis_trends WHERE titulo LIKE 'Barbearias usam agendamento%'");
    const trendMkt = sql("SELECT id FROM jarvis_trends WHERE titulo = 'novo algoritmo do instagram reels'");
    const antesMkt = +sql(`SELECT pontos FROM jarvis_trends WHERE id=${trendMkt}`);
    for (let i = 0; i < 3; i++) {
      await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'roteiro_criar', tema: 'Barbearia tema ' + i, formato: 'carrossel', trend_id: trendRamo } });
      await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'roteiro_aprovar', id: sql('SELECT max(id) FROM jarvis_roteiros') } });
      await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'roteiro_criar', tema: 'Instagram tema ' + i, formato: 'reels', trend_id: trendMkt } });
      await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'roteiro_recusar', id: sql('SELECT max(id) FROM jarvis_roteiros') } });
    }
    await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'radar_atualizar' }, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
    const depois = +sql("SELECT pontos FROM jarvis_trends WHERE titulo LIKE 'Barbearias usam agendamento%'");
    const depoisMkt = +sql("SELECT pontos FROM jarvis_trends WHERE titulo = 'novo algoritmo do instagram reels'");
    // o bônus tem limite de ±15: o nicho aprovado sobe até +15; o recusado desce até chegar a −15 (pode já ter começado negativo)
    // (o nicho pode já ter bônus de roteiros aprovados em testes anteriores: sobe até o teto de +15)
    exigir(depois > antes && depois - antes <= 15, `nicho aprovado deveria subir (máx. 15): ${antes}→${depois}`);
    exigir(+sql(`SELECT count(*) FROM jarvis_roteiros r JOIN jarvis_trends t ON t.id = r.trend_id WHERE r.tema LIKE 'Barbearia tema%'`) === 3, 'atualizar o radar no mesmo dia desligou os roteiros da tendência de origem');
    exigir(depoisMkt < antesMkt && antesMkt - depoisMkt <= 15, `nicho recusado deveria descer (máx. 15): ${antesMkt}→${depoisMkt}`);
    const ab = await (await ad.get('/admin/jarvis.php?aba=resultados')).text();
    const nRamo = sql(`SELECT nicho FROM jarvis_trends WHERE id=${trendRamo}`), nMkt = sql(`SELECT nicho FROM jarvis_trends WHERE id=${trendMkt}`);
    exigir(nRamo && nMkt && nRamo !== nMkt, `os dois assuntos deveriam cair em nichos diferentes: ${nRamo} × ${nMkt}`);
    exigir(ab.includes(`${nMkt}<small>nicho · desce 15 pontos no radar`) && ab.includes(`${nRamo}<small>nicho · sobe 15 pontos no radar`), 'aba Resultados não mostra o aprendizado com o limite');
    const f = await (await ad.get('/admin/jarvis.php?aba=roteiros')).text();
    exigir(/value="carrossel" checked/.test(f), 'formato preferido (carrossel) não veio marcado');
  });
  await teste('jarvis', 'resultados: lead chamado que virou cliente e cobrança paga depois do lembrete entram nas vendas geradas', async () => {
    sql("UPDATE prospects SET status='cliente' WHERE origem_id='g:lead-quente'");
    const pa = sql(`SELECT id FROM pagamentos_assinaturas WHERE empresa_id=${B.empresa_id} ORDER BY id DESC LIMIT 1`);
    const ac = sql(`SELECT id FROM jarvis_acoes WHERE tipo='cobranca' AND ref_id=${pa}`);
    sql(`UPDATE jarvis_acoes SET status='manual', decidido_em=NOW() - INTERVAL '1 hour' WHERE id=${ac}`);
    sql(`UPDATE pagamentos_assinaturas SET status='pago', pago_em=NOW() WHERE id=${pa}`);
    const ad = await sessao(FIX.admin.email); const t = await csrfDe(ad, '/admin/jarvis.php');
    const r = await (await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'falar', texto: 'o que funcionou essa semana?' }, headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
    exigir(r.intencao === 'resultados' && /1 lead virou cliente \(Padaria Lead Quente\)/.test(r.texto) && /1 cobrança paga.*R\$ 49,90/.test(r.texto), 'relatório: ' + r.texto.slice(0, 400));
    const h = await (await ad.get('/admin/jarvis.php?aba=resultados')).text();
    exigir(!ERRO_PHP.test(h) && /Placar das trends/.test(h) && h.includes('Radar · ' + sql("SELECT nicho FROM jarvis_trends WHERE titulo LIKE 'Barbearias usam%' LIMIT 1")) && /R\$ 49,90/.test(h), 'aba Resultados');
  });

  console.log('== Jarvis: WhatsApp (texto e áudio do dono) e concorrentes ==');
  await teste('jarvis', 'WhatsApp: mensagem do DONO vai para o Jarvis (não para a prospecção); de outro número não; áudio pedido ao conector', async () => {
    sql("INSERT INTO configuracoes (chave, valor) VALUES ('wa_api_tipo','ponte'),('wa_api_chave','chave-ponte-teste'),('wa_plataforma_ativo','1'),('prosp_whatsapp_alerta','11988887777') ON CONFLICT (chave) DO UPDATE SET valor=EXCLUDED.valor");
    const ctx = await L.request.newContext({ baseURL: BASE });
    const antes = +sql("SELECT count(*) FROM jarvis_mensagens WHERE papel='dono'");
    const r = await (await ctx.post('/api/whatsapp_ponte.php', { headers: { 'X-GDS-Chave': 'chave-ponte-teste', 'Content-Type': 'application/json' },
      data: JSON.stringify({ chave: 'chave-ponte-teste', estados: {}, resultados: [], recebidas: [
        { instancia: 'gds-plataforma', numero: '5511988887777', texto: 'Jarvis, quem eu preciso cobrar?', nome: 'Dono', id: 'm1', em: Math.floor(Date.now() / 1000) },
        { instancia: 'gds-plataforma', numero: '5511900001111', texto: 'oi, quero saber o preço', nome: 'Outro', id: 'm2', em: Math.floor(Date.now() / 1000) },
        { instancia: 'gds-plataforma', numero: '5511988887777', texto: '[áudio]', audio: 'AAAA', mime: 'audio/ogg; codecs=opus', nome: 'Dono', id: 'm3', em: Math.floor(Date.now() / 1000) }] }) })).json();
    exigir(r.ok && r.ouvir.includes('gds-plataforma') && r.audio_de.includes('5511988887777'), 'resposta da ponte: ' + JSON.stringify(r).slice(0, 200));
    // o Jarvis processa DEPOIS de responder ao conector: espera o último efeito (o aviso do áudio) com prazo
    await aguardar(() => +sql("SELECT count(*) FROM jarvis_historico WHERE detalhe LIKE 'Áudio não transcrito%'") >= 1);
    exigir(+sql("SELECT count(*) FROM jarvis_mensagens WHERE papel='dono'") === antes + 1, 'a mensagem do dono não chegou ao Jarvis (ou a de outro número chegou)');
    exigir(sql("SELECT texto FROM jarvis_mensagens WHERE papel='dono' ORDER BY id DESC LIMIT 1") === 'Jarvis, quem eu preciso cobrar?', 'texto errado');
    exigir(sql("SELECT intencao FROM jarvis_mensagens WHERE papel='jarvis' ORDER BY id DESC LIMIT 1") === 'cobrar', 'o Jarvis não respondeu com o comando certo');
    exigir(+sql("SELECT count(*) FROM jarvis_historico WHERE detalhe LIKE 'Áudio não transcrito%'") >= 1, 'áudio sem IA deveria ser avisado (sem gastar e sem quebrar)');
  });
  await teste('jarvis', 'concorrentes: recusa endereço interno, lê notícias e acusa a notícia nova; comparação de site acusa preço e seção', async () => {
    const ad = await sessao(FIX.admin.email); const t = await csrfDe(ad, '/admin/jarvis.php?aba=concorrentes');
    await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'conc_adicionar', nome: 'Interno', site: 'http://127.0.0.1:8090/' } });
    exigir(sql("SELECT count(*) FROM jarvis_concorrentes WHERE nome='Interno'") === '0', 'aceitou site interno (SSRF)');
    await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'conc_adicionar', nome: 'Agência Rival', instagram: '@rival.oficial' } });
    exigir(+sql("SELECT jsonb_array_length((retrato::jsonb)->'noticias') FROM jarvis_concorrentes WHERE nome='Agência Rival'") >= 1, 'primeira leitura sem notícias');
    sql(`UPDATE jarvis_concorrentes SET retrato = jsonb_set(retrato::jsonb, '{noticias}', ((retrato::jsonb)->'noticias') - 0)::text WHERE nome='Agência Rival'`);
    await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'conc_verificar' } });
    exigir(/Notícia nova/.test(sql("SELECT mudancas FROM jarvis_concorrentes WHERE nome='Agência Rival'")), 'não acusou a notícia nova');
    const h = await (await ad.get('/admin/jarvis.php?aba=concorrentes')).text(); exigir(!ERRO_PHP.test(h) && /Agência Rival/.test(h) && /@rival\.oficial/.test(h), 'aba Concorrentes');
    const out = require('child_process').execFileSync('php', ['-r', `require "config/db.php"; require "includes/migracoes.php"; require "includes/ia_helper.php"; require "includes/jarvis_concorrentes.php";
      $a = ['site' => ['titulo' => 'A', 'descricao' => '', 'secoes' => ['Planos'], 'precos' => ['R$ 99,90'], 'hash' => 'x', 'tamanho' => 100], 'noticias' => []];
      $b = ['site' => ['titulo' => 'A', 'descricao' => '', 'secoes' => ['Planos', 'Promoção de Natal'], 'precos' => ['R$ 79,90'], 'hash' => 'y', 'tamanho' => 120], 'noticias' => []];
      echo json_encode(jc_comparar($a, $b), JSON_UNESCAPED_UNICODE);`], { cwd: require('path').join(__dirname, '..', 'gds'), encoding: 'utf8', env: { ...process.env, GDS_DB_HOST: '/tmp', GDS_DB_PORT: process.env.GDS_DB_PORT || '5434', GDS_DB_NAME: 'gds_teste', GDS_DB_USER: 'postgres', GDS_DB_PASS: '', GDS_DB_SSLMODE: 'disable' } });
    exigir(/Seção nova: Promoção de Natal/.test(out) && /agora aparecem: R\$ 79,90/.test(out) && /saíram: R\$ 99,90/.test(out), 'comparação: ' + out);
  });

  console.log('== Jarvis: vendas (etapa 7) ==');
  await teste('jarvis', 'vendas: funil, lista do dia, quem sumiu, follow-up/reativar/fechar com aprovação e comandos sem IA', async () => {
    sql("UPDATE configuracoes SET valor='0' WHERE chave='prosp_auto'");
    sql("INSERT INTO prospects (nome, categoria, cidade, whatsapp, status, pontuacao, score_ia, origem_id) VALUES ('Barbearia Lista Dia', 'Barbearia', 'Itu', '11944443333', 'novo', 88, 91, 'g:lista-dia')");
    sql("INSERT INTO prospects (nome, categoria, cidade, whatsapp, status, passo, contatado_em, ultimo_envio_em, proximo_contato, origem_id) VALUES ('Pet Sumiu', 'Pet shop', 'Itu', '11944442222', 'contatado', 1, NOW() - INTERVAL '10 days', NOW() - INTERVAL '10 days', CURRENT_DATE - 1, 'g:sumiu')");
    sql("INSERT INTO prospects (nome, categoria, cidade, whatsapp, status, passo, contatado_em, ultimo_envio_em, origem_id) VALUES ('Oficina Fria', 'Oficina', 'Sorocaba', '11944441111', 'contatado', 3, NOW() - INTERVAL '45 days', NOW() - INTERVAL '45 days', 'g:frio')");
    sql("INSERT INTO prospects (nome, categoria, cidade, whatsapp, status, contatado_em, respondeu_em, origem_id) VALUES ('Salão Respondeu', 'Salão', 'Itu', '11944440000', 'respondeu', NOW() - INTERVAL '2 days', date_trunc('day', NOW()) + INTERVAL '10 hours', 'g:respondeu')");
    sql("INSERT INTO prospects (nome, categoria, cidade, whatsapp, status, origem_id) VALUES ('Doceria Aceitou', 'Doceria', 'Itu', '11944449999', 'negociando', 'g:aceitou')");
    const pFechar = sql("SELECT id FROM prospects WHERE origem_id='g:aceitou'");
    sql(`INSERT INTO comercial_propostas (prospect_id, token, titulo, conteudo, valor, aceita_em) VALUES (${pFechar}, 'a1b2c3d4e5f6a7b8c9d0e1f2', 'Proposta Doceria', '{}', 79.9, NOW())`);
    const ad = await sessao(FIX.admin.email); const t = await csrfDe(ad, '/admin/jarvis.php?aba=vendas');
    const h = await (await ad.get('/admin/jarvis.php?aba=vendas')).text();
    exigir(!ERRO_PHP.test(h) && /Funil \(30 dias\)/.test(h) && /Barbearia Lista Dia/.test(h) && /Pet Sumiu/.test(h), 'aba Vendas');
    await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'acoes_gerar' } });
    const tipos = sql("SELECT string_agg(DISTINCT tipo, ',' ORDER BY tipo) FROM jarvis_acoes WHERE status='aguardando'");
    exigir(/followup/.test(tipos) && /reativar/.test(tipos) && /fechar/.test(tipos), 'ações de vendas: ' + tipos);
    // preparar o 1º contato do lead da lista e aprovar (sem WhatsApp → link pronto) avança a cadência
    const idL = sql("SELECT id FROM prospects WHERE origem_id='g:lista-dia'");
    await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'venda_preparar', id: idL } });
    const ac = sql(`SELECT id FROM jarvis_acoes WHERE tipo='contato' AND ref_id=${idL} AND status='aguardando'`);
    exigir(ac, 'primeiro contato não foi preparado');
    exigir(/Barbearia Lista Dia/.test(sql(`SELECT mensagem FROM jarvis_acoes WHERE id=${ac}`)), 'mensagem sem o nome do lead');
    await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'acao_aprovar', id: ac } });
    exigir(sql(`SELECT passo || '|' || (contatado_em IS NOT NULL) || '|' || status FROM prospects WHERE id=${idL}`) === '1|true|contatado', 'cadência não avançou: ' + sql(`SELECT passo || '|' || status FROM prospects WHERE id=${idL}`));
    // fechar: cria o cliente (empresa + site) pelo fechamento da vendedora IA
    const af = sql(`SELECT id FROM jarvis_acoes WHERE tipo='fechar' AND ref_id=${pFechar}`);
    await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'acao_aprovar', id: af } });
    const rf = sql(`SELECT status || '|' || COALESCE(resultado,'') FROM jarvis_acoes WHERE id=${af}`);
    exigir(rf.startsWith('executada|Cliente criado') && sql(`SELECT (empresa_id IS NOT NULL)::text FROM prospects WHERE id=${pFechar}`) === 'true', 'fechar: ' + rf);
    // comandos
    const fala = async (texto) => (await (await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'falar', texto }, headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json());
    let c = await fala('como estão as vendas?'); exigir(c.intencao === 'vendas' && /Previsão do mês/.test(c.texto), 'vendas: ' + JSON.stringify(c).slice(0, 160));
    c = await fala('quem sumiu?'); exigir(c.intencao === 'sumiram' && /Pet Sumiu/.test(JSON.stringify(c.cartoes)), 'sumiram: ' + JSON.stringify(c).slice(0, 160));
    c = await fala('o cliente disse que tá caro'); exigir(c.intencao === 'objecao' && /Quanto custa/.test(c.texto), 'objeção: ' + JSON.stringify(c).slice(0, 160));
    c = await fala('simular preço 100 com 10% de desconto'); exigir(c.intencao === 'simular' && /R\$\s?90,00/.test(c.texto), 'simular: ' + c.texto);
    exigir(+sql("SELECT COALESCE(SUM(chamadas),0) FROM jarvis_uso_ia") === 0, 'gastou IA nos comandos de vendas');
  });
  await teste('comercial', 'proposta vira contrato: aceite exige nome e concordância e grava quem, quando e a cópia dos termos', async () => {
    sql("INSERT INTO prospects (nome, whatsapp, status, origem_id) VALUES ('Lead Contrato', '11933332222', 'novo', 'g:contrato')");
    const pid = sql("SELECT id FROM prospects WHERE origem_id='g:contrato'");
    const tk = 'c0ffee00c0ffee00c0ffee00c0ffee00';
    sql(`INSERT INTO comercial_propostas (prospect_id, token, titulo, conteudo, valor) VALUES (${pid}, '${tk}', 'Proposta Contrato', '{"plano":{"nome":"Essencial","valor":59.9,"ciclo":"mensal"}}', 59.9)`);
    const ctx = await L.request.newContext({ baseURL: BASE, maxRedirects: 0 });
    const pg = await (await ctx.get('/site/proposta.php?t=' + tk)).text();
    exigir(!ERRO_PHP.test(pg) && /Termos do serviço/.test(pg) && /R\$ 59,90 por mês/.test(pg), 'página sem os termos');
    await ctx.post('/site/proposta.php', { form: { t: tk, aceitar: '1', nome: 'Zé' } });
    exigir(sql(`SELECT (aceita_em IS NULL)::text FROM comercial_propostas WHERE token='${tk}'`) === 'true', 'aceitou sem nome completo e sem concordar');
    const r = await ctx.post('/site/proposta.php', { form: { t: tk, aceitar: '1', nome: 'Maria <b>Silva</b>', doc: '123.456.789-09', concordo: '1' } });
    exigir(r.status() === 303, 'aceite válido não redirecionou: ' + r.status());
    const row = sql(`SELECT aceite_nome || '|' || aceite_doc || '|' || (aceita_em IS NOT NULL) || '|' || (termos LIKE '%R$ 59,90 por mês%') FROM comercial_propostas WHERE token='${tk}'`);
    exigir(row === 'Maria Silva|12345678909|true|true', 'aceite gravado: ' + row);
    const depois = await (await ctx.get('/site/proposta.php?t=' + tk)).text();
    exigir(/Aceito por Maria Silva em/.test(depois) && !/<b>Silva/.test(depois), 'página depois do aceite');
  });

  await teste('comercial', 'proposta rápida: mostra criação + mensalidade + 7 dias grátis; o aceite põe o site no ar em teste, com cobrança no fim e sem virar "fechado"', async () => {
    const pid = sql("INSERT INTO prospects (nome, categoria, whatsapp, status, origem_id) VALUES ('Lead Teste Gratis', 'Barbearia', '5511933334444', 'negociando', 'g:rapida') RETURNING id").split('\n')[0];
    const tk = 'abcabc00abcabc00abcabc00abcabc00';
    sql(`INSERT INTO comercial_propostas (prospect_id, token, titulo, conteudo, valor) VALUES (${pid}, '${tk}', 'Site profissional para Lead Teste Gratis', '{"rapida":true,"plano":{"nome":"Site completo","valor":149.9,"ciclo":"mensal"},"criacao":1000,"teste_dias":7,"empresa":{"nome":"Lead Teste Gratis"}}', 149.9)`);
    const ctx = await L.request.newContext({ baseURL: BASE, maxRedirects: 0 });
    const pg = await (await ctx.get('/site/proposta.php?t=' + tk)).text();
    exigir(!ERRO_PHP.test(pg) && /Criação do site/.test(pg) && /R\$ 1\.000,00/.test(pg) && /R\$ 149,90/.test(pg) && /7 dias grátis com o site no ar/.test(pg), 'proposta rápida sem criação/mensalidade/teste');
    const r = await ctx.post('/site/proposta.php', { form: { t: tk, aceitar: '1', nome: 'Joana Teste', concordo: '1' } });
    exigir(r.status() === 303, 'aceite não redirecionou: ' + r.status());
    let emp = '';
    for (let i = 0; i < 40 && !emp; i++) { await new Promise((ok) => setTimeout(ok, 500)); emp = sql(`SELECT coalesce(empresa_id::text,'') FROM prospects WHERE id=${pid}`); }
    exigir(emp !== '', 'o aceite não colocou o site no ar');
    const e = sql(`SELECT (teste_ate::date - CURRENT_DATE) || ',' || (SELECT valor || ',' || (vencimento - CURRENT_DATE) || ',' || status FROM pagamentos_assinaturas WHERE empresa_id=${emp}) FROM empresas WHERE id=${emp}`);
    exigir(e === '7,1149.90,7,pendente', 'teste/cobrança errados: ' + e);
    exigir(sql(`SELECT status FROM prospects WHERE id=${pid}`) === 'negociando', 'virou fechado sem pagamento');
    const ok = await (await ctx.get('/site/proposta.php?t=' + tk + '&ok=1')).text();
    exigir(/entrando no ar agora/.test(ok), 'mensagem pós-aceite não explica o teste');
    sql(`DELETE FROM empresas WHERE id=${emp}`); sql(`DELETE FROM prospects WHERE id=${pid}`);
  });
  await teste('comercial', '"fechado" só com pagamento: o painel recusa marcar fechado um lead sem recebimento', async () => {
    const pid = sql("INSERT INTO prospects (nome, whatsapp, status, origem_id) VALUES ('Lead Sem Pagar', '5511933335555', 'negociando', 'g:sempagar') RETURNING id").split('\n')[0];
    const ad = await sessao(FIX.admin.email); const t = await csrfDe(ad, '/admin/prospeccao.php');
    const r = await (await ad.post('/admin/prospeccao.php', { form: { csrf_token: t, acao: 'status', id: pid, status: 'fechado' } })).json();
    exigir(!r.ok && /pagamento confirmado/.test(r.erro || ''), 'aceitou fechado sem pagamento: ' + JSON.stringify(r));
    exigir(sql(`SELECT status FROM prospects WHERE id=${pid}`) === 'negociando', 'status mudou');
    sql(`DELETE FROM prospects WHERE id=${pid}`);
  });

  console.log('== Jarvis: dinheiro (etapa 8) ==');
  await teste('jarvis', 'dinheiro: despesas por texto e no painel, custo fixo, lucro, régua de cobrança, segunda via e reajuste sem IA', async () => {
    const nomeB = sql(`SELECT nome FROM empresas WHERE id=${B.empresa_id}`);
    sql(`UPDATE empresas SET status='ativo', whatsapp='11988887777' WHERE id=${B.empresa_id}`);
    sql(`INSERT INTO pagamentos_assinaturas (empresa_id, valor, vencimento, status) VALUES (${B.empresa_id}, 59.90, CURRENT_DATE + 2, 'pendente')`);
    const paAntes = sql(`SELECT id FROM pagamentos_assinaturas WHERE empresa_id=${B.empresa_id} AND vencimento = CURRENT_DATE + 2 ORDER BY id DESC LIMIT 1`);
    sql(`INSERT INTO pagamentos_assinaturas (empresa_id, valor, vencimento, status, pago_em) VALUES (${B.empresa_id}, 100, CURRENT_DATE, 'pago', NOW())`);
    const ad = await sessao(FIX.admin.email); const t = await csrfDe(ad, '/admin/jarvis.php?aba=dinheiro');
    const fala = async (texto) => (await (await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'falar', texto }, headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json());
    // despesa pela conversa (categoria descoberta) e custo fixo pelo painel
    let c = await fala('gastei 50 de anúncio no Instagram'); exigir(c.intencao === 'despesa' && /R\$\s?50,00/.test(c.texto), 'despesa: ' + JSON.stringify(c).slice(0, 160));
    exigir(sql("SELECT categoria || '|' || valor || '|' || origem FROM jarvis_despesas WHERE NOT fixa ORDER BY id DESC LIMIT 1") === 'anuncio|50.00|conversa', 'despesa gravada: ' + sql("SELECT categoria || '|' || valor FROM jarvis_despesas ORDER BY id DESC LIMIT 1"));
    c = await fala('paguei 29,90 da Hostinger por mês'); exigir(sql("SELECT categoria || '|' || valor || '|' || fixa FROM jarvis_despesas ORDER BY id DESC LIMIT 1") === 'hospedagem|29.90|true', 'custo fixo pela conversa');
    await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'despesa_adicionar', descricao: 'Supabase', valor: '20', categoria: '', fixa: '1' } });
    exigir(sql("SELECT categoria || '|' || fixa FROM jarvis_despesas WHERE descricao='Supabase'") === 'hospedagem|true', 'custo fixo pelo painel');
    // aba e números: 100 entrou, 99,90 de despesa no mês → lucro 0,10
    const h = await (await ad.get('/admin/jarvis.php?aba=dinheiro&reajuste=10')).text();
    exigir(!ERRO_PHP.test(h) && /Lucro do mês/.test(h) && /Previsão de caixa/.test(h) && /Pagando abaixo da tabela/.test(h) && /Com o reajuste/.test(h), 'aba Dinheiro');
    c = await fala('como está o dinheiro?');
    const mm = c.texto.match(/entraram R\$\s?([\d.]+,\d{2}) e saíram R\$\s?([\d.]+,\d{2}) em despesas: lucro de ([-−]?)R\$\s?([\d.]+,\d{2})/);
    const num = (x) => +x.replace(/\./g, '').replace(',', '.');
    exigir(c.intencao === 'dinheiro' && mm && mm[2] === '99,90' && Math.abs(num(mm[1]) - num(mm[2]) - (mm[3] ? -1 : 1) * num(mm[4])) < 0.01, 'dinheiro: ' + c.texto);
    // régua: vence em 2 dias → lembrete; idempotente
    await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'acoes_gerar' } });
    await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'acoes_gerar' } });
    exigir(sql(`SELECT COUNT(*) || '|' || MIN(tipo) FROM jarvis_acoes WHERE chave='cobranca:${paAntes}:antes'`) === '1|lembrete', 'régua: lembrete antes do vencimento');
    // segunda via pela conversa vai para aprovação (não envia sozinha)
    c = await fala('manda a segunda via da ' + nomeB); exigir(c.intencao === 'segunda_via' && /Aprovações/.test(c.texto), 'segunda via: ' + c.texto);
    exigir(sql("SELECT status FROM jarvis_acoes WHERE tipo='segunda_via' ORDER BY id DESC LIMIT 1") === 'aguardando', 'segunda via não ficou aguardando aprovação');
    c = await fala('e se eu subir 10%?'); exigir(c.intencao === 'reajuste' && /Subindo 10%/.test(c.texto), 'reajuste: ' + c.texto);
    // apagar avulsa some; desligar fixa mantém o histórico
    const idAv = sql("SELECT id FROM jarvis_despesas WHERE NOT fixa ORDER BY id DESC LIMIT 1"); const idFx = sql("SELECT id FROM jarvis_despesas WHERE descricao='Supabase'");
    await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'despesa_remover', id: idAv } });
    await ad.post('/admin/jarvis.php', { form: { csrf_token: t, acao: 'despesa_remover', id: idFx } });
    exigir(sql(`SELECT COUNT(*) FROM jarvis_despesas WHERE id=${idAv}`) === '0' && sql(`SELECT (encerrada_em IS NOT NULL)::text FROM jarvis_despesas WHERE id=${idFx}`) === 'true', 'remover/desligar despesa');
    exigir(+sql("SELECT COALESCE(SUM(chamadas),0) FROM jarvis_uso_ia") === 0, 'gastou IA nos comandos de dinheiro');
    sql("DELETE FROM jarvis_despesas"); sql(`DELETE FROM pagamentos_assinaturas WHERE empresa_id=${B.empresa_id} AND (vencimento = CURRENT_DATE + 2 OR valor = 100)`);
  });

  console.log('== Vendedores (equipe de vendas) ==');
  await teste('vendedores', 'vendedor chama no WhatsApp com o nome dele, fecha a venda (cria o cliente) e o admin libera a comissão', async () => {
    const v1 = await sessao(FIX.V1.email); exigir(v1._ok, 'vendedor não entrou'); const t = await csrfDe(v1, '/vendedor/leads.php'); const l = FIX.V1.lead_id;
    let r = await v1.post('/vendedor/leads.php', { form: { csrf_token: t, acao: 'chamar', id: l } });
    const wa = decodeURIComponent(r.headers()['location'] || '');
    exigir(/^https:\/\/wa\.me\/55\d+\?text=/.test(wa) && /Vendedor/.test(wa), 'link do WhatsApp sem o nome do vendedor: ' + wa.slice(0, 120));
    exigir(sql(`SELECT status FROM prospects WHERE id=${l}`) === 'contatado', 'não marcou como chamado');
    r = await v1.post('/vendedor/leads.php', { form: { csrf_token: t, acao: 'fechar', id: l, valor_criacao: '1000', plano_id: FIX.plano_basico } });
    exigir(/f=fechado/.test(r.headers()['location'] || ''), 'venda não foi registrada: ' + r.status());
    const tela = await (await v1.get('/vendedor/leads.php?f=fechado')).text();
    exigir(/Venda registrada/.test(tela) && /Senha<\/dt><dd>[A-Za-z0-9]{8,}/.test(tela), 'não mostrou o acesso do cliente');
    exigir(sql(`SELECT valor_criacao||'|'||comissao||'|'||status FROM vendas_vendedor WHERE prospect_id=${l}`) === '1000.00|500.00|aguardando', 'venda gravada errada');
    exigir(sql(`SELECT e.status FROM prospects p JOIN empresas e ON e.id=p.empresa_id WHERE p.id=${l}`) === 'pendente', 'empresa do cliente não foi criada');
    const ad = await sessao(FIX.admin.email); const ta = await csrfDe(ad, '/admin/vendedores.php');
    const vid = sql(`SELECT id FROM vendas_vendedor WHERE prospect_id=${l}`);
    // Regra (missão mestra): a comissão só é liberada com recebimento confirmado do cliente
    await ad.post('/admin/vendedores.php', { form: { csrf_token: ta, acao: 'venda', id: vid, para: 'pago' } });
    exigir(sql(`SELECT status FROM vendas_vendedor WHERE id=${vid}`) === 'aguardando', 'comissão liberada sem pagamento confirmado do cliente');
    const empV = sql(`SELECT empresa_id FROM vendas_vendedor WHERE id=${vid}`);
    const pgV = sql(`INSERT INTO pagamentos_assinaturas (empresa_id, valor, vencimento, status) VALUES (${empV}, 1000, CURRENT_DATE, 'pendente') RETURNING id`).split('\n')[0];
    const tf = await csrfDe(ad, '/admin/financeiro.php');
    await ad.post('/admin/financeiro.php', { form: { csrf_token: tf, marcar_pago: '1', pagamento_id: pgV, metodo: 'pix' } });
    exigir(sql(`SELECT status FROM vendas_vendedor WHERE id=${vid}`) === 'pago', 'a baixa do cliente não liberou a comissão');
    const ini = await (await v1.get('/vendedor/index.php')).text();
    exigir(/Liberada para receber<\/div><div class="value">R\$ 500,00/.test(ini), 'comissão liberada não aparece para o vendedor');
    exigir(!/Recorrente|MRR|Recebido no mês/.test(ini), 'tela do vendedor mostra o financeiro da plataforma');
    await ad.post('/admin/vendedores.php', { form: { csrf_token: ta, acao: 'venda', id: vid, para: 'comissao_paga' } });
    exigir(sql(`SELECT status FROM vendas_vendedor WHERE id=${vid}`) === 'comissao_paga', 'não marcou a comissão como paga');
  });
  await teste('vendedores', 'Jarvis do vendedor: apresentação, ganhos, simulador, preços, objeção e "sim" seguem a conversa, sem IA', async () => {
    const v1 = await sessao(FIX.V1.email); const t = await csrfDe(v1, '/vendedor/jarvis.php');
    const falar = async (texto) => (await v1.post('/vendedor/jarvis.php', { form: { csrf_token: t, acao: texto === null ? 'briefing' : 'falar', texto: texto || '', voz: '1' }, headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
    let r = await falar(null); exigir(r.ok && /Vendedor/.test(r.fala) && r.seguir, 'apresentação: ' + JSON.stringify(r).slice(0, 200));
    r = await falar('quanto ganho se fechar 10 sites'); exigir(r.intencao === 'simular' && /5\.000 reais/.test(r.fala), 'simulador: ' + r.fala);
    r = await falar('sim'); exigir(r.intencao === 'hoje' || /chamar|buscar/i.test(r.texto), '"sim" não seguiu: ' + r.texto);
    r = await falar('qual a taxa mínima?'); exigir(r.intencao === 'precos' && /1\.000 reais/.test(r.fala) && /100 reais/.test(r.fala), 'preços: ' + r.fala);
    r = await falar('o cliente achou caro'); exigir(r.intencao === 'objecao', 'objeção: ' + r.intencao);
    r = await falar('quanto já ganhei?'); exigir(r.intencao === 'ganhos' && /500 reais/.test(r.texto.replace('R$ 500,00', '500 reais')), 'ganhos: ' + r.texto);
    r = await falar('como está o dinheiro da plataforma e o MRR?'); exigir(!/recorrente|mrr/i.test(r.texto) || /sua parte|comiss/i.test(r.texto), 'vazou financeiro: ' + r.texto);
    const pg = await (await v1.get('/vendedor/jarvis.php')).text();
    exigir(/id="jvzNucleo"/.test(pg) && /quanto ganho se fechar 10 sites/i.test(pg), 'palco ou histórico ausente');
  });
  await teste('vendedores', 'kit de vendas: abas, mensagens preenchidas com o lead, proposta com mínimo, meta salva e apresentação do lead', async () => {
    const v1 = await sessao(FIX.V1.email); const l = FIX.V1.lead2_id; const ruins = [];
    for (const a of ['roteiros', 'objecoes', 'mensagens', 'calculadora', 'checklist', 'metas']) {
      const r = await v1.get('/vendedor/kit.php?aba=' + a); const t = await r.text();
      if (r.status() !== 200 || ERRO_PHP.test(t)) ruins.push(a + '=' + r.status());
    }
    exigir(!ruins.length, 'abas com problema: ' + ruins.join(', '));
    let t = await (await v1.get(`/vendedor/kit.php?aba=mensagens&lead=${l}`)).text();
    exigir(/Pet LEAD_V1/.test(t) && /\/previa\/[a-f0-9]{20}/.test(t) && /https:\/\/wa\.me\/55\d+\?text=/.test(t), 'mensagens não foram preenchidas com o lead');
    t = await (await v1.get('/vendedor/kit.php?aba=objecoes')).text();
    exigir((t.match(/<details class="vk-obj"/g) || []).length >= 15, 'faltam objeções');
    t = await (await v1.get(`/vendedor/proposta.php?id=${l}&valor=100&plano=999999`)).text();
    exigir(!ERRO_PHP.test(t) && /R\$ 1\.000,00/.test(t) && /Plano Basico/.test(t) && /Pet LEAD_V1/.test(t), 'proposta não respeitou o mínimo ou o plano');
    t = await (await v1.get(`/vendedor/apresentar.php?id=${l}`)).text();
    exigir(!ERRO_PHP.test(t) && /Pet LEAD_V1/.test(t) && /\/previa\//.test(t) && /Investimento/.test(t), 'apresentação do lead incompleta');
    t = await (await v1.get('/vendedor/apresentar.php?modo=pedido')).text();
    exigir(/Cardápio digital/.test(t), 'apresentação geral por ramo não mudou os benefícios');
    const tk = await csrfDe(v1, '/vendedor/kit.php?aba=metas');
    await v1.post('/vendedor/kit.php', { form: { csrf_token: tk, acao: 'meta', vendas: '8', contatos_dia: '20' } });
    exigir(sql(`SELECT valor FROM configuracoes WHERE chave='vend_meta_${FIX.V1.id}'`).includes('"vendas":8'), 'meta não salvou');
    t = await (await v1.get('/vendedor/index.php')).text();
    exigir(/de 8 venda\(s\)/.test(t) && /Dica do dia/.test(t), 'início sem meta ou dica');
    t = await (await v1.get('/vendedor/leads.php')).text();
    exigir(/apresentar\.php\?id=/.test(t) && /proposta\.php\?id=/.test(t), 'botões do kit faltando nos leads');
    const tj = await csrfDe(v1, '/vendedor/jarvis.php');
    const r = await (await v1.post('/vendedor/jarvis.php', { form: { csrf_token: tj, acao: 'falar', texto: 'o cliente disse que precisa falar com o sócio' }, headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
    exigir(r.intencao === 'objecao' && /prévia|resumo/i.test(r.texto), 'Jarvis não respondeu a objeção do sócio: ' + r.texto);
  });
  await teste('vendedores', 'admin cria o acesso do vendedor (senha mostrada uma vez) e o login abre a área do vendedor', async () => {
    const ad = await sessao(FIX.admin.email); const t = await csrfDe(ad, '/admin/vendedores.php');
    await ad.post('/admin/vendedores.php', { form: { csrf_token: t, acao: 'criar', nome: 'Vendedor Novo', email: 'vend.novo@teste.local', telefone: '11999998888' } });
    const pg = await (await ad.get('/admin/vendedores.php')).text(); const senha = (pg.match(/Senha<\/dt><dd>([A-Za-z0-9]+)/) || [])[1];
    exigir(senha, 'senha não apareceu');
    exigir(!/Senha<\/dt>/.test(await (await ad.get('/admin/vendedores.php')).text()), 'senha apareceu de novo');
    const c = await L.request.newContext({ baseURL: BASE, maxRedirects: 0 });
    const tk = ((await (await c.get('/login.php')).text()).match(/csrf-token" content="([a-f0-9]+)/) || [])[1];
    const r = await c.post('/login.php', { form: { csrf_token: tk, email: 'vend.novo@teste.local', senha } });
    exigir(r.headers()['location'] === '/vendedor/index.php', 'login do vendedor foi para ' + r.headers()['location']);
  });

  console.log('== App do painel (celular/Android) ==');
  await teste('app', 'manifesto do painel válido, ícones no ar e login com "manter conectado" marcado no app', async () => {
    const ctx = await L.request.newContext({ baseURL: BASE });
    const r = await ctx.get('/app/manifest.php');
    exigir(r.status() === 200 && /manifest\+json/.test(r.headers()['content-type'] || ''), 'manifesto: ' + r.status());
    const m = await r.json();
    exigir(m.start_url === '/login.php?app=1' && m.scope === '/' && m.display === 'standalone', 'manifesto: ' + JSON.stringify(m).slice(0, 200));
    for (const i of m.icons) exigir((await ctx.get(i.src)).status() === 200, 'ícone fora do ar: ' + i.src);
    exigir(m.icons.some(i => i.purpose === 'maskable' && i.sizes === '512x512'), 'falta ícone maskable 512');
    const login = await (await ctx.get('/login.php?app=1')).text();
    exigir(/rel="manifest" href="\/app\/manifest\.php"/.test(login) && /gds-app\.js/.test(login), 'login sem manifesto/registro do app');
    exigir(/name="lembrar" value="1" checked/.test(login), 'no app o "manter conectado" deveria vir marcado');
    exigir(!/name="lembrar" value="1" checked/.test(await (await ctx.get('/login.php')).text()), 'fora do app deveria vir desmarcado');
    exigir((await ctx.get('/gds-sw.js')).status() === 200, 'service worker fora do ar');
  });

  console.log('== Cérebro (memória de eventos, venda, custo de IA) ==');
  const phpCerebro = (codigo) => require('child_process').execFileSync('php', ['-r', `require "config/db.php"; require "includes/migracoes.php"; require "includes/ia_helper.php"; require "includes/cerebro.php"; ${codigo}`],
    { cwd: require('path').join(__dirname, '..', 'gds'), encoding: 'utf8', env: { ...process.env, GDS_DB_HOST: '/tmp', GDS_DB_PORT: process.env.GDS_DB_PORT || '5434', GDS_DB_NAME: 'gds_teste', GDS_DB_USER: 'postgres', GDS_DB_PASS: '', GDS_DB_SSLMODE: 'disable', GDS_GEMINI_BASE_URL: 'http://127.0.0.1:9' } });
  await teste('cerebro', 'eventos por gatilho: envio, resposta, venda, pagamento e agendamento entram na memória sem dado pessoal', async () => {
    const pid = +sql("INSERT INTO prospects (nome, telefone, whatsapp, status, passo, segmento_slug) VALUES ('Lead Cérebro', '11999990000', '5511999990000', 'novo', 0, 'barbearia') RETURNING id").split('\n')[0];
    sql(`UPDATE prospects SET passo=1, status='contatado', contatado_em=NOW() WHERE id=${pid}`);
    sql(`UPDATE prospects SET respondeu_em=NOW(), ia_intencao='preco' WHERE id=${pid}`);
    sql(`UPDATE prospects SET empresa_id=${A.empresa_id}, status='fechado' WHERE id=${pid}`);
    const tipos = sql(`SELECT string_agg(tipo, ',' ORDER BY id) FROM cerebro_eventos WHERE prospect_id=${pid}`);
    for (const t of ['lead_novo', 'msg_enviada', 'respondeu', 'intencao', 'venda']) exigir(tipos.split(',').includes(t), `faltou o evento ${t}: ${tipos}`);
    const antes = +sql("SELECT count(*) FROM cerebro_eventos WHERE tipo='pagamento'");
    const pg = +sql(`INSERT INTO pagamentos_assinaturas (empresa_id, valor, vencimento, status) VALUES (${A.empresa_id}, 500, CURRENT_DATE, 'pendente') RETURNING id`).split('\n')[0];
    sql(`UPDATE pagamentos_assinaturas SET status='pago', pago_em=NOW() WHERE id=${pg}`);
    exigir(+sql("SELECT count(*) FROM cerebro_eventos WHERE tipo='pagamento'") === antes + 1, 'pagamento não virou evento');
    exigir(sql(`SELECT valor FROM cerebro_eventos WHERE tipo='pagamento' ORDER BY id DESC LIMIT 1`) === '500.00', 'valor do pagamento errado');
    sql(`INSERT INTO agendamentos (empresa_id, data_hora, status, origem) VALUES (${A.empresa_id}, NOW() + interval '2 days', 'agendado', 'site')`);
    exigir(sql("SELECT ator FROM cerebro_eventos WHERE tipo='agendamento' ORDER BY id DESC LIMIT 1") === 'visitante', 'agendamento pelo site deveria ser do visitante');
    // LGPD: nenhum telefone, nome ou texto de mensagem na memória
    exigir(+sql("SELECT count(*) FROM cerebro_eventos WHERE meta::text ~ '\\d{10,}' OR meta::text ILIKE '%Lead Cérebro%'") === 0, 'dado pessoal entrou na memória');
    // um gatilho com problema nunca derruba a operação original
    sql(`UPDATE prospects SET status='negociando' WHERE id=${pid}`);
    exigir(sql(`SELECT status FROM prospects WHERE id=${pid}`) === 'negociando', 'a operação original falhou');
  });
  await teste('cerebro', 'teste A/B da 1ª mensagem decidido pela VENDA: aplica a vencedora, registra e o desfazer volta atrás', async () => {
    sql("DELETE FROM configuracoes WHERE chave IN ('prosp_ab_vencedora','cerebro_rotina_dia')"); sql("DELETE FROM cerebro_mudancas");
    sql(`INSERT INTO prospects (nome, status, passo, variante, contatado_em, respondeu_em)
         SELECT 'AB ' || g, CASE WHEN g % 2 = 1 AND g <= 21 THEN 'fechado' ELSE 'contatado' END, 1, CASE WHEN g % 2 = 1 THEN 'b' ELSE 'a' END,
                NOW() - interval '20 days', CASE WHEN g <= 20 THEN NOW() - interval '19 days' END
         FROM generate_series(1, 64) g`);
    const ad = await sessao(FIX.admin.email); const t = await csrfDe(ad, '/admin/cerebro.php');
    let h = await (await ad.get('/admin/cerebro.php?aba=aprendizado')).text();
    exigir(!ERRO_PHP.test(h) && /Teste da 1ª mensagem/.test(h) && /Custo de IA por recurso/.test(h), 'tela do cérebro com erro');
    await ad.post('/admin/cerebro.php', { form: { csrf_token: t, acao: 'rodar' } });
    exigir(sql("SELECT valor FROM configuracoes WHERE chave='prosp_ab_vencedora'") === 'b', 'a versão que mais vende (B) não foi aplicada');
    const mid = sql("SELECT id FROM cerebro_mudancas WHERE tipo='ab_vencedora' AND status='aplicada' ORDER BY id DESC LIMIT 1");
    exigir(mid !== '', 'a mudança não foi registrada');
    h = await (await ad.get('/admin/cerebro.php?aba=aprendizado')).text(); exigir(/em uso para todos/.test(h) && /Desfazer/.test(h), 'tela não mostra a vencedora e o desfazer');
    await ad.post('/admin/cerebro.php', { form: { csrf_token: t, acao: 'desfazer', id: mid } });
    exigir(sql("SELECT coalesce((SELECT valor FROM configuracoes WHERE chave='prosp_ab_vencedora'),'')") === '', 'desfazer não voltou a configuração');
    exigir(sql(`SELECT status FROM cerebro_mudancas WHERE id=${mid}`) === 'desfeita', 'mudança não ficou como desfeita');
    // sem venda, não decide (resposta sozinha não basta)
    sql("UPDATE prospects SET status='contatado' WHERE nome LIKE 'AB %'"); sql("DELETE FROM configuracoes WHERE chave='cerebro_rotina_dia'");
    await ad.post('/admin/cerebro.php', { form: { csrf_token: t, acao: 'rodar' } });
    exigir(sql("SELECT coalesce((SELECT valor FROM configuracoes WHERE chave='prosp_ab_vencedora'),'')") === '', 'decidiu o A/B sem nenhuma venda');
    // poucas vendas (3 × 0, o caso real de 2026-12): pode ser sorte, não decide
    sql("UPDATE prospects SET status='fechado' WHERE nome IN ('AB 1','AB 3','AB 5')"); sql("DELETE FROM configuracoes WHERE chave='cerebro_rotina_dia'");
    await ad.post('/admin/cerebro.php', { form: { csrf_token: t, acao: 'rodar' } });
    exigir(sql("SELECT coalesce((SELECT valor FROM configuracoes WHERE chave='prosp_ab_vencedora'),'')") === '', 'decidiu o A/B com só 3 vendas (sem confiança estatística)');
    sql("DELETE FROM prospects WHERE nome LIKE 'AB %'");
  });
  await teste('cerebro', 'custo de IA por recurso e teto mensal: passou do teto, a chamada nem sai', async () => {
    sql("INSERT INTO configuracoes (chave, valor) VALUES ('ia_provider','gemini'),('ia_api_key_gemini','chave-falsa-teste'),('ia_teto_mensal','0') ON CONFLICT (chave) DO UPDATE SET valor=EXCLUDED.valor");
    sql("DELETE FROM ia_uso");
    let out = phpCerebro(`$r = chamar_ia("Diga oi", 50, 3); echo json_encode(['ok' => $r['ok'], 'teto' => !empty($r['teto'])]);`);
    exigir(/"teto":false/.test(out), 'teto zerado não deveria bloquear: ' + out);
    exigir(+sql("SELECT coalesce(sum(chamadas),0) FROM ia_uso") === 1, 'a chamada não foi contada');
    const rec = sql("SELECT recurso FROM ia_uso LIMIT 1"); exigir(rec !== '' && rec !== 'desconhecido', 'recurso não identificado: ' + rec);
    sql("INSERT INTO ia_uso (dia, recurso, provedor, chamadas, custo_estimado) VALUES (CURRENT_DATE, 'teste/gasto', 'gemini', 1, 10)");
    sql("UPDATE configuracoes SET valor='5' WHERE chave='ia_teto_mensal'");
    out = phpCerebro(`$r = chamar_ia("Diga oi", 50, 3); echo json_encode(['ok' => $r['ok'], 'teto' => !empty($r['teto'])]);`);
    exigir(/"teto":true/.test(out), 'passou do teto e a IA foi chamada: ' + out);
    exigir(+sql("SELECT coalesce(sum(chamadas),0) FROM ia_uso WHERE recurso <> 'teste/gasto'") === 1, 'chamada bloqueada foi contada como feita');
    sql("UPDATE configuracoes SET valor='0' WHERE chave='ia_teto_mensal'"); sql("DELETE FROM configuracoes WHERE chave='ia_api_key_gemini'");
  });
  console.log('== Núcleo do Cérebro + Jarvis (fila, memória, controles, IA reserva) ==');
  const phpNucleo = (codigo) => phpCerebro(`require "includes/cerebro_nucleo.php"; ${codigo}`);
  await teste('nucleo', 'fila de tarefas: sem duplicata, prioridade, trava contra execução dupla, retentativa, recuperação e tipo desconhecido', async () => {
    sql("DELETE FROM cerebro_tarefas"); sql("DELETE FROM configuracoes WHERE chave IN ('cerebro_pausado','jarvis_auto_pausado','cerebro_emergencia')");
    let out = phpNucleo(`$a = cerebro_tarefa_criar('saude_plataforma', 'T1', ['chave' => 'k1', 'area' => 'produto']); $b = cerebro_tarefa_criar('saude_plataforma', 'T1 de novo', ['chave' => 'k1']);
      $c = cerebro_tarefa_criar('saude_plataforma', 'Segurança', ['chave' => 'k2', 'area' => 'seguranca']); echo json_encode([$a, $b, $c]);`);
    const [a, b, c] = JSON.parse(out);
    exigir(a && a === b, 'a mesma tarefa aberta foi duplicada: ' + out);
    exigir(+sql("SELECT count(*) FROM cerebro_tarefas WHERE chave='k1'") === 1, 'duplicou no banco');
    // segurança passa na frente; duas "pegadas" nunca devolvem a mesma tarefa
    out = phpNucleo(`$p1 = cerebro_tarefa_pegar('jarvis', 1); $p2 = cerebro_tarefa_pegar('jarvis', 1); $p3 = cerebro_tarefa_pegar('jarvis', 1); echo json_encode([$p1[0]['id'] ?? 0, $p2[0]['id'] ?? 0, count($p3)]);`);
    const [p1, p2, n3] = JSON.parse(out);
    exigir(p1 === c && p2 === a && n3 === 0, 'ordem ou trava errada: ' + out);
    // falha → volta com espera; esgotou → falhou; travada além do prazo → recuperada
    phpNucleo(`cerebro_tarefa_falhar(${a}, 'erro simulado');`);
    exigir(sql(`SELECT estado || ',' || (tentar_apos > NOW())::text FROM cerebro_tarefas WHERE id=${a}`) === 'nova,true', 'falha não voltou para a fila com espera');
    sql(`UPDATE cerebro_tarefas SET tentativas=3, estado='em_andamento', travada_ate=NOW() - interval '1 minute' WHERE id=${a}`);
    phpNucleo(`cerebro_tarefas_recuperar();`);
    exigir(sql(`SELECT estado FROM cerebro_tarefas WHERE id=${a}`) === 'falhou', 'tarefa interrompida e esgotada deveria falhar');
    exigir(+sql(`SELECT count(*) FROM cerebro_tarefa_log WHERE tarefa_id=${a}`) >= 4, 'linha do tempo da tarefa incompleta');
    // tipo sem executor não é "adivinhado"
    sql("DELETE FROM cerebro_tarefas");
    phpNucleo(`cerebro_tarefa_criar('apagar_tudo', 'Tipo malicioso', ['chave' => 'mal']);`);
    out = phpNucleo(`echo json_encode(cerebro_tarefas_rotina(5));`);
    exigir(sql("SELECT estado FROM cerebro_tarefas WHERE chave='mal'") === 'falhou', 'tipo desconhecido não falhou: ' + out);
    exigir(+sql("SELECT count(*) FROM cerebro_tarefas WHERE tipo='saude_plataforma' AND estado='concluida'") === 1, 'a rotina não agendou e executou a saúde: ' + out);
    const res = sql("SELECT resultado::text FROM cerebro_tarefas WHERE tipo='saude_plataforma'");
    exigir(/Banco na versão/.test(res) && /aguardando aprova/.test(res), 'saúde sem evidência real: ' + res);
    // concorrência real: dois processos pegando ao mesmo tempo nunca pegam a mesma tarefa
    sql("DELETE FROM cerebro_tarefas");
    phpNucleo(`for ($i = 0; $i < 6; $i++) cerebro_tarefa_criar('saude_plataforma', "C$i", ['chave' => "c$i"]);`);
    const cp = require('child_process');
    const rodar = () => new Promise(ok => { const pr = cp.execFile('php', ['-r', `require "config/db.php"; require "includes/migracoes.php"; require "includes/ia_helper.php"; require "includes/cerebro_nucleo.php"; $r = []; for ($i = 0; $i < 4; $i++) foreach (cerebro_tarefa_pegar('jarvis', 1) as $t) $r[] = $t['id']; echo json_encode($r);`],
      { cwd: require('path').join(__dirname, '..', 'gds'), env: { ...process.env, GDS_DB_HOST: '/tmp', GDS_DB_PORT: process.env.GDS_DB_PORT || '5434', GDS_DB_NAME: 'gds_teste', GDS_DB_USER: 'postgres', GDS_DB_PASS: '', GDS_DB_SSLMODE: 'disable' } }, (e, so) => ok(JSON.parse(so || '[]'))); });
    const [x1, x2] = await Promise.all([rodar(), rodar()]);
    const todos = [...x1, ...x2];
    exigir(todos.length === 6 && new Set(todos).size === 6, 'execução dupla entre processos: ' + JSON.stringify([x1, x2]));
    sql("DELETE FROM cerebro_tarefas");
  });
  await teste('nucleo', 'memória compartilhada: sem duplicata, versões, expirar e restaurar; Jarvis lembra e esquece nela; conhecimento de cliente não vaza no contexto', async () => {
    sql("DELETE FROM cerebro_conhecimento");
    let out = phpNucleo(`$a = cerebro_conhecimento_salvar('Barbearias respondem mais à tarde', ['tipo' => 'hipotese', 'categoria' => 'comercial', 'confianca' => 70, 'fonte' => 'funil 90 dias']);
      $b = cerebro_conhecimento_salvar('  barbearias   respondem mais à TARDE ', ['tipo' => 'hipotese', 'categoria' => 'comercial', 'confianca' => 70]);
      $c = cerebro_conhecimento_salvar('Barbearias respondem mais à tarde', ['tipo' => 'fato', 'categoria' => 'comercial', 'confianca' => 90, 'chave' => cerebro_chave_texto('Barbearias respondem mais à tarde')]);
      echo json_encode([$a, $b, $c]);`);
    const [k1, k2, k3] = JSON.parse(out);
    exigir(k1 && k1 === k2 && k2 === k3, 'texto igual duplicou: ' + out);
    exigir(sql(`SELECT versao || ',' || tipo FROM cerebro_conhecimento WHERE id=${k1}`) === '2,fato', 'atualização não virou versão nova');
    exigir(+sql(`SELECT count(*) FROM cerebro_conhecimento_versoes WHERE conhecimento_id=${k1}`) === 1, 'versão anterior não foi guardada');
    phpNucleo(`cerebro_conhecimento_status(${k1}, 'expirado', 'teste'); cerebro_conhecimento_restaurar(${k1}, 1);`);
    exigir(sql(`SELECT status || ',' || tipo FROM cerebro_conhecimento WHERE id=${k1}`) === 'ativo,hipotese', 'restaurar a versão 1 não funcionou');
    // contexto da IA: só da plataforma, confiança >= 60, ativo e válido
    phpNucleo(`cerebro_conhecimento_salvar('SEGREDO_EMPRESA_A prefere desconto', ['empresa_id' => ${A.empresa_id}, 'confianca' => 95, 'tipo' => 'fato']);
      cerebro_conhecimento_salvar('Palpite fraco', ['confianca' => 20]); cerebro_conhecimento_salvar('Vencido', ['confianca' => 90, 'valido_ate' => '2020-01-01']);`);
    out = phpNucleo(`echo json_encode(cerebro_conhecimento_contexto(30), JSON_UNESCAPED_UNICODE);`);
    exigir(/Barbearias/.test(out) && !/SEGREDO_EMPRESA_A|Palpite fraco|Vencido/.test(out), 'contexto da IA com item que não deveria: ' + out);
    phpNucleo(`cerebro_conhecimento_revisar_vencidos();`);
    exigir(sql("SELECT status FROM cerebro_conhecimento WHERE texto='Vencido'") === 'revisar', 'vencido não foi para revisão');
    // Jarvis: "lembre-se" vai para a memória compartilhada; "esquecer" expira lá
    const ad = await sessao(FIX.admin.email); const tj = await csrfDe(ad, '/admin/jarvis.php');
    await ad.post('/admin/jarvis.php', { form: { csrf_token: tj, acao: 'lembrar', texto: 'Prefiro relatórios curtos' } });
    const jid = sql("SELECT id FROM jarvis_memoria WHERE texto='Prefiro relatórios curtos' ORDER BY id DESC LIMIT 1");
    exigir(jid !== '', 'o Jarvis não guardou');
    exigir(sql(`SELECT origem || ',' || confianca || ',' || status FROM cerebro_conhecimento WHERE chave='jarvis_memoria:${jid}'`) === 'dono,100,ativo', 'memória do Jarvis não chegou ao Cérebro');
    await ad.post('/admin/jarvis.php', { form: { csrf_token: tj, acao: 'esquecer', id: jid } });
    exigir(sql(`SELECT status FROM cerebro_conhecimento WHERE chave='jarvis_memoria:${jid}'`) === 'expirado', 'esquecer no Jarvis não expirou no Cérebro');
    // nenhuma rotina consegue mexer nos controles do dono
    out = phpNucleo(`echo json_encode([cerebro_aplicar_config('cerebro_pausado', '0'), cerebro_aplicar_config('ia_teto_mensal', '999'), cerebro_aplicar_config('mkt_preco', '1')]);`);
    exigir(out === '[false,false,false]', 'o cérebro conseguiu mudar um limite do dono: ' + out);
    sql("DELETE FROM cerebro_conhecimento");
  });
  await teste('nucleo', 'controles: pausa e parada de emergência param a execução; IA reserva responde quando a principal cai; latência registrada', async () => {
    sql("DELETE FROM cerebro_tarefas");
    sql("INSERT INTO configuracoes (chave, valor) VALUES ('jarvis_auto_pausado','1') ON CONFLICT (chave) DO UPDATE SET valor=EXCLUDED.valor");
    let out = phpNucleo(`echo json_encode(cerebro_tarefas_rotina(5));`);
    exigir(/"jarvis":"pausado"/.test(out) && +sql("SELECT count(*) FROM cerebro_tarefas WHERE estado='concluida'") === 0, 'Jarvis pausado executou tarefa: ' + out);
    sql("UPDATE configuracoes SET valor='0' WHERE chave='jarvis_auto_pausado'");
    sql("INSERT INTO configuracoes (chave, valor) VALUES ('cerebro_emergencia','1') ON CONFLICT (chave) DO UPDATE SET valor=EXCLUDED.valor");
    out = phpNucleo(`echo json_encode(cerebro_tarefas_rotina(5));`);
    exigir(/emerg/.test(out) && +sql("SELECT count(*) FROM cerebro_tarefas WHERE estado='concluida'") === 0, 'parada de emergência não parou: ' + out);
    sql("UPDATE configuracoes SET valor='0' WHERE chave='cerebro_emergencia'"); sql("DELETE FROM cerebro_tarefas");
    // IA: Gemini fora do ar (porta fechada) → Groq/compatível OpenAI responde; as duas chamadas ficam medidas
    sql(`INSERT INTO configuracoes (chave, valor) VALUES ('ia_provider','gemini'),('ia_api_key_gemini','chave-falsa'),('ia_provider_reserva','openai'),('ia_api_key_openai','chave-falsa'),
         ('ia_openai_url','http://127.0.0.1:8095/openai/v1'),('ia_modelo_openai','teste'),('ia_teto_mensal','0') ON CONFLICT (chave) DO UPDATE SET valor=EXCLUDED.valor`);
    sql("DELETE FROM ia_uso");
    out = phpCerebro(`$r = chamar_ia("Diga oi", 50, 3); echo json_encode(['ok' => $r['ok'], 'reserva' => !empty($r['usou_reserva']), 'texto' => $r['texto'] ?? '']);`);
    exigir(/"ok":true/.test(out) && /"reserva":true/.test(out) && /IA reserva/.test(out), 'a IA reserva não assumiu: ' + out);
    exigir(sql("SELECT string_agg(provedor || ':' || falhas, ',' ORDER BY provedor) FROM ia_uso") === 'gemini:1,openai:0', 'falha/sucesso por provedor não registrado');
    exigir(+sql("SELECT ms_total FROM ia_uso WHERE provedor='openai'") > 0, 'latência não registrada');
    sql("DELETE FROM configuracoes WHERE chave IN ('ia_api_key_gemini','ia_api_key_openai','ia_provider_reserva','ia_openai_url','ia_modelo_openai')");
  });
  await teste('nucleo', 'central do Cérebro: abas sem erro; pausar, autorizar, cancelar e ensinar pelo painel; o Jarvis informa o status e aciona a parada por voz', async () => {
    const ad = await sessao(FIX.admin.email); const t = await csrfDe(ad, '/admin/cerebro.php');
    for (const aba of ['investigacoes', 'comercial', 'jarvis', 'engenharia', 'objetivos', 'tarefas', 'memoria', 'controles', 'linha', 'linha&dia=2026-01-01', 'comercial&dias=999']) {
      const h = await (await ad.get('/admin/cerebro.php?aba=' + aba)).text();
      exigir(!ERRO_PHP.test(h) && /Seções do Cérebro/.test(h), 'aba ' + aba + ' com erro');
    }
    await ad.post('/admin/cerebro.php', { form: { csrf_token: t, acao: 'controle', o_que: 'cerebro', ligar: '1', aba: 'controles' } });
    exigir(sql("SELECT valor FROM configuracoes WHERE chave='cerebro_pausado'") === '1', 'pausar pelo painel não funcionou');
    exigir(/Cérebro pausado/.test(await (await ad.get('/admin/cerebro.php')).text()), 'aviso de pausa não aparece');
    await ad.post('/admin/cerebro.php', { form: { csrf_token: t, acao: 'controle', o_que: 'cerebro', ligar: '0', aba: 'controles' } });
    await ad.post('/admin/cerebro.php', { form: { csrf_token: t, acao: 'metas', meta_vendas: '12', meta_mrr: '1.500,50', aba: 'objetivos' } });
    exigir(sql("SELECT valor FROM configuracoes WHERE chave='jarvis_meta_vendas'") === '12' && sql("SELECT valor FROM configuracoes WHERE chave='cerebro_meta_mrr'") === '1500.50', 'metas não salvaram');
    exigir(/meta R\$ 1\.500,50/.test(await (await ad.get('/admin/cerebro.php?aba=objetivos')).text()), 'meta de receita não aparece');
    sql("DELETE FROM configuracoes WHERE chave IN ('jarvis_meta_vendas','cerebro_meta_mrr')");
    const tid = phpNucleo(`echo cerebro_tarefa_criar('verificar', 'Conferir algo <script>window.__x=1</script>', ['destino' => 'dono', 'estado' => 'aguardando_aprovacao', 'chave' => 'painel1']);`);
    let h = await (await ad.get('/admin/cerebro.php?aba=tarefas')).text();
    exigir(h.includes('&lt;script&gt;') && !h.includes('<script>window.__x'), 'título da tarefa não foi escapado');
    await ad.post('/admin/cerebro.php', { form: { csrf_token: t, acao: 'tarefa', id: tid, op: 'aprovar', aba: 'tarefas' } });
    exigir(sql(`SELECT estado FROM cerebro_tarefas WHERE id=${tid}`) === 'nova', 'autorizar não liberou a tarefa');
    await ad.post('/admin/cerebro.php', { form: { csrf_token: t, acao: 'tarefa', id: tid, op: 'prioridade', valor: '99', aba: 'tarefas' } });
    exigir(sql(`SELECT prioridade FROM cerebro_tarefas WHERE id=${tid}`) === '99', 'prioridade não mudou');
    await ad.post('/admin/cerebro.php', { form: { csrf_token: t, acao: 'tarefa', id: tid, op: 'cancelar', aba: 'tarefas' } });
    exigir(sql(`SELECT estado FROM cerebro_tarefas WHERE id=${tid}`) === 'cancelada', 'cancelar não funcionou');
    h = await (await ad.get(`/admin/cerebro.php?aba=tarefas&estado=cancelada&log=${tid}`)).text();
    exigir(/Aprovada pelo dono/.test(h) && /Cancelada pelo dono/.test(h), 'histórico da tarefa não aparece');
    await ad.post('/admin/cerebro.php', { form: { csrf_token: t, acao: 'conh_salvar', texto: 'O plano mensal inclui suporte pelo WhatsApp', tipo: 'fato', categoria: 'produto', aba: 'memoria' } });
    exigir(sql("SELECT origem || ',' || confianca FROM cerebro_conhecimento WHERE texto='O plano mensal inclui suporte pelo WhatsApp'") === 'dono,100', 'ensinar pelo painel não gravou');
    const r = await ad.post('/admin/cerebro.php', { form: { csrf_token: t, acao: 'controle', o_que: 'tudo', ligar: '1' } });
    const st = typeof r.status === 'function' ? r.status() : r.status;
    exigir(st === 400, 'controle desconhecido deveria dar 400, deu ' + st);
    // Jarvis: status e parada de emergência por voz (retomar só pela tela)
    const tj = await csrfDe(ad, '/admin/jarvis.php');
    const fala = async (texto) => (await ad.post('/admin/jarvis.php', { form: { csrf_token: tj, acao: 'falar', texto }, headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
    let j = await fala('o que o cérebro está fazendo?');
    exigir(/Cérebro ativo/.test(j.texto || ''), 'Jarvis não informou o status do cérebro: ' + JSON.stringify(j).slice(0, 200));
    j = JSON.stringify(await fala('parada de emergência'));
    exigir(sql("SELECT valor FROM configuracoes WHERE chave='cerebro_emergencia'") === '1', 'a parada por voz não foi acionada: ' + j.slice(0, 200));
    exigir(sql("SELECT coalesce((SELECT valor FROM configuracoes WHERE chave='prosp_auto_pausa'),'')") !== '', 'a parada não pausou o piloto da prospecção');
    await ad.post('/admin/cerebro.php', { form: { csrf_token: t, acao: 'controle', o_que: 'emergencia', ligar: '0', aba: 'controles' } });
    exigir(sql("SELECT valor FROM configuracoes WHERE chave='cerebro_emergencia'") === '0', 'desligar a parada pela tela não funcionou');
    sql("DELETE FROM configuracoes WHERE chave='prosp_auto_pausa'"); sql("DELETE FROM cerebro_tarefas"); sql("DELETE FROM cerebro_conhecimento");
  });
  await teste('nucleo', 'sugestões do Jarvis: velhas (mais de 14 dias) e substituídas expiram sem apagar', async () => {
    sql("DELETE FROM jarvis_acoes WHERE chave LIKE 'teste_exp%'");
    sql(`INSERT INTO jarvis_acoes (chave, tipo, titulo, ref_id, criado_em) VALUES ('teste_exp1','lead','Velha',9001, NOW() - interval '20 days'),
         ('teste_exp2','reativar','Antiga do mesmo cliente',9002, NOW() - interval '3 days'),('teste_exp3','reativar','Nova do mesmo cliente',9002, NOW()),('teste_exp4','lead','Recente',9003, NOW())`);
    phpNucleo(`print_r(cerebro_exec_expirar_acoes([]));`);
    exigir(sql("SELECT string_agg(chave || ':' || status, ',' ORDER BY chave) FROM jarvis_acoes WHERE chave LIKE 'teste_exp%'") === 'teste_exp1:expirada,teste_exp2:expirada,teste_exp3:aguardando,teste_exp4:aguardando', 'expiração errada');
    const ad = await sessao(FIX.admin.email);
    const h = await (await ad.get('/admin/jarvis.php?aba=aprovacoes')).text();
    exigir(!ERRO_PHP.test(h) && /Expirou/.test(h), 'tela de aprovações não mostra as expiradas');
    sql("DELETE FROM jarvis_acoes WHERE chave LIKE 'teste_exp%'");
  });
  await teste('aprendizado', 'investigações: só com dado real, sem repetir, teto diário, resposta com evidência vira conhecimento versionado, problema vira tarefa, dado de cliente isolado', async () => {
    const phpA = (c) => phpCerebro(`require "includes/cerebro_nucleo.php"; require "includes/cerebro_aprendizado.php"; ${c}`);
    sql("DELETE FROM cerebro_perguntas"); sql("DELETE FROM cerebro_conhecimento"); sql("DELETE FROM cerebro_tarefas"); sql("DELETE FROM prospects WHERE nome LIKE 'Inv %'");
    // sem envios: nenhuma pergunta de funil nasce (nada de pergunta inventada)
    phpA(`cerebro_perguntas_gerar();`);
    exigir(+sql("SELECT count(*) FROM cerebro_perguntas WHERE investigador IN ('funil_grupo','melhor_grupo','objecao')") === 0, 'gerou pergunta comercial sem dados');
    exigir(+sql("SELECT count(*) FROM cerebro_perguntas WHERE investigador='rls'") === 1, 'a checagem de RLS não foi agendada');
    sql(`INSERT INTO prospects (nome, categoria, cidade, fonte, status, contatado_em, respondeu_em, passo) SELECT 'Inv '||g, CASE WHEN g%2=0 THEN 'Barbearia Inv' ELSE 'Pet Inv' END, 'Cidade Inv', 'google',
         CASE WHEN g%10=0 THEN 'fechado' ELSE 'contatado' END, NOW() - (g||' hours')::interval, CASE WHEN g%3=0 THEN NOW() - (g||' hours')::interval + INTERVAL '30 minutes' END, 1 FROM generate_series(1,80) g`);
    const n1 = +phpA(`echo cerebro_perguntas_gerar();`); const n2 = +phpA(`echo cerebro_perguntas_gerar();`);
    exigir(n1 > 0 && n2 === 0, `gerar de novo repetiu perguntas (${n1}, ${n2})`);
    exigir(+sql("SELECT count(*) FROM cerebro_perguntas WHERE assunto='funil:segmento:pet inv'") === 1, 'pergunta do ramo com dados não nasceu');
    const r = JSON.parse(phpA(`echo json_encode(cerebro_investigar(100, 30));`));
    exigir(r.falhas === 0 && r.respondidas > 0, 'investigação falhou: ' + JSON.stringify(r));
    exigir(+sql("SELECT count(*) FROM cerebro_perguntas WHERE estado='respondida' AND (evidencia IS NULL OR evidencia='')") === 0, 'resposta sem evidência');
    exigir(sql("SELECT resposta FROM cerebro_perguntas WHERE assunto='funil:segmento:pet inv'").includes('de 40 leads'), 'resposta do ramo não bate com os dados');
    exigir(sql("SELECT tipo || ',' || confianca FROM cerebro_conhecimento WHERE chave='inv:funil:segmento:pet inv'") === 'conclusao,75', 'conhecimento do ramo não foi salvo com confiança pela amostra');
    exigir(+sql("SELECT count(*) FROM cerebro_tarefas WHERE chave='problema:funil:segmento:pet inv' AND destino='dono'") === 1, 'ramo que responde e não fecha não virou tarefa');
    exigir(+sql("SELECT count(*) FROM cerebro_conhecimento c JOIN cerebro_perguntas p ON p.conhecimento_id=c.id WHERE p.estado='sem_dados'") === 0, 'pergunta sem dados virou conhecimento');
    // cliente: conhecimento com empresa_id, fora do contexto geral da IA
    exigir(+sql("SELECT count(*) FROM cerebro_conhecimento WHERE chave LIKE 'inv:cliente:%' AND empresa_id IS NOT NULL") >= 1, 'saúde do cliente não ficou ligada à empresa');
    exigir(!/Saúde \d+\/100/.test(phpA(`echo implode("\\n", cerebro_conhecimento_contexto(30));`)), 'dado de cliente entrou no contexto geral da IA');
    // nova semana com dado diferente: nova versão do mesmo conhecimento (não duplica)
    sql("UPDATE cerebro_perguntas SET chave = chave || ':velha'"); sql("UPDATE prospects SET status='fechado' WHERE nome='Inv 1'");
    phpA(`cerebro_perguntas_gerar(); cerebro_investigar(100, 30);`);
    exigir(sql("SELECT count(*) || ',' || max(versao) FROM cerebro_conhecimento WHERE chave='inv:funil:segmento:pet inv'") === '1,2', 'nova resposta não virou versão do mesmo conhecimento');
    exigir(+sql("SELECT count(*) FROM cerebro_tarefas WHERE chave='problema:funil:segmento:pet inv'") === 1, 'problema aberto foi duplicado');
    // teto diário e limite de tentativas
    sql("INSERT INTO cerebro_perguntas (chave, assunto, area, texto, investigador) SELECT 'teto'||g, 'teto', 'interna', 'x', 'rls' FROM generate_series(1,300) g");
    exigir(+phpA(`echo cerebro_perguntas_gerar();`) === 0, 'passou do teto de 300 por dia');
    sql("DELETE FROM cerebro_perguntas WHERE assunto='teto'");
    sql("INSERT INTO cerebro_perguntas (chave, assunto, area, texto, investigador, prioridade) VALUES ('ruim','ruim','interna','x','nao_existe',100)");
    for (let i = 0; i < 4; i++) phpA(`cerebro_investigar(1, 5);`);
    exigir(sql("SELECT estado || ',' || tentativas FROM cerebro_perguntas WHERE chave='ruim'") === 'falhou,3', 'pergunta com erro não parou em 3 tentativas');
    // painel: aba, botão e escape
    sql("INSERT INTO cerebro_perguntas (chave, assunto, area, texto, investigador, estado, resposta, evidencia) VALUES ('xss','xss','geral','<img src=x onerror=window.__q=1>','tendencia','respondida','<b>r</b>','e')");
    const ad = await sessao(FIX.admin.email); const t = await csrfDe(ad, '/admin/cerebro.php?aba=investigacoes');
    let h = await (await ad.get('/admin/cerebro.php?aba=investigacoes')).text();
    exigir(!ERRO_PHP.test(h) && /Investigações do Cérebro/.test(h) && h.includes('&lt;img src=x') && !h.includes('<img src=x'), 'aba de investigações com erro ou sem escape');
    await ad.post('/admin/cerebro.php', { form: { csrf_token: t, acao: 'pergunta_descartar', id: sql("SELECT id FROM cerebro_perguntas WHERE chave='ruim'"), aba: 'investigacoes' } });
    exigir(sql("SELECT estado FROM cerebro_perguntas WHERE chave='ruim'") === 'descartada', 'descartar não funcionou');
    sql("INSERT INTO configuracoes (chave, valor) VALUES ('cerebro_pausado','1') ON CONFLICT (chave) DO UPDATE SET valor='1'");
    const antes = +sql("SELECT count(*) FROM cerebro_perguntas");
    await ad.post('/admin/cerebro.php', { form: { csrf_token: t, acao: 'investigar', aba: 'investigacoes' } });
    exigir(+sql("SELECT count(*) FROM cerebro_perguntas") === antes, 'investigou com o Cérebro pausado');
    sql("UPDATE configuracoes SET valor='0' WHERE chave='cerebro_pausado'");
    sql("DELETE FROM prospects WHERE nome LIKE 'Inv %'"); sql("DELETE FROM cerebro_perguntas"); sql("DELETE FROM cerebro_tarefas"); sql("DELETE FROM cerebro_conhecimento");
  });
  await teste('prospeccao', 'cidade do lead vem do endereço do Google (não do termo da busca); "Brasil" não vira cidade', async () => {
    const lista = JSON.stringify([
      { origem_id: 'cid1', fonte: 'google', nome: 'Barbearia Cidade 1', categoria: 'barbearia', endereco: 'R. X, 39 - Jardim Irene, Santo André - SP, 09170-645', telefone: '', whatsapp: '', site: '', nota: null, avaliacoes: 0, maps_url: '' },
      { origem_id: 'cid2', fonte: 'google', nome: 'Barbearia Cidade 2', categoria: 'barbearia', endereco: 'Rua sem cidade', telefone: '', whatsapp: '', site: '', nota: null, avaliacoes: 0, maps_url: '' }]);
    for (const busca of ['Sao paulo', 'Brasil']) phpCerebro(`require "includes/prospeccao.php"; prosp_salvar_lista(json_decode(base64_decode("${Buffer.from(lista).toString('base64')}"), true), "barbearia", "${busca}");`);
    exigir(sql("SELECT cidade FROM prospects WHERE origem_id='cid1'") === 'Santo André', 'cidade do endereço não usada: ' + sql("SELECT cidade FROM prospects WHERE origem_id='cid1'"));
    exigir(sql("SELECT cidade FROM prospects WHERE origem_id='cid2'") === 'São Paulo', 'termo da busca não padronizado');
    sql("UPDATE prospects SET cidade=NULL WHERE origem_id='cid2'");
    phpCerebro(`require "includes/prospeccao.php"; prosp_salvar_lista([["origem_id" => "cid3", "fonte" => "google", "nome" => "B3", "categoria" => "x", "endereco" => "Rua sem cidade", "telefone" => "", "whatsapp" => "", "site" => "", "nota" => null, "avaliacoes" => 0, "maps_url" => ""]], "x", "Brasil");`);
    exigir(sql("SELECT coalesce(cidade,'') FROM prospects WHERE origem_id='cid3'") === '', '"Brasil" virou cidade');
    sql("DELETE FROM prospects WHERE origem_id IN ('cid1','cid2','cid3')");
  });
  await teste('comercial', 'política da IA (sistema de fechamento): preço oficial na hora com link de aceite e 7 dias, preço do lead quando o dono define, assistente virtual, nunca cria empresa sozinha; preço pelo painel; aprovação em lote', async () => {
    const cfgs = { wa_api_tipo: 'ponte', wa_api_chave: 'chave-ponte-teste', wa_plataforma_ativo: '1', prosp_ia_responde: 'auto', mkt_marca: 'GDS Teste', prosp_vendedor: 'Breno', prosp_inclui: 'agenda online e lembrete no WhatsApp', prosp_alerta_respostas: '0' };
    for (const [k, v] of Object.entries(cfgs)) sql(`INSERT INTO configuracoes (chave, valor) VALUES ('${k}', '${v}') ON CONFLICT (chave) DO UPDATE SET valor=EXCLUDED.valor`);
    sql("DELETE FROM cerebro_tarefas"); sql("DELETE FROM prospects WHERE nome='Com Teste'");
    const pid = sql("INSERT INTO prospects (nome, categoria, cidade, whatsapp, status, token, contatado_em, passo) VALUES ('Com Teste', 'Barbearia', 'Itu', '5511988887777', 'contatado', 'aa11bb22cc33dd44ee55ff66', NOW(), 1) RETURNING id").split('\n')[0];
    const fala = (txt) => phpCerebro(`require "includes/whatsapp.php"; require "includes/prospeccao.php"; require "includes/prospeccao_piloto.php"; $id = prosp_receber('5511988887777', ${JSON.stringify(txt)}, 'X', 'w' . bin2hex(random_bytes(5))); echo prosp_analisar_resposta($id);`);
    const ia = () => sql(`SELECT coalesce(string_agg(texto, ' || ' ORDER BY id), '') FROM whatsapp_mensagens WHERE ref_tipo='prospect' AND ref_id=${pid} AND evento='prosp_ia'`);
    // sem preço do lead: responde na hora a oferta oficial (pisos), com o link de aceite e o teste de 7 dias (decisão do dono, 2026-12-16)
    exigir(fala('Oi, quanto custa?') === 'preco', 'não leu a pergunta de preço');
    let m0 = ia();
    exigir(/assistente virtual da GDS Teste/.test(m0) && /R\$ 1\.000,00/.test(m0) && /R\$ 149,90/.test(m0) && /7 dias/.test(m0) && /\/site\/proposta\.php\?t=[a-f0-9]{24}/.test(m0) && /Posso deixar o seu no ar hoje\?/.test(m0), 'preço oficial não saiu: ' + m0);
    exigir(sql(`SELECT count(*) FROM cerebro_tarefas WHERE chave='preco:${pid}'`) === '0', 'pediu preço ao dono mesmo com a oferta oficial');
    exigir(sql(`SELECT situacao || ',' || (preco_enviado_em IS NOT NULL) FROM prospects WHERE id=${pid}`) === 'pediu_preco,true', 'situação/preço enviado não gravados');
    // o dono define o preço pelo painel (só admin, com CSRF) e responde
    const ad = await sessao(FIX.admin.email); const t = await csrfDe(ad, '/admin/prospeccao.php');
    let r = await (await ad.post('/admin/prospeccao.php', { form: { csrf_token: t, acao: 'preco_salvar', id: pid, criacao: '1.200,00', mensal: '129,90', obs: 'sem fidelidade', responder: '1' } })).json();
    exigir(r.ok && r.enviou && /R\$ 1\.200,00/.test(r.preco) && /R\$ 129,90/.test(r.preco), 'salvar preço pelo painel falhou: ' + JSON.stringify(r));
    exigir(sql(`SELECT preco_criacao || ',' || preco_mensal FROM prospects WHERE id=${pid}`) === '1200.00,129.90', 'preço não gravado');
    exigir(/R\$ 1\.200,00/.test(sql(`SELECT texto FROM whatsapp_mensagens WHERE ref_id=${pid} AND evento='prosp_humano' ORDER BY id DESC LIMIT 1`)), 'resposta do dono sem o preço');
    r = await (await ad.post('/admin/prospeccao.php', { form: { csrf_token: t, acao: 'preco_salvar', id: pid, criacao: 'abc-999999', mensal: '' } })).json();
    exigir(!r.ok, 'aceitou preço inválido');
    // com preço: a IA responde sozinha exatamente o valor do lead e se apresenta como assistente virtual
    exigir(fala('e quanto fica por mês?') === 'preco', 'não leu preço de novo');
    let msgs = ia();
    exigir(/assistente virtual da GDS Teste/.test(msgs) && /R\$ 1\.200,00/.test(msgs) && /R\$ 129,90/.test(msgs), 'resposta automática sem o preço do lead ou sem se identificar: ' + msgs);
    exigir(!/R\$ 500|desconto/i.test(msgs), 'falou valor ou desconto fora do definido');
    // o que inclui: texto do dono; quem é: assistente virtual
    exigir(fala('o que vem incluso?') === 'inclui', 'não leu "o que inclui"');
    exigir(/agenda online e lembrete no WhatsApp/.test(ia()), 'não respondeu o que inclui com o texto do dono');
    // fechar: a IA manda o link de aceite e avisa o dono, mas nunca cria empresa nem cobrança sozinha (quem aceita é o lead)
    let antes = ia();
    exigir(fala('fechado, pode fazer') === 'fechar', 'não leu o aceite');
    exigir(ia() !== antes && /proposta\.php\?t=/.test(ia().slice(antes.length)), 'não mandou o link de aceite para quem quer fechar');
    exigir(sql(`SELECT coalesce(empresa_id::text, 'nenhuma') FROM prospects WHERE id=${pid}`) === 'nenhuma', 'a IA fechou sozinha (criou empresa)');
    exigir(sql(`SELECT count(*) FROM cerebro_tarefas WHERE chave='pf:fechar:${pid}' AND destino='dono'`) === '1', 'quem quer fechar não foi para a lista do dono');
    // sem tempo: resposta curta e volta em alguns dias (sem insistir)
    antes = ia();
    exigir(fala('tô sem tempo agora, depois') === 'sem_tempo', 'não leu "sem tempo"');
    const tempo = ia().slice(antes.length);
    exigir(/Te chamo daqui a uns dias/.test(tempo) && !/R\$/.test(tempo), 'resposta para "sem tempo" errada: ' + tempo);
    exigir(sql(`SELECT (proximo_contato = CURRENT_DATE + 5)::text FROM prospects WHERE id=${pid}`) === 'true', 'não agendou a volta');
    // robô de atendimento: não responde, não conta como resposta
    antes = ia();
    phpCerebro(`require "includes/prospeccao_piloto.php"; prosp_receber('5511988887777', 'Olá! Agradecemos o seu contato. Em breve retornaremos.', 'X', 'wr' . bin2hex(random_bytes(5)));`);
    exigir(ia() === antes && sql(`SELECT (robo_em IS NOT NULL)::text FROM prospects WHERE id=${pid}`) === 'true', 'tratou robô como pessoa');
    // tela do piloto: sem o botão de fechar sozinha, com o campo "o que inclui"
    let h = await (await ad.get('/admin/prospeccao.php?aba=piloto')).text();
    exigir(!ERRO_PHP.test(h) && !/data-chave="ia_fecha"/.test(h) && /ptInclui/.test(h) && /cvPrecoCri/.test(h), 'tela da prospecção não reflete a política');
    // aprovação em lote: aprova as marcadas, "fechar" nunca vai em lote
    sql("DELETE FROM jarvis_acoes WHERE chave LIKE 'lote%'");
    const ids = sql(`INSERT INTO jarvis_acoes (chave, tipo, titulo, alvo_nome, telefone, mensagem, ref_id) VALUES ('lote1','reativar','R1','A','5511900000001','Oi 1',1),('lote2','reativar','R2','B','5511900000002','Oi 2',2),('lote3','fechar','F','C','5511900000003','Fechar',3),('lote4','lead','L','D','5511900000004','Oi 4',4) RETURNING id`).split('\n').filter(Boolean);
    const tj = await csrfDe(ad, '/admin/jarvis.php?aba=aprovacoes');
    h = await (await ad.get('/admin/jarvis.php?aba=aprovacoes')).text();
    exigir(!ERRO_PHP.test(h) && /Decidir em lote/.test(h), 'tela de lote com erro');
    const corpo = new URLSearchParams([['csrf_token', tj], ['acao', 'acoes_lote'], ['op', 'aprovar'], ['ids[]', ids[0]], ['ids[]', ids[1]], ['ids[]', ids[2]]]);
    await ad.post('/admin/jarvis.php', { data: corpo.toString(), headers: { 'Content-Type': 'application/x-www-form-urlencoded' } });
    exigir(sql("SELECT string_agg(chave || ':' || status, ',' ORDER BY chave) FROM jarvis_acoes WHERE chave LIKE 'lote%'") === 'lote1:executada,lote2:executada,lote3:aguardando,lote4:aguardando', 'lote errado: ' + sql("SELECT string_agg(chave || ':' || status, ',' ORDER BY chave) FROM jarvis_acoes WHERE chave LIKE 'lote%'"));
    const corpo2 = new URLSearchParams([['csrf_token', tj], ['acao', 'acoes_lote'], ['op', 'recusar'], ['ids[]', ids[3]], ['ids[]', ids[0]]]);
    await ad.post('/admin/jarvis.php', { data: corpo2.toString(), headers: { 'Content-Type': 'application/x-www-form-urlencoded' } });
    exigir(sql("SELECT status FROM jarvis_acoes WHERE chave='lote4'") === 'recusada' && sql("SELECT status FROM jarvis_acoes WHERE chave='lote1'") === 'executada', 'recusar em lote mexeu no que já foi decidido');
    const r400 = await ad.post('/admin/jarvis.php', { form: { csrf_token: tj, acao: 'acoes_lote', op: 'apagar' } });
    exigir((typeof r400.status === 'function' ? r400.status() : r400.status) === 400, 'operação de lote desconhecida deveria dar 400');
    sql("DELETE FROM jarvis_acoes WHERE chave LIKE 'lote%'"); sql(`DELETE FROM whatsapp_mensagens WHERE ref_id=${pid} AND ref_tipo='prospect'`); sql(`DELETE FROM prospect_conversa WHERE prospect_id=${pid}`); sql(`DELETE FROM prospects WHERE id=${pid}`); sql("DELETE FROM cerebro_tarefas");
    sql("DELETE FROM configuracoes WHERE chave IN ('wa_api_tipo','wa_api_chave','wa_plataforma_ativo','prosp_ia_responde','prosp_inclui','prosp_alerta_respostas')");
  });
  await teste('vigia', 'vigia do cron: o conector percebe o cron parado e avisa o dono uma vez por hora; o cron avisa que voltou; trava contra execução dupla', async () => {
    const cfgs = { wa_api_tipo: 'ponte', wa_api_chave: 'chave-ponte-teste', wa_plataforma_ativo: '1', prosp_whatsapp_alerta: '11988887777', cron_chave: 'chave-teste-cron', cron_alerta_em: '', cron_trava: '' };
    for (const [k, v] of Object.entries(cfgs)) sql(`INSERT INTO configuracoes (chave, valor) VALUES ('${k}', '${v}') ON CONFLICT (chave) DO UPDATE SET valor=EXCLUDED.valor`);
    const parado = Math.floor(Date.now() / 1000) - 30 * 60;
    sql(`INSERT INTO configuracoes (chave, valor) VALUES ('cron_ultimo', '{"quando":${parado},"segundos":1,"erros":[]}') ON CONFLICT (chave) DO UPDATE SET valor=EXCLUDED.valor`);
    const avisos = () => +sql("SELECT count(*) FROM whatsapp_mensagens WHERE evento='alerta_cron'");
    const ctx = await L.request.newContext({ baseURL: BASE });
    const ponte = () => ctx.post('/api/whatsapp_ponte.php', { headers: { 'X-GDS-Chave': 'chave-ponte-teste', 'Content-Type': 'application/json' }, data: JSON.stringify({ chave: 'chave-ponte-teste', estados: {}, resultados: [], recebidas: [] }) });
    const antes = avisos();
    await Promise.all([ponte(), ponte(), ponte()]);
    await new Promise(r => setTimeout(r, 800));
    exigir(avisos() === antes + 1, 'o conector não avisou exatamente uma vez: ' + (avisos() - antes));
    exigir(/não roda há 30 minutos/.test(sql("SELECT texto FROM whatsapp_mensagens WHERE evento='alerta_cron' ORDER BY id DESC LIMIT 1")), 'texto do aviso');
    exigir(sql("SELECT count(*) FROM cerebro_tarefas WHERE chave='cron_parado' AND estado='nova'") === '1', 'tarefa de cron parado não criada');
    const ad = await sessao(FIX.admin.email); await ad.get('/admin/index.php');
    exigir(avisos() === antes + 1, 'avisou de novo antes de 1 hora');
    // trava: com outra execução em andamento, o cron não roda em dobro
    sql(`UPDATE configuracoes SET valor='${Math.floor(Date.now() / 1000)}:outra' WHERE chave='cron_trava'`);
    let r = JSON.parse(await (await ctx.get('/cron.php?chave=chave-teste-cron')).text());
    exigir(/outra execução/.test(r.pulou || ''), 'cron rodou com a trava ativa: ' + JSON.stringify(r).slice(0, 200));
    exigir(sql("SELECT (valor::json->>'quando')::bigint FROM configuracoes WHERE chave='cron_ultimo'") === String(parado), 'cron travado registrou execução');
    // trava vencida (execução que morreu) não prende; o cron roda, avisa que voltou e fecha a tarefa
    sql(`UPDATE configuracoes SET valor='${Math.floor(Date.now() / 1000) - 200}:morta' WHERE chave='cron_trava'`);
    r = JSON.parse(await (await ctx.get('/cron.php?chave=chave-teste-cron')).text());
    exigir(r.ok === true && r.vigia === 'avisou que voltou', 'cron não avisou que voltou: ' + JSON.stringify(r).slice(0, 300));
    exigir(/voltou a rodar/.test(sql("SELECT texto FROM whatsapp_mensagens WHERE evento='alerta_cron' ORDER BY id DESC LIMIT 1")), 'aviso de volta');
    exigir(sql("SELECT estado FROM cerebro_tarefas WHERE chave='cron_parado' ORDER BY id DESC LIMIT 1") === 'concluida', 'tarefa não fechou');
    exigir(sql("SELECT valor FROM configuracoes WHERE chave='cron_trava'") === '', 'trava não foi solta');
    exigir(sql("SELECT valor FROM configuracoes WHERE chave='cron_alerta_em'") === '', 'aviso não foi zerado');
    sql("DELETE FROM configuracoes WHERE chave IN ('wa_api_tipo','wa_api_chave','wa_plataforma_ativo','prosp_whatsapp_alerta','cron_alerta_em','cron_trava')");
  });
  await teste('cerebro', 'Cérebro (redesign): a tela Agora mostra o núcleo com o estado real, todas as 11 seções abrem sem erro de PHP e a atualização ao vivo devolve só o miolo', async () => {
    const ad = await sessao(FIX.admin.email);
    sql("DELETE FROM configuracoes WHERE chave IN ('cerebro_pausado','cerebro_emergencia','jarvis_auto_pausado')");
    const agora = Math.floor(Date.now() / 1000) - 3 * 60;
    sql(`INSERT INTO configuracoes (chave, valor) VALUES ('cron_ultimo', '{"quando":${agora},"segundos":2.5,"erros":[]}') ON CONFLICT (chave) DO UPDATE SET valor=EXCLUDED.valor`);
    sql("INSERT INTO cerebro_tarefas (chave, tipo, titulo, destino, estado) VALUES ('func-cb1', 'verificar', 'Tarefa esperando o dono <b>x</b>', 'dono', 'aguardando_aprovacao') ON CONFLICT DO NOTHING");
    let h = await (await ad.get('/admin/cerebro.php')).text();
    exigir(!ERRO_PHP.test(h), 'erro de PHP na tela Agora');
    exigir(/class="cb-nucleo" data-saude="ok"/.test(h), 'o núcleo não mostrou o estado "ok" com o cron rodando há 3 min');
    exigir(h.includes('Tarefa esperando o dono &lt;b&gt;x&lt;/b&gt;') && !h.includes('<b>x</b>'), 'a tarefa esperando não apareceu escapada no painel');
    exigir(/<a[^>]+aria-current="page"[^>]*>.*?Agora/s.test(h), 'a seção Agora não ficou marcada como atual');
    // cron parado: o núcleo passa a "atraso" (nada é simulado)
    sql(`UPDATE configuracoes SET valor='{"quando":${agora - 40 * 60},"segundos":1}' WHERE chave='cron_ultimo'`);
    const p = await ad.get('/admin/cerebro.php?aba=agora&parcial=1'); const ph = await p.text();
    exigir(p.status() === 200 && ph.includes('cb-agora-vivo') && !/<html|<nav class="cb-nav"/.test(ph), 'a atualização ao vivo não devolveu só o miolo');
    exigir(/data-saude="atraso"/.test(ph), 'o núcleo não mostrou o cron atrasado');
    const ruins = [];
    for (const aba of ['aprendizado', 'investigacoes', 'comercial', 'jarvis', 'engenharia', 'objetivos', 'memoria', 'tarefas', 'controles', 'linha']) {
      const r = await ad.get('/admin/cerebro.php?aba=' + aba); const t = await r.text();
      if (r.status() !== 200 || ERRO_PHP.test(t) || !/class="cb-nav[\s\S]*aria-current="page"/.test(t)) ruins.push(aba + '=' + r.status());
    }
    exigir(!ruins.length, 'seções com problema: ' + ruins.join(', '));
    sql("DELETE FROM cerebro_tarefas WHERE chave='func-cb1'"); sql("DELETE FROM configuracoes WHERE chave='cron_ultimo'");
    return { detalhe: 'Agora + 10 seções + parcial' };
  });
  await teste('vendas', 'WhatsApp desligado: respostas chegam com o horário real, o que você digitou no celular conta como atendido (sem eco duplicado) e a fila "Fechar vendas" prioriza quem pediu preço', async () => {
    const phpP = (c) => phpCerebro(`require "includes/prospeccao_piloto.php"; require "includes/cerebro_vendas.php"; ${c}`);
    sql("DELETE FROM prospects WHERE nome LIKE 'FV %'");
    const p1 = +sql("INSERT INTO prospects (nome, whatsapp, status, passo, contatado_em, categoria) VALUES ('FV <i>Preço</i>', '5511987650001', 'contatado', 1, NOW() - interval '1 day', 'Barbearia') RETURNING id").split('\n')[0];
    const p2 = +sql("INSERT INTO prospects (nome, whatsapp, status, passo, contatado_em) VALUES ('FV Outro', '5511987650002', 'contatado', 1, NOW() - interval '1 day') RETURNING id").split('\n')[0];
    const p3 = +sql("INSERT INTO prospects (nome, whatsapp, status, passo, contatado_em) VALUES ('FV Atendido', '5511987650003', 'contatado', 1, NOW() - interval '1 day') RETURNING id").split('\n')[0];
    const tres = Math.floor(Date.now() / 1000) - 3 * 3600;
    // fila offline: a resposta de 3 h atrás entra com o horário dela, não com o de agora
    phpP(`prosp_receber('5511987650001', 'quanto custa?', 'Lead', 'wa-fv-1', ${tres}); prosp_receber('5511987650002', 'oi', 'Lead', 'wa-fv-2', ${tres}); prosp_receber('5511987650003', 'pode mandar', 'Lead', 'wa-fv-3', ${tres});`);
    const h = +sql(`SELECT round(EXTRACT(EPOCH FROM (NOW() AT TIME ZONE 'America/Sao_Paulo') - criado_em) / 3600) FROM prospect_conversa WHERE wa_id='wa-fv-1'`); // o app grava no horário de Brasília
    exigir(h === 3, 'a mensagem offline não ficou com o horário real (horas atrás: ' + h + ')');
    exigir(+sql(`SELECT round(EXTRACT(EPOCH FROM (NOW() AT TIME ZONE 'America/Sao_Paulo') - respondeu_em) / 3600) FROM prospects WHERE id=${p1}`) === 3, '"respondeu em" ficou com a hora errada');
    // mesma mensagem de novo (o WhatsApp reentrega): não duplica
    phpP(`prosp_receber('5511987650001', 'quanto custa?', 'Lead', 'wa-fv-1', ${tres});`);
    exigir(+sql("SELECT count(*) FROM prospect_conversa WHERE wa_id='wa-fv-1'") === 1, 'mensagem reentregue duplicou');
    // você respondeu o p3 pelo celular: vira mensagem nossa, zera as não lidas e cancela a resposta automática pendente
    sql(`INSERT INTO whatsapp_mensagens (telefone, texto, status, evento, ref_tipo, ref_id) VALUES ('5511987650003', 'resposta automática', 'pendente', 'prosp_ia', 'prospect', ${p3})`);
    let out = phpP(`echo json_encode([prosp_registrar_meu('5511987650003', 'Oi! Te mando agora', 'wa-fv-eu', ${tres} + 600), prosp_ultima_eh_nossa(${p3})]);`);
    exigir(JSON.parse(out)[0] === p3 && JSON.parse(out)[1] === true, 'a mensagem do celular não foi registrada como nossa: ' + out);
    exigir(sql(`SELECT autor || ':' || direcao FROM prospect_conversa WHERE wa_id='wa-fv-eu'`) === 'celular:out', 'autor/direção errados');
    exigir(+sql(`SELECT nao_lidas FROM prospects WHERE id=${p3}`) === 0, 'não zerou as não lidas');
    exigir(+sql(`SELECT count(*) FROM whatsapp_mensagens WHERE ref_tipo='prospect' AND ref_id=${p3} AND status='pendente'`) === 0, 'não cancelou a resposta automática pendente');
    // eco de mensagem que a plataforma mandou (mesmo texto, perto da hora): não entra de novo
    sql(`INSERT INTO prospect_conversa (prospect_id, direcao, autor, texto, criado_em) VALUES (${p2}, 'out', 'ia', 'Texto que a plataforma mandou', (NOW() AT TIME ZONE 'America/Sao_Paulo') - interval '10 minutes')`);
    out = phpP(`var_export(prosp_registrar_meu('5511987650002', 'Texto que a plataforma mandou', 'wa-fv-eco', time()));`);
    exigir(out.trim() === 'NULL' && +sql("SELECT count(*) FROM prospect_conversa WHERE texto='Texto que a plataforma mandou'") === 1, 'o eco da plataforma entrou duplicado: ' + out);
    // fila: quem pediu preço vem antes de "outro"; quem você já atendeu (última é nossa) não aparece
    sql(`UPDATE prospects SET ia_intencao='preco' WHERE id=${p1}`); sql(`UPDATE prospects SET ia_intencao='outro' WHERE id=${p2}`);
    sql(`DELETE FROM prospect_conversa WHERE prospect_id=${p2} AND direcao='out'`);
    const fila = JSON.parse(phpP(`echo json_encode(array_column(cerebro_vendas_fila(50), 'id'));`));
    exigir(fila.indexOf(p1) >= 0 && fila.indexOf(p2) > fila.indexOf(p1), 'a fila não priorizou quem pediu o preço: ' + JSON.stringify(fila));
    exigir(fila.indexOf(p3) === -1, 'lead já atendido pelo celular continua na fila');
    // tela: abre sem erro, nome escapado, link para a conversa
    const ad = await sessao(FIX.admin.email);
    const t = await (await ad.get('/admin/cerebro.php?aba=vendas')).text();
    exigir(!ERRO_PHP.test(t) && t.includes('FV &lt;i&gt;Preço&lt;/i&gt;') && !t.includes('<i>Preço</i>'), 'tela Fechar vendas com erro ou sem escape');
    exigir(t.includes(`prospeccao.php?aba=conversas&amp;lead=${p1}`) && /sem preço definido/.test(t), 'tela sem o link da conversa ou sem o aviso de preço');
    sql("DELETE FROM whatsapp_mensagens WHERE ref_tipo='prospect' AND ref_id IN (" + [p1, p2, p3].join(',') + ")"); sql("DELETE FROM prospects WHERE nome LIKE 'FV %'");
  });
  await teste('nucleo', 'rotina do cérebro não se repete a cada volta do cron, aviso repetido não se acumula e o disjuntor da IA desarma a principal após 4 falhas temporárias', async () => {
    sql("DELETE FROM cerebro_tarefas"); sql("DELETE FROM configuracoes WHERE chave IN ('cerebro_pausado','jarvis_auto_pausado','cerebro_emergencia','ia_disjuntor_ate','ia_disjuntor_falhas')");
    phpNucleo(`cerebro_tarefas_rotina(10); cerebro_tarefas_rotina(10); cerebro_tarefas_rotina(10);`);
    exigir(+sql("SELECT count(*) FROM cerebro_tarefas WHERE tipo IN ('saude_plataforma','expirar_acoes')") === 2, 'a rotina foi recriada depois de concluída: ' + sql("SELECT count(*) FROM cerebro_tarefas WHERE tipo IN ('saude_plataforma','expirar_acoes')"));
    sql("DELETE FROM cerebro_tarefas WHERE tipo='verificar'"); // a rotina acima já pode ter rodado a saúde
    sql("INSERT INTO cerebro_tarefas (chave, tipo, titulo, destino, estado) VALUES ('verificar:ia:2000-01-01', 'verificar', 'Verificar: antigo', 'dono', 'nova')");
    phpNucleo(`cerebro_exec_saude(['id' => 0]);`); // problema "ia" pode ou não aparecer; se aparecer, atualiza o aberto
    exigir(+sql("SELECT count(*) FROM cerebro_tarefas WHERE chave LIKE 'verificar:ia:%' AND estado='nova'") === 1, 'o mesmo aviso foi duplicado em outro dia');
    let out = phpCerebro(`ia_disjuntor_contar(false, true); ia_disjuntor_contar(false, true); ia_disjuntor_contar(true, false); ia_disjuntor_contar(false, true); ia_disjuntor_contar(false, true); ia_disjuntor_contar(false, true); echo (int)get_config('ia_disjuntor_ate','0') > time() ? 'armou-cedo' : 'ok';`);
    exigir(out.trim() === 'ok', 'o disjuntor desarmou sem 4 falhas seguidas (um sucesso no meio zera): ' + out);
    out = phpCerebro(`ia_disjuntor_contar(false, true); echo (int)get_config('ia_disjuntor_ate','0') - time();`);
    exigir(+out > 1700 && +out <= 1800, 'o disjuntor não pausou a principal por 30 min: ' + out);
    sql("DELETE FROM configuracoes WHERE chave IN ('ia_disjuntor_ate','ia_disjuntor_falhas')"); sql("DELETE FROM cerebro_tarefas");
  });
  await teste('design', 'redesign: barra superior e busca Ctrl+K nos três painéis, sem misturar papéis; núcleo do Cérebro mostra a atividade real', async () => {
    const casos = [[FIX.admin.email, '/admin/index.php', 'admin'], [FIX.A.email, '/empresa/index.php', 'empresa'], [FIX.V1.email, '/vendedor/index.php', 'vendedor']];
    for (const [email, url, papel] of casos) {
      const h = await (await (await sessao(email)).get(url)).text();
      exigir(!ERRO_PHP.test(h), `erro de PHP em ${url}`);
      exigir(h.includes('<header class="topo"') && h.includes('id="gdsPaleta"'), `${papel}: faltou a barra superior ou a paleta`);
      const menu = (h.match(/<aside class="sidebar[\s\S]*?<\/aside>/) || [''])[0];
      exigir(menu.length > 100, `${papel}: menu lateral não encontrado`);
      for (const outro of ['admin', 'empresa', 'vendedor'].filter(x => x !== papel)) exigir(!menu.includes(`href="/${outro}/`), `${papel}: o menu (fonte da paleta) tem link de ${outro}`);
      exigir(papel === 'admin' ? h.includes('class="topo-estado"') : !h.includes('class="topo-estado"'), `${papel}: estado do sistema no lugar errado`);
    }
    const ad = await sessao(FIX.admin.email);
    const ativ = async () => ((await (await ad.get('/admin/cerebro.php?aba=agora&parcial=1')).text()).match(/class="cb-nucleo"[^>]*data-atividade="([a-z]+)"/) || [])[1];
    sql("DELETE FROM configuracoes WHERE chave IN ('cerebro_pausado','cerebro_emergencia')");
    sql(`INSERT INTO configuracoes (chave, valor) VALUES ('cron_ultimo', '{"quando":${Math.floor(Date.now() / 1000) - 60},"segundos":1}') ON CONFLICT (chave) DO UPDATE SET valor=EXCLUDED.valor`);
    sql("DELETE FROM cerebro_tarefas WHERE chave LIKE 'func-ds%'");
    sql("UPDATE cerebro_tarefas SET estado='cancelada' WHERE estado IN ('em_andamento','aguardando_aprovacao')");
    sql("UPDATE cerebro_tarefas SET concluida_em = NOW() - interval '3 hours' WHERE estado='falhou'");
    sql("UPDATE cerebro_conhecimento SET atualizado_em = NOW() - interval '1 hour' WHERE empresa_id IS NULL");
    sql("UPDATE cerebro_mudancas SET status='pendente_ds' WHERE status='pendente'"); // conta como "esperando você"; volta no fim
    const base = await ativ();
    exigir(base === 'ocioso', 'sem nada rodando o núcleo deveria estar em espera, veio ' + base);
    sql("INSERT INTO cerebro_tarefas (chave, tipo, titulo, destino, estado) VALUES ('func-ds1', 'verificar', 'Rodando agora', 'sistema', 'em_andamento')");
    exigir(await ativ() === 'executando', 'tarefa em andamento não virou "executando"');
    sql("INSERT INTO cerebro_tarefas (chave, tipo, titulo, destino, estado, concluida_em) VALUES ('func-ds2', 'verificar', 'Falhou agora', 'sistema', 'falhou', NOW())");
    exigir(await ativ() === 'erro', 'falha recente não virou "erro"');
    sql("INSERT INTO configuracoes (chave, valor) VALUES ('cerebro_emergencia','1') ON CONFLICT (chave) DO UPDATE SET valor='1'");
    exigir(await ativ() === 'parado', 'parada de emergência não virou "parado"');
    sql("DELETE FROM configuracoes WHERE chave IN ('cerebro_emergencia','cron_ultimo')"); sql("DELETE FROM cerebro_tarefas WHERE chave LIKE 'func-ds%'");
    sql("UPDATE cerebro_mudancas SET status='pendente' WHERE status='pendente_ds'");
    return { detalhe: '3 painéis + 4 estados do núcleo' };
  });
  await teste('jarvis', 'teleprompter: o roteiro vira texto de leitura (falas + marcações), ajuste salva e "voltar ao roteiro" restaura', async () => {
    const ad = await sessao(FIX.admin.email);
    const rid = sql(`INSERT INTO jarvis_roteiros (tema, formato, conteudo) VALUES ('Tema tp', 'reels', '{"cenas":[{"tempo":"0-3s","fala":"Primeira fala [complete]","visual":"Você","texto_tela":"Oi"},{"tempo":"3-10s","fala":"Segunda fala"}]}') RETURNING id`).split('\n')[0];
    const lista = await (await ad.get('/admin/jarvis.php?aba=roteiros')).text();
    exigir(lista.includes('teleprompter.php?id=' + rid), 'a lista de roteiros não tem o botão do teleprompter');
    let h = await (await ad.get('/admin/teleprompter.php?id=' + rid)).text();
    exigir(!ERRO_PHP.test(h), 'erro de PHP no teleprompter');
    const dados = JSON.parse((h.match(/<script type="application\/json" id="tpDados">([\s\S]*?)<\/script>/) || [])[1] || '{}');
    exigir(dados.texto === '## 0-3s · Mostrar: Você · Na tela: Oi\n\nPrimeira fala [complete]\n\n## 3-10s\n\nSegunda fala', 'texto de leitura inesperado: ' + JSON.stringify(dados.texto));
    const t = await csrfDe(ad, '/admin/teleprompter.php?id=' + rid);
    let r = await (await ad.post('/admin/teleprompter.php', { form: { csrf_token: t, acao: 'salvar_texto', id: rid, texto: 'Meu texto' }, headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
    exigir(r.ok && r.ajustado && r.texto === 'Meu texto', 'não salvou o texto ajustado');
    h = await (await ad.get('/admin/teleprompter.php?id=' + rid)).text();
    exigir(h.includes('"texto":"Meu texto"'), 'o texto ajustado não voltou ao abrir de novo');
    r = await (await ad.post('/admin/teleprompter.php', { form: { csrf_token: t, acao: 'restaurar_texto', id: rid }, headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
    exigir(r.ok && !r.ajustado && r.texto.startsWith('## 0-3s'), 'não voltou ao texto do roteiro');
    const sem = sql(`INSERT INTO jarvis_roteiros (tema, formato, conteudo) VALUES ('Só ganchos', 'reels', '{"ganchos":["Gancho um"],"cta":"Comenta QUERO"}') RETURNING id`).split('\n')[0];
    h = await (await ad.get('/admin/teleprompter.php?id=' + sem)).text();
    exigir(h.includes('Gancho um') && h.includes('Comenta QUERO'), 'roteiro sem cenas não leu ganchos e chamada');
    const x = await ad.get('/admin/teleprompter.php?id=999999', { maxRedirects: 0 });
    exigir(x.status() === 302, 'roteiro inexistente não voltou para a lista: ' + x.status());
    sql(`DELETE FROM jarvis_roteiros WHERE id IN (${rid}, ${sem})`);
    return { detalhe: 'texto, ajuste, restaurar, sem cenas, inexistente' };
  });
  await teste('prospeccao', 'caçada automática do Cérebro: ranking real por segmento/cidade/UF, plano no que mais responde + exploração, piloto no perfil Cérebro, 1 vez por dia, leads quentes primeiro e intervalo pela meta', async () => {
    const limpar = () => { sql("DELETE FROM prospects WHERE origem_id LIKE 'pca-%'"); sql("DELETE FROM prospect_cacadas WHERE nome LIKE '🧠 Caçada automática%'"); sql("DELETE FROM configuracoes WHERE chave LIKE 'prosp_cacada%' OR chave IN ('prosp_auto','prosp_auto_perfil','prosp_auto_pausa','prosp_auto_inicio')"); };
    limpar();
    // 40 barbearias em Jundiaí (20 responderam) e 40 clínicas em Itu (2 responderam), contatadas nos últimos dias
    sql(`INSERT INTO prospects (origem_id, nome, segmento_slug, cidade, endereco, status, passo, contatado_em, respondeu_em)
         SELECT 'pca-j' || g, 'Barbearia PCA ' || g, 'barbearia', 'Jundiaí', 'Rua A, ' || g || ' - Centro, Jundiaí - SP, 13201-000', 'contatado', 1, NOW() - interval '3 days', CASE WHEN g <= 20 THEN NOW() - interval '2 days' END FROM generate_series(1, 40) g`);
    sql(`INSERT INTO prospects (origem_id, nome, segmento_slug, cidade, endereco, status, passo, contatado_em, respondeu_em)
         SELECT 'pca-i' || g, 'Clínica PCA ' || g, 'clinica', 'Itu', 'Rua B, ' || g || ' - Centro, Itu - MG', 'contatado', 1, NOW() - interval '3 days', CASE WHEN g <= 2 THEN NOW() - interval '2 days' END FROM generate_series(1, 40) g`);
    for (const a of ['Jundiaí - SP', 'Itu - MG']) sql(`INSERT INTO configuracoes (chave, valor) VALUES ('prosp_geo_' || md5(lower('${a}')), '{"s":-23.3,"w":-47.1,"n":-23.1,"e":-46.8}') ON CONFLICT (chave) DO UPDATE SET valor=EXCLUDED.valor`);
    sql("INSERT INTO configuracoes (chave, valor) VALUES ('prosp_cacada_auto','1'), ('prosp_cacada_auto_buscas','20'), ('prosp_cacada_auto_hora','0') ON CONFLICT (chave) DO UPDATE SET valor=EXCLUDED.valor");
    const php = (c) => phpCerebro(`require "includes/prospeccao_cacada_auto.php"; ${c}`);
    const rk = JSON.parse(php(`$r = pca_ranking(); echo json_encode(['seg' => array_key_first($r['segmentos']), 'cid' => array_key_first($r['cidades']), 'uf' => array_key_first($r['estados']), 'b' => $r['segmentos']['barbearia'] ?? null]);`));
    exigir(rk.seg === 'barbearia' && rk.cid === 'jundiaí' && rk.uf === 'SP', 'ranking errado: ' + JSON.stringify(rk));
    exigir(rk.b && rk.b.n >= 40 && rk.b.r >= 20, 'contagem de barbearia errada: ' + JSON.stringify(rk.b));
    const r1 = php(`echo json_encode(pca_rotina());`);
    exigir(/buscas criadas/.test(r1), 'a caçada das 5h não rodou: ' + r1);
    const u = JSON.parse(sql("SELECT valor FROM configuracoes WHERE chave='prosp_cacada_auto_ultima'"));
    exigir(u.ok && u.buscas > 0 && u.buscas <= 20, 'caçada fora do limite de buscas: ' + u.buscas);
    exigir(u.plano[0].seg === 'Barbearia' && /Jundiaí/.test(u.plano[0].area) && u.plano[0].motivo === 'responde mais', 'a 1ª busca não foi no que mais responde: ' + JSON.stringify(u.plano[0]));
    exigir(u.plano.some(p => p.motivo === 'explorando'), 'o plano não reservou buscas para explorar');
    exigir(+sql(`SELECT COUNT(*) FROM prospect_tarefas WHERE cacada_id=${u.cacada_id}`) === u.buscas, 'as buscas não viraram tarefas da caçada');
    exigir(sql("SELECT valor FROM configuracoes WHERE chave='prosp_auto'") === '1' && sql("SELECT valor FROM configuracoes WHERE chave='prosp_auto_perfil'") === 'cerebro', 'o piloto não foi ligado no perfil Cérebro');
    exigir(/Barbearia/.test(sql("SELECT COALESCE((SELECT texto FROM cerebro_conhecimento WHERE chave='prospeccao_quem_responde'),'')")), 'o Cérebro não guardou quem mais responde');
    const r2 = php(`echo json_encode(pca_rotina());`);
    exigir(/nada a fazer/.test(r2) && +sql("SELECT COUNT(*) FROM prospect_cacadas WHERE nome LIKE '🧠 Caçada automática%'") === 1, 'rodou duas vezes no mesmo dia: ' + r2);
    // perfil Cérebro (missão 2026-12): das 8h às 20h, todos os dias, com freio de recusa; o limite do dia é o teto da rampa (30 no 1º degrau)
    const cfg = JSON.parse(php(`require "includes/prospeccao_piloto.php"; $c = prosp_piloto_cfg(); echo json_encode(['max' => $c['max_dia'], 'h' => $c['horario'], 'freio' => $c['freio_recusa'], 'dias' => $c['dias'], 'lim' => prosp_piloto_limite_hoje($c), 'as3' => prosp_piloto_na_janela($c, strtotime('today 03:00')), 'as12' => prosp_piloto_na_janela($c, strtotime('today 12:00')), 'as2130' => prosp_piloto_na_janela($c, strtotime('today 21:30')), 'as1930' => prosp_piloto_na_janela($c, strtotime('today 19:30')), 'as2010' => prosp_piloto_na_janela($c, strtotime('today 20:10')), 'as0730' => prosp_piloto_na_janela($c, strtotime('today 07:30'))]);`));
    exigir(cfg.max === 200 && cfg.lim === 30 && cfg.h === 'dia' && cfg.freio === true && cfg.dias.length === 7, 'perfil Cérebro errado: ' + JSON.stringify(cfg));
    exigir(!cfg.as3 && cfg.as12 && !cfg.as2130 && cfg.as1930 && !cfg.as2010 && !cfg.as0730, 'janela 8h–20h errada: ' + JSON.stringify(cfg));
    // intervalo: chega à meta até o fim da janela (20h), mais curto com número saudável, mais longo com risco, sempre de 1 a 15 min
    const iv = JSON.parse(php(`$t = strtotime('today 13:00'); $b = []; $a = []; for ($i = 0; $i < 30; $i++) { $b[] = pca_intervalo(300, 100, 'bom', $t); $a[] = pca_intervalo(300, 100, 'atencao', $t); } echo json_encode(['bmin' => min($b), 'bmax' => max($b), 'bmed' => array_sum($b) / 30, 'amed' => array_sum($a) / 30, 'fim' => pca_intervalo(300, 299, 'bom', strtotime('today 19:59'))]);`));
    exigir(iv.bmin >= 60 && iv.bmax <= 900 && iv.bmed > 80 && iv.bmed < 200 && iv.amed > iv.bmed * 1.3 && iv.fim >= 60, 'intervalo fora do esperado: ' + JSON.stringify(iv));
    // leads novos: primeiro o da combinação que mais responde, mesmo com pontuação menor
    sql(`INSERT INTO prospects (origem_id, nome, segmento_slug, cidade, whatsapp, status, passo, pontuacao, verificado_em, wa_existe, tem_site) VALUES
         ('pca-n1', 'Clínica Nova PCA', 'clinica', 'Itu', '5531990000001', 'novo', 0, 99, NOW(), true, false),
         ('pca-n2', 'Barbearia Nova PCA', 'barbearia', 'Jundiaí', '5511990000002', 'novo', 0, 10, NOW(), true, false)`);
    // isola os outros leads da base (retornos vêm antes dos novos, de propósito) e devolve no fim
    const outros = sql("SELECT COALESCE(string_agg(id || ':' || status || ':' || COALESCE(proximo_contato::text, ''), ',' ), '') FROM prospects WHERE origem_id IS DISTINCT FROM 'x' AND COALESCE(origem_id, '') NOT LIKE 'pca-%'");
    sql("UPDATE prospects SET status='descartado' WHERE COALESCE(origem_id, '') NOT LIKE 'pca-%'");
    const prox = php(`require "includes/prospeccao_piloto.php"; echo prosp_piloto_proximo()['nome'] ?? '';`);
    for (const x of outros.split(',').filter(Boolean)) { const [id, st, pc] = x.split(':'); sql(`UPDATE prospects SET status='${st.replace(/'/g, "''")}', proximo_contato=${pc ? `'${pc}'` : 'NULL'} WHERE id=${+id}`); }
    exigir(prox === 'Barbearia Nova PCA', 'o piloto não priorizou a combinação que mais responde: ' + prox);
    const ad = await sessao(FIX.admin.email); const h = await (await ad.get('/admin/prospeccao.php')).text();
    exigir(!ERRO_PHP.test(h) && h.includes('Caçada automática do Cérebro') && h.includes('Cérebro — caçada diária'), 'a tela da prospecção não mostrou a caçada automática');
    limpar();
    return { detalhe: `${u.buscas} buscas, piloto Cérebro, intervalo médio ${Math.round(iv.bmed)} s` };
  });
  await teste('engenheiro', 'ciclo do engenheiro: chave mostrada uma vez, pega, relata no branch com testes, só publica depois do OK do dono', async () => {
    sql("DELETE FROM cerebro_tarefas"); sql("DELETE FROM configuracoes WHERE chave IN ('engenheiro_chave_hash','cerebro_pausado','cerebro_emergencia')");
    const ad = await sessao(FIX.admin.email); const t = await csrfDe(ad, '/admin/cerebro.php?aba=controles');
    await ad.post('/admin/cerebro.php', { form: { csrf_token: t, acao: 'eng_chave', aba: 'controles' } });
    let h = await (await ad.get('/admin/cerebro.php?aba=controles')).text();
    const m = h.match(/X-GDS-Chave<\/code>: <code[^>]*>([0-9a-f]{48})</); exigir(m, 'chave nova não apareceu na tela');
    const chave = m[1];
    exigir(!(await (await ad.get('/admin/cerebro.php?aba=controles')).text()).includes(chave), 'a chave apareceu de novo (deveria ser uma vez só)');
    exigir(sql("SELECT valor FROM configuracoes WHERE chave='engenheiro_chave_hash'") !== chave, 'chave guardada sem hash');
    const api = async (corpo) => { const r = await ad.post('/api/engenheiro.php', { data: JSON.stringify(corpo), headers: { 'X-GDS-Chave': chave, 'Content-Type': 'application/json' } }); return { st: r.status(), j: await r.json() }; };
    const tid = phpCerebro(`require "includes/cerebro_nucleo.php"; echo cerebro_tarefa_criar('corrigir', 'Rotina do cron com erro: radar', ['destino' => 'engenheiro', 'area' => 'operacao', 'chave' => 'eng-teste']);`);
    let r = await api({ acao: 'listar' });
    exigir(r.st === 200 && r.j.tarefas.length === 1 && r.j.tarefas[0].id === +tid && r.j.tarefas[0].publicar_autorizado === false, 'listar errado: ' + JSON.stringify(r.j).slice(0, 300));
    exigir((await api({ acao: 'pegar', id: tid })).j.ok, 'pegar falhou');
    exigir((await api({ acao: 'pegar', id: tid })).st === 409, 'pegou a mesma tarefa duas vezes');
    exigir((await api({ acao: 'relatar', id: tid, branch: 'main', testes: { seguranca: '40/40' } })).st === 400, 'aceitou relatar no main');
    exigir((await api({ acao: 'relatar', id: tid, branch: 'claude/platform-analysis-improvements-4icwxs', testes: { seguranca: '40/40' } })).st === 400, 'aceitou relatar no branch que publica sozinho');
    exigir((await api({ acao: 'relatar', id: tid, branch: 'engenheiro/radar', resumo: 'corrigido' })).st === 400, 'aceitou relato sem testes');
    r = await api({ acao: 'relatar', id: tid, branch: 'engenheiro/radar', commit: 'abc1234', resumo: 'Corrigi o timeout do radar <b>x</b>', testes: { seguranca: '40/40', funcional: '52/52' }, arquivos: ['gds/includes/jarvis_radar.php'] });
    exigir(r.j.ok && sql(`SELECT estado FROM cerebro_tarefas WHERE id=${tid}`) === 'aguardando_aprovacao', 'relato não pediu aprovação do dono');
    exigir((await api({ acao: 'publicado', id: tid })).st === 409, 'publicou sem o OK do dono');
    h = await (await ad.get('/admin/cerebro.php?aba=tarefas')).text();
    exigir(/Correção pronta no branch engenheiro\/radar|engenheiro\/radar/.test(h) || /Esperando você/.test(h), 'tarefa do engenheiro não aparece para o dono');
    await ad.post('/admin/cerebro.php', { form: { csrf_token: t, acao: 'tarefa', id: tid, op: 'aprovar', aba: 'tarefas' } });
    r = await api({ acao: 'listar' }); exigir(r.j.tarefas[0].publicar_autorizado === true, 'autorização do dono não chegou ao engenheiro');
    exigir((await api({ acao: 'pegar', id: tid })).j.publicar_autorizado === true, 'pegar para publicar falhou');
    r = await api({ acao: 'publicado', id: tid, evidencia: 'Publicado: 1 arquivo, conferido no ar.' });
    exigir(r.j.ok && sql(`SELECT estado FROM cerebro_tarefas WHERE id=${tid}`) === 'concluida', 'não concluiu depois de publicar');
    exigir(sql(`SELECT resultado->>'branch' FROM cerebro_tarefas WHERE id=${tid}`) === 'engenheiro/radar', 'relato perdido');
    // revogar: a chave para de funcionar na hora
    await ad.post('/admin/cerebro.php', { form: { csrf_token: t, acao: 'eng_revogar', aba: 'controles' } });
    exigir((await api({ acao: 'listar' })).st === 403, 'chave revogada ainda funciona');
    sql("DELETE FROM cerebro_tarefas");
  });
  await teste('engenheiro', 'conselheiro: retrato sem telefone, dicas com trava de envio seguro (só lead que conversou, sem preço, sem opt-out), aprovações viram orientação/tarefa e site entregue fica como prévia até o OK', async () => {
    sql("DELETE FROM cerebro_tarefas"); sql("DELETE FROM jarvis_acoes WHERE tipo LIKE 'eng_%'"); sql("DELETE FROM prospects WHERE origem_id LIKE 'eng-%'");
    sql("DELETE FROM configuracoes WHERE chave IN ('cerebro_pausado','cerebro_emergencia','eng_auto_envio')");
    sql("INSERT INTO configuracoes (chave, valor) VALUES ('wa_api_tipo','ponte'),('wa_api_chave','chave-ponte-teste'),('wa_plataforma_ativo','1'),('eng_auto_horario','0-24') ON CONFLICT (chave) DO UPDATE SET valor=EXCLUDED.valor");
    const ad = await sessao(FIX.admin.email); const t = await csrfDe(ad, '/admin/cerebro.php?aba=controles');
    await ad.post('/admin/cerebro.php', { form: { csrf_token: t, acao: 'eng_chave', aba: 'controles' } });
    const chave = (await (await ad.get('/admin/cerebro.php?aba=controles')).text()).match(/X-GDS-Chave<\/code>: <code[^>]*>([0-9a-f]{48})</)[1];
    const api = async (corpo) => { const r = await ad.post('/api/engenheiro.php', { data: JSON.stringify(corpo), headers: { 'X-GDS-Chave': chave, 'Content-Type': 'application/json' } }); return { st: r.status(), j: await r.json() }; };
    const lead = (o, nome, tel, extra = '') => +sql(`INSERT INTO prospects (origem_id, nome, whatsapp, status, passo${extra ? ', optout_em' : ''}) VALUES ('${o}', '${nome}', '${tel}', 'contatado', 1${extra ? ', NOW()' : ''}) RETURNING id`).split('\n')[0];
    const L1 = lead('eng-1', 'Barbearia Conversa', '5511990001111'), L2 = lead('eng-2', 'Pet Parou', '5511990002222', 'optout'), L3 = lead('eng-3', 'Clínica Recente', '5511990003333');
    for (const [id, dIn, dOut] of [[L1, '2 days', '30 hours'], [L2, '2 days', '30 hours'], [L3, '1 day', '2 hours']])
      sql(`INSERT INTO prospect_conversa (prospect_id, direcao, autor, texto, criado_em) VALUES (${id}, 'in', 'lead', 'Quanto fica?', NOW() - interval '${dIn}'), (${id}, 'out', 'ia', 'Te mando já', NOW() - interval '${dOut}')`);
    // 1) retrato: tem os leads em conversa e não leva telefone
    let r = await api({ acao: 'situacao' });
    const txt = JSON.stringify(r.j);
    exigir(r.st === 200 && r.j.situacao.leads_em_conversa.some(l => l.id === L1) && !r.j.situacao.leads_em_conversa.some(l => l.id === L2), 'retrato sem os leads certos: ' + txt.slice(0, 200));
    exigir(!/5511990001111|5511990003333/.test(txt), 'o retrato vazou telefone');
    // 2) dicas: o servidor decide o que sai sozinho
    const antesFila = +sql("SELECT COUNT(*) FROM whatsapp_mensagens WHERE ref_tipo='prospect'");
    r = await api({ acao: 'dicas', dicas: [
      { tipo: 'mensagem', prospect_id: L1, titulo: 'Retomar conversa', texto: 'Oi! Conseguiu ver a prévia do site? Se quiser, ajusto alguma coisa para você.', telefone: '5599999999999' },
      { tipo: 'mensagem', prospect_id: L2, titulo: 'Insistir', texto: 'Oi, tudo bem? Posso te mostrar a prévia?' },
      { tipo: 'mensagem', prospect_id: L3, titulo: 'Oferta', texto: 'Hoje sai por R$ 99 com 50% de desconto!' },
      { tipo: 'mensagem', empresa_id: A.empresa_id, titulo: 'Ajudar cliente', texto: 'Oi! Vi que seu site teve poucas visitas, posso te ajudar?' },
      { tipo: 'vendedora', titulo: 'Responder preço com pergunta', texto: 'Quando o lead perguntar preço, pergunte antes quantos clientes ele atende por semana.' },
      { tipo: 'design', empresa_id: A.empresa_id, titulo: 'Topo sem foto', texto: 'O topo do site da Empresa A está sem foto: colocar uma foto real do salão.' },
      { tipo: 'invalido', titulo: 'x', texto: 'y' } ] });
    exigir(r.j.ok && r.j.automaticas === 1 && r.j.para_aprovar === 5 && r.j.ignoradas === 1, 'contagem das dicas errada: ' + JSON.stringify(r.j));
    exigir(+sql("SELECT COUNT(*) FROM whatsapp_mensagens WHERE ref_tipo='prospect'") === antesFila + 1 && sql(`SELECT telefone FROM whatsapp_mensagens WHERE ref_tipo='prospect' ORDER BY id DESC LIMIT 1`) === '5511990001111', 'a mensagem segura não foi para a fila do lead certo (ou usou o telefone mandado pelo engenheiro)');
    exigir(/pediu para parar/.test(sql(`SELECT resultado FROM jarvis_acoes WHERE ref_id=${L2} AND tipo='eng_msg'`)) && /24 h|preço/.test(sql(`SELECT resultado FROM jarvis_acoes WHERE ref_id=${L3} AND tipo='eng_msg'`)), 'motivo da trava não registrado');
    // repetir a mesma dica para o L1 no dia não duplica; outra mensagem nos próximos 3 dias espera aprovação
    r = await api({ acao: 'dicas', dicas: [{ tipo: 'mensagem', prospect_id: L1, titulo: 'De novo', texto: 'Oi! Passando para saber se ficou alguma dúvida.' }] });
    exigir(r.j.automaticas === 0 && r.j.para_aprovar === 1, 'mandou duas automáticas para o mesmo lead: ' + JSON.stringify(r.j));
    // 3) aprovações
    let h = await (await ad.get('/admin/jarvis.php?aba=aprovacoes')).text();
    exigir(!ERRO_PHP.test(h) && /Mensagem sugerida pelo engenheiro/.test(h) && /Não saiu sozinha: lead pediu para parar/.test(h) && /Dica do engenheiro/.test(h), 'aprovações do engenheiro não aparecem');
    const tj = await csrfDe(ad, '/admin/jarvis.php?aba=aprovacoes');
    const idDe = (w) => sql(`SELECT id FROM jarvis_acoes WHERE ${w} LIMIT 1`);
    await ad.post('/admin/jarvis.php', { form: { csrf_token: tj, acao: 'acao_aprovar', id: idDe("tipo='eng_dica' AND titulo LIKE '%Vendedora%'") } });
    const orient = phpCerebro(`require "includes/prospeccao_vendedor.php"; echo prosp_orientacoes_aprovadas();`);
    exigir(/quantos clientes ele atende/.test(orient) && /preço, desconto e prazo nunca mudam/.test(orient), 'dica da vendedora aprovada não virou orientação: ' + orient);
    await ad.post('/admin/jarvis.php', { form: { csrf_token: tj, acao: 'acao_aprovar', id: idDe("tipo='eng_dica' AND titulo LIKE '%Design%'") } });
    exigir(+sql("SELECT COUNT(*) FROM cerebro_tarefas WHERE destino='engenheiro' AND tipo='design' AND titulo='Topo sem foto'") === 1, 'dica de design aprovada não virou tarefa do engenheiro');
    await ad.post('/admin/jarvis.php', { form: { csrf_token: tj, acao: 'acao_aprovar', id: idDe(`tipo='eng_msg' AND ref_id=${L2}`) } });
    exigir(sql(`SELECT status FROM jarvis_acoes WHERE tipo='eng_msg' AND ref_id=${L2}`) === 'erro' && +sql("SELECT COUNT(*) FROM whatsapp_mensagens WHERE telefone='5511990002222'") === 0, 'aprovou e mandou para quem pediu para parar');
    // desligar o automático: até a mensagem segura passa a esperar
    await ad.post('/admin/cerebro.php', { form: { csrf_token: t, acao: 'eng_auto', ligar: '0', aba: 'controles' } });
    sql(`UPDATE prospect_conversa SET criado_em = criado_em - interval '4 days' WHERE prospect_id=${L1}`); sql(`UPDATE jarvis_acoes SET decidido_em = NOW() - interval '4 days' WHERE ref_id=${L1}`);
    sql(`INSERT INTO prospect_conversa (prospect_id, direcao, autor, texto, criado_em) VALUES (${L1}, 'in', 'lead', 'Oi', NOW() - interval '2 days')`);
    r = await api({ acao: 'dicas', dicas: [{ tipo: 'mensagem', prospect_id: L1, titulo: 'Com automático desligado', texto: 'Oi! Ficou alguma dúvida sobre o site?' }] });
    exigir(r.j.automaticas === 0 && r.j.para_aprovar === 1, 'com o automático desligado ainda mandou sozinho');
    // 4) site pelo engenheiro
    const htmlAntes = sql(`SELECT COALESCE(md5(html_gerado),'') FROM sites WHERE empresa_id=${A.empresa_id}`);
    await ad.post('/admin/cerebro.php', { form: { csrf_token: t, acao: 'eng_site', empresa_id: A.empresa_id, briefing: 'Visual escuro <b>elegante</b>', aba: 'controles' } });
    const sid = +sql("SELECT id FROM cerebro_tarefas WHERE tipo='site' AND destino='engenheiro'");
    exigir(sid > 0, 'pedido de site não virou tarefa');
    r = await api({ acao: 'listar' }); exigir(r.j.tarefas.some(x => x.id === sid && x.tipo === 'site' && x.dados.briefing === 'Visual escuro elegante'), 'tarefa de site não chegou ao engenheiro');
    exigir((await api({ acao: 'site_dados', id: sid })).st === 409, 'entregou dados sem pegar a tarefa');
    await api({ acao: 'pegar', id: sid });
    r = await api({ acao: 'site_dados', id: sid });
    exigir(r.j.ok && r.j.site.marcadores_obrigatorios.includes('{{CONTATO}}') && r.j.site.marcadores_obrigatorios.includes('{{AGENDAMENTO}}') && /Empresa A/.test(r.j.site.contexto), 'dados do site incompletos: ' + JSON.stringify(r.j).slice(0, 300));
    const b64 = (x) => Buffer.from(x).toString('base64');
    exigir((await api({ acao: 'site_entregar', id: sid, html_b64: b64('<p>sem documento</p>') })).st === 400, 'aceitou HTML incompleto');
    const html = '<!DOCTYPE html><html lang="pt-BR"><head><title>A</title></head><body><header><h1>SITE_DO_ENGENHEIRO_OK</h1></header><section>{{AGENDAMENTO}}</section><section>{{CONTATO}}</section><script src="https://malicioso.exemplo/x.js"></script></body></html>';
    r = await api({ acao: 'site_entregar', id: sid, html_b64: b64(html), resumo: 'Topo escuro e agenda em destaque' });
    exigir(r.j.ok && r.j.versao_id > 0, 'entrega do site falhou: ' + JSON.stringify(r.j));
    exigir(sql(`SELECT COALESCE(md5(html_gerado),'') FROM sites WHERE empresa_id=${A.empresa_id}`) === htmlAntes, 'o site foi para o ar sem a aprovação do dono');
    exigir(!/malicioso/.test(sql(`SELECT html FROM site_versoes WHERE id=${r.j.versao_id}`)), 'script externo passou');
    exigir(sql(`SELECT estado FROM cerebro_tarefas WHERE id=${sid}`) === 'concluida', 'tarefa de site não concluiu');
    h = await (await ad.get('/admin/engenheiro_site.php?v=' + r.j.versao_id)).text();
    exigir(!ERRO_PHP.test(h) && /Site novo para Empresa A/.test(h) && /sandbox="allow-scripts allow-forms"/.test(h) && !/allow-same-origin/.test(h), 'tela de prévia do site do engenheiro');
    const pv = await (await ad.get(`/site/preview.php?empresa_id=${A.empresa_id}&modo=ia&versao_id=${r.j.versao_id}`)).text();
    exigir(/SITE_DO_ENGENHEIRO_OK/.test(pv) && !ERRO_PHP.test(pv), 'a prévia da versão não mostrou o site novo');
    h = await (await ad.get('/admin/jarvis.php?aba=aprovacoes')).text();
    exigir(/Aprovar e colocar no ar/.test(h) && /engenheiro_site\.php\?v=/.test(h), 'cartão do site sem botão ou link da prévia');
    await ad.post('/admin/jarvis.php', { form: { csrf_token: tj, acao: 'acao_aprovar', id: idDe("tipo='eng_site'") } });
    exigir(/SITE_DO_ENGENHEIRO_OK/.test(sql(`SELECT html_gerado FROM sites WHERE empresa_id=${A.empresa_id}`)), 'aprovar não colocou o site no ar');
    h = await (await ad.get('/admin/cerebro.php?aba=controles')).text();
    exigir(!ERRO_PHP.test(h) && /Engenheiro conselheiro/.test(h) && /Pedir o site/.test(h), 'controles do conselheiro não aparecem');
    sql("DELETE FROM configuracoes WHERE chave IN ('wa_api_tipo','wa_api_chave','wa_plataforma_ativo','eng_auto_horario','eng_auto_envio','engenheiro_chave_hash')"); sql("DELETE FROM cerebro_conhecimento WHERE chave LIKE 'vendedora:%'"); sql("DELETE FROM cerebro_tarefas");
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
  await teste('responsivo', 'área do vendedor (kit, apresentação, proposta) sem rolagem lateral nem erro de JS em 390px e 1366px; slides navegam', async () => {
    const ruins = [];
    for (const w of [390, 1366]) {
      const ctx = await br.newContext({ viewport: { width: w, height: 844 } }); const pg = await login(ctx, FIX.V1.email);
      const erros = []; pg.on('pageerror', e => erros.push(e.message));
      for (const u of ['/vendedor/index.php', '/vendedor/leads.php', '/vendedor/kit.php?aba=objecoes', '/vendedor/kit.php?aba=mensagens', '/vendedor/kit.php?aba=calculadora', '/vendedor/kit.php?aba=metas', `/vendedor/proposta.php?id=${FIX.V1.lead2_id}`, `/vendedor/apresentar.php?id=${FIX.V1.lead2_id}`]) {
        await pg.goto(BASE + u); await pg.waitForTimeout(300);
        if (await pg.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1)) ruins.push(`${u}@${w}`);
      }
      const antes = await pg.evaluate(() => [...document.querySelectorAll('.ap-slide')].findIndex(s => s.classList.contains('on')));
      await pg.keyboard.press('ArrowRight'); await pg.waitForTimeout(100);
      const depois = await pg.evaluate(() => [...document.querySelectorAll('.ap-slide')].findIndex(s => s.classList.contains('on')));
      if (!(antes === 0 && depois === 1)) ruins.push(`slides não avançaram (${antes}→${depois}) @${w}`);
      await pg.goto(BASE + '/vendedor/kit.php?aba=calculadora'); await pg.fill('#vkTicket', '100'); await pg.fill('#vkNovos', '5');
      const pay = await pg.textContent('#vkPayback'); if (!/mês/.test(pay)) ruins.push('calculadora: ' + pay);
      if (erros.length) ruins.push('JS: ' + erros.join(' | '));
      await ctx.close();
    }
    exigir(!ruins.length, ruins.join(', '));
  });
  await br.close();

  const r = L.salvar('funcional');
  process.exit(r.reprovado ? 1 : 0);
})();
