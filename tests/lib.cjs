// Utilitários dos testes do GDS (Node + Playwright, sem dependências novas).
// Ambiente: tests/ambiente/subir.sh (banco gds_teste + PHP em 127.0.0.1:8090). Nunca aponta para produção.
const { request, chromium } = require('playwright');
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');

const BASE = process.env.GDS_TESTE_URL || 'http://127.0.0.1:8090';
if (!/^http:\/\/(127\.0\.0\.1|localhost)(:\d+)?$/.test(BASE)) { console.error('Recusado: os testes só rodam contra o ambiente local.'); process.exit(2); }
const RES = path.join(__dirname, 'resultados');
const FIX = JSON.parse(fs.readFileSync(path.join(RES, 'fixtures.json'), 'utf8'));
const PG = ['-h', '/tmp', '-p', process.env.GDS_DB_PORT || '5434', '-U', 'postgres', '-d', 'gds_teste', '-tAX', '-c'];

function sql(q) { return execFileSync('psql', [...PG, q], { encoding: 'utf8' }).trim(); }

// Impressão digital de TODOS os registros de uma empresa (todas as tabelas com empresa_id + a linha dela em empresas/usuarios/sites)
function digitalEmpresa(id) {
  const tabelas = sql("SELECT string_agg(table_name, ',') FROM information_schema.columns WHERE table_schema='public' AND column_name='empresa_id' AND table_name NOT IN ('ia_logs','site_eventos')").split(',');
  const partes = tabelas.map(t => `(SELECT md5(COALESCE(string_agg(x::text, '|' ORDER BY x::text), '')) FROM public."${t}" x WHERE x.empresa_id=${+id})`);
  partes.push(`(SELECT md5(x::text) FROM empresas x WHERE x.id=${+id})`);
  return sql('SELECT md5(' + partes.join(" || ") + ')');
}

// Mesma coisa, tabela por tabela (para dizer O QUE mudou quando a impressão digital muda)
function digitalPorTabela(id) {
  const tabelas = sql("SELECT string_agg(table_name, ',') FROM information_schema.columns WHERE table_schema='public' AND column_name='empresa_id' AND table_name NOT IN ('ia_logs','site_eventos')").split(',');
  const out = {};
  for (const t of tabelas) out[t] = sql(`SELECT md5(COALESCE(string_agg(x::text, '|' ORDER BY x::text), '')) FROM public."${t}" x WHERE x.empresa_id=${+id}`);
  out.empresas = sql(`SELECT md5(x::text) FROM empresas x WHERE x.id=${+id}`);
  return out;
}
function diferencas(a, b) { return Object.keys(a).filter(k => a[k] !== b[k]); }

const resultados = [];
async function teste(categoria, nome, fn) {
  const t0 = Date.now();
  try {
    const r = await fn();
    const st = r === 'BLOQUEADO' || (r && r.bloqueado) ? 'bloqueado' : 'aprovado';
    resultados.push({ categoria, nome, status: st, detalhe: r && r.detalhe ? r.detalhe : '', ms: Date.now() - t0 });
    console.log((st === 'aprovado' ? '  ✅ ' : '  ⏸️  ') + `[${categoria}] ${nome}` + (r && r.detalhe ? ' — ' + r.detalhe : ''));
  } catch (e) {
    resultados.push({ categoria, nome, status: 'reprovado', detalhe: String(e.message || e).slice(0, 600), ms: Date.now() - t0 });
    console.log(`  ❌ [${categoria}] ${nome} — ${String(e.message || e).slice(0, 300)}`);
  }
}
function exigir(cond, msg) { if (!cond) throw new Error(msg); }
// Espera uma condição que depende de trabalho feito DEPOIS da resposta HTTP (ex.: Jarvis pelo WhatsApp).
// Confere a cada 250 ms até o prazo; não afrouxa nada: se o prazo acabar, o teste reprova igual.
async function aguardar(cond, prazoMs = 10000) {
  const fim = Date.now() + prazoMs;
  while (Date.now() < fim) { if (cond()) return true; await new Promise(s => setTimeout(s, 250)); }
  return cond();
}

// Sessão HTTP (cookies próprios) já logada
async function sessao(email, senha = FIX.senha) {
  const ctx = await request.newContext({ baseURL: BASE, maxRedirects: 0 });
  const pg = await ctx.get('/login.php');
  const token = ((await pg.text()).match(/name="csrf-token" content="([a-f0-9]+)"/) || [])[1];
  const r = await ctx.post('/login.php', { form: { csrf_token: token, email, senha } });
  ctx._ok = r.status() === 302 && !/login\.php/.test(r.headers()['location'] || '');
  return ctx;
}
async function csrfDe(ctx, url) {
  const t = await (await ctx.get(url)).text();
  return (t.match(/name="csrf-token" content="([a-f0-9]+)"/) || t.match(/name="csrf_token" value="([a-f0-9]+)"/) || [])[1] || '';
}
function paginas(dir) { return fs.readdirSync(path.join(__dirname, '..', 'gds', dir)).filter(f => f.endsWith('.php') && !f.startsWith('_')).sort(); }

function salvar(nome) {
  const resumo = resultados.reduce((a, r) => (a[r.status] = (a[r.status] || 0) + 1, a), {});
  fs.writeFileSync(path.join(RES, nome + '.json'), JSON.stringify({ quando: new Date().toISOString(), base: BASE, resumo, resultados }, null, 2));
  console.log(`\nResumo ${nome}: ${JSON.stringify(resumo)} → tests/resultados/${nome}.json`);
  return resumo;
}

module.exports = { BASE, FIX, sql, digitalEmpresa, digitalPorTabela, diferencas, teste, exigir, aguardar, sessao, csrfDe, paginas, salvar, resultados, chromium, request };
