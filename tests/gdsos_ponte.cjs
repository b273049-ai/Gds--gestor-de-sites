// Testes da ponte do notebook (gdsos-ponte/gdsos-ponte) em modo SIMULAÇÃO: nada é executado de verdade.
// Uso: node tests/gdsos_ponte.cjs
const { spawn, execFileSync } = require('child_process');
const fs = require('fs'), os = require('os'), path = require('path'), http = require('http');
const PORTA = 47899, ORIG = 'https://sitegestor.com';
const pasta = fs.mkdtempSync(path.join(os.tmpdir(), 'gdsos-'));
const env = { ...process.env, GDSOS_PORTA: String(PORTA), GDSOS_SIMULAR: '1', GDSOS_PASTA: pasta };
const BIN = path.join(__dirname, '..', 'gdsos-ponte', 'gdsos-ponte');
let falhas = 0, ok = 0;
const conf = (nome, cond, extra = '') => { if (cond) { ok++; console.log('  ✅ ' + nome); } else { falhas++; console.log('  ❌ ' + nome + ' ' + extra); } };
function req(metodo, caminho, { corpo, origem = ORIG, token, host } = {}) {
  return new Promise(res => {
    const dados = corpo === undefined ? '' : (typeof corpo === 'string' ? corpo : JSON.stringify(corpo));
    const h = { 'Content-Type': 'application/json', 'Content-Length': Buffer.byteLength(dados) };
    if (origem) h.Origin = origem; if (token) h.Authorization = 'Bearer ' + token; if (host) h.Host = host;
    if (metodo === 'OPTIONS') { h['Access-Control-Request-Method'] = 'POST'; h['Access-Control-Request-Private-Network'] = 'true'; }
    const r = http.request({ host: '127.0.0.1', port: PORTA, method: metodo, path: caminho, headers: h }, s => {
      let b = ''; s.on('data', d => b += d); s.on('end', () => { let j = null; try { j = JSON.parse(b); } catch (e) {} res({ st: s.statusCode, h: s.headers, j }); });
    });
    r.on('error', () => res({ st: 0 })); r.end(dados);
  });
}
(async () => {
  const srv = spawn('python3', [BIN], { env, stdio: ['ignore', 'pipe', 'pipe'] });
  process.on('exit', () => { try { srv.kill(); } catch (e) {} });
  await new Promise(r => setTimeout(r, 700));
  if (srv.exitCode !== null) { console.log('❌ a ponte não subiu (porta ' + PORTA + ' ocupada?)'); process.exit(1); }
  console.log('Ponte do notebook (simulação)');
  // escuta só em 127.0.0.1
  const hex = PORTA.toString(16).toUpperCase().padStart(4, '0');
  const tcp = fs.readFileSync('/proc/net/tcp', 'utf8') + (fs.existsSync('/proc/net/tcp6') ? fs.readFileSync('/proc/net/tcp6', 'utf8') : '');
  const ouvindo = tcp.split('\n').filter(l => l.includes(':' + hex + ' ') && / 0A /.test(l)).map(l => l.trim().split(/\s+/)[1]);
  conf('escuta só em 127.0.0.1', ouvindo.length > 0 && ouvindo.every(a => a === '0100007F:' + hex), ouvindo.join(','));
  let r = await req('OPTIONS', '/acao');
  conf('preflight da origem do GDS libera CORS + rede privada', r.st === 204 && r.h['access-control-allow-origin'] === ORIG && r.h['access-control-allow-private-network'] === 'true');
  r = await req('OPTIONS', '/acao', { origem: 'https://site-malicioso.com' });
  conf('preflight de outra origem é recusado', r.st === 403 && !r.h['access-control-allow-origin']);
  r = await req('POST', '/acao', { corpo: { acao: 'status' }, origem: 'https://site-malicioso.com', token: 'a'.repeat(64) });
  conf('POST de outra origem é recusado', r.st === 403);
  r = await req('POST', '/acao', { corpo: { acao: 'status' }, origem: null });
  conf('POST sem Origin é recusado', r.st === 403);
  r = await req('POST', '/acao', { corpo: { acao: 'status' }, host: 'ataque.exemplo.com:47899' });
  conf('Host estranho (DNS rebinding) é recusado', r.st === 403);
  r = await req('POST', '/acao', { corpo: { acao: 'abrir', app: 'terminal' } });
  conf('sem token: 401', r.st === 401);
  r = await req('POST', '/acao', { corpo: { acao: 'abrir', app: 'terminal' }, token: 'f'.repeat(64) });
  conf('token inventado: 401', r.st === 401);
  r = await req('POST', '/acao', { corpo: { acao: 'parear', codigo: '123456' } });
  conf('parear sem código ativo é recusado', r.st === 400 && !r.j.token);
  // gera código pelo terminal
  const out = execFileSync('python3', [BIN, 'parear'], { env }).toString();
  const codigo = (out.match(/(\d{3}) (\d{3})/) || []).slice(1).join('');
  conf('"gdsos-ponte parear" mostra código de 6 números', /^\d{6}$/.test(codigo));
  const errado = codigo === '000000' ? '111111' : '000000';
  r = await req('POST', '/acao', { corpo: { acao: 'parear', codigo: errado } });
  conf('código errado: 403 sem token', r.st === 403 && !r.j.token);
  r = await req('POST', '/acao', { corpo: { acao: 'parear', codigo } });
  const token = r.j && r.j.token;
  conf('código certo devolve token', r.st === 200 && /^[a-f0-9]{64}$/.test(token || ''));
  r = await req('POST', '/acao', { corpo: { acao: 'parear', codigo } });
  conf('código só vale uma vez', r.st === 400);
  const est = JSON.parse(fs.readFileSync(path.join(pasta, 'estado.json'), 'utf8'));
  conf('token não fica guardado em texto (só o hash)', !JSON.stringify(est).includes(token) && (fs.statSync(path.join(pasta, 'estado.json')).mode & 0o077) === 0);
  // ações
  r = await req('POST', '/acao', { corpo: { acao: 'status' }, token });
  conf('status devolve dados do aparelho', r.st === 200 && r.j.ok && r.j.dados && typeof r.j.texto === 'string');
  r = await req('POST', '/acao', { corpo: { acao: 'volume', valor: 40 }, token });
  conf('volume 40 vira comando fixo', r.st === 200 && JSON.stringify(r.j.simulado).includes('0.40'));
  r = await req('POST', '/acao', { corpo: { acao: 'abrir', app: 'terminal; rm -rf ~' }, token });
  conf('programa fora da lista é recusado', r.j && r.j.ok === false && !r.j.simulado?.length);
  r = await req('POST', '/acao', { corpo: { acao: 'rodar', cmd: 'rm -rf /' }, token });
  conf('ação desconhecida: 400', r.st === 400);
  r = await req('POST', '/acao', { corpo: { acao: 'site', url: 'javascript:alert(1)' }, token });
  conf('site só https', r.j && r.j.ok === false);
  r = await req('POST', '/acao', { corpo: { acao: 'site', url: 'file:///etc/passwd' }, token });
  conf('site file:// recusado', r.j && r.j.ok === false);
  r = await req('POST', '/acao', { corpo: { acao: 'site', url: 'https://www.youtube.com' }, token });
  conf('site https liberado', r.j && r.j.ok === true);
  r = await req('POST', '/acao', { corpo: { acao: 'pesquisar', texto: 'notebook "; rm -rf ~' }, token });
  conf('pesquisa vai codificada na URL (sem shell)', r.j && r.j.ok && /search\?q=notebook\+%22%3B\+rm/.test(JSON.stringify(r.j.simulado)));
  r = await req('POST', '/acao', { corpo: { acao: 'desligar' }, token });
  conf('desligar sem confirmação é recusado', r.j && r.j.ok === false && !(r.j.simulado || []).length);
  r = await req('POST', '/acao', { corpo: { acao: 'desligar', confirmado: true }, token });
  conf('desligar com confirmação vira systemctl poweroff', r.j && r.j.ok && JSON.stringify(r.j.simulado).includes('poweroff'));
  r = await req('POST', '/acao', { corpo: { acao: 'janela', op: 'tela_cheia' }, token });
  conf('janela: tecla fixa da lista', r.j && r.j.ok && JSON.stringify(r.j.simulado).includes('F11'));
  r = await req('POST', '/acao', { corpo: { acao: 'janela', op: 'ctrl+alt+Delete' }, token });
  conf('janela: tecla fora da lista recusada', r.j && r.j.ok === false);
  r = await req('POST', '/acao', { corpo: { acao: 'digitar', texto: '$(reboot); `rm -rf ~`' }, token });
  conf('digitar: texto vai como argumento depois de "--" (não executa)', r.j && r.j.ok && JSON.stringify(r.j.simulado).includes('"--","$(reboot); `rm -rf ~`"'));
  r = await req('POST', '/acao', { corpo: { acao: 'app_nome', nome: '../../bin/sh' }, token });
  conf('programa por nome: caminho recusado', r.j && r.j.ok === false);
  r = await req('POST', '/acao', { corpo: { acao: 'app_nome', nome: 'programa-que-nao-existe-xyz' }, token });
  conf('programa por nome: só abre o que está instalado', r.j && r.j.ok === false && /Não achei/.test(r.j.texto));
  r = await req('POST', '/acao', { corpo: { acao: 'energia_modo', modo: 'overclock' }, token });
  conf('perfil de energia fora da lista recusado', r.j && r.j.ok === false);
  r = await req('POST', '/acao', { corpo: { acao: 'tema', escuro: true }, token });
  conf('tema escuro vira gsettings fixo', r.j && r.j.ok && JSON.stringify(r.j.simulado).includes('prefer-dark'));
  r = await req('POST', '/acao', { corpo: 'x'.repeat(5000), token });
  conf('corpo grande demais recusado', r.st === 413);
  r = await req('POST', '/acao', { corpo: '{quebrado', token });
  conf('JSON quebrado: 400', r.st === 400);
  // força bruta no pareamento
  execFileSync('python3', [BIN, 'parear'], { env });
  for (let i = 0; i < 5; i++) await req('POST', '/acao', { corpo: { acao: 'parear', codigo: String(100000 + i) } });
  r = await req('POST', '/acao', { corpo: { acao: 'parear', codigo: '999999' } });
  conf('5 erros invalidam o código (sem força bruta)', r.st === 429 || r.st === 400);
  execFileSync('python3', [BIN, 'desparear'], { env });
  r = await req('POST', '/acao', { corpo: { acao: 'status' }, token });
  conf('desparear derruba o token', r.st === 401);
  srv.kill(); fs.rmSync(pasta, { recursive: true, force: true });
  console.log(`\nResultado: ${ok} aprovados, ${falhas} reprovados`);
  process.exit(falhas ? 1 : 0);
})();
