// Simulador das fontes gratuitas do radar do Jarvis (testes): Google Trends RSS, Google Notícias RSS,
// Hacker News (Algolia) e YouTube. Inclui de propósito um título com XSS, um link javascript: e XXE.
const http = require('http');
const rssTrends = (geo) => `<?xml version="1.0"?><!DOCTYPE x [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>
<rss xmlns:ht="https://trends.google.com/trending/rss" version="2.0"><channel><title>Trends</title>
<item><title>${geo === 'BR' ? 'novo algoritmo do instagram reels' : 'instagram reels algorithm update'}</title><ht:approx_traffic>50000+</ht:approx_traffic><ht:news_item><ht:news_item_url>https://exemplo.com/reels</ht:news_item_url></ht:news_item></item>
<item><title>final do campeonato &amp;xxe;</title><ht:approx_traffic>500000+</ht:approx_traffic></item>
<item><title>&lt;img src=x onerror="window.__xss='radar'"&gt;show de famoso</title><ht:approx_traffic>2000+</ht:approx_traffic><ht:news_item><ht:news_item_url>javascript:alert(1)</ht:news_item_url></ht:news_item></item>
</channel></rss>`;
const rssNews = `<?xml version="1.0"?><rss version="2.0"><channel><title>News</title>
<item><title>Pequenos negócios apostam em vendas pelo WhatsApp - E-Commerce Brasil</title><link>https://exemplo.com/whats</link><source url="https://ecb">E-Commerce Brasil</source></item>
<item><title>Barbearias usam agendamento online para lotar a agenda - Portal X</title><link>https://exemplo.com/barbearia</link></item>
<item><title>OpenAI lança novo modelo de linguagem que supera benchmarks - Portal Tech</title><link>https://exemplo.com/openai</link></item>
<item><title>Golpe novo no WhatsApp rouba conta com código de 6 dígitos - Portal Y</title><link>https://exemplo.com/golpe</link></item>
</channel></rss>`;
http.createServer((req, res) => {
  const u = new URL(req.url, 'http://x');
  if (u.pathname === '/trending/rss') { res.setHeader('Content-Type', 'application/rss+xml'); return res.end(rssTrends(u.searchParams.get('geo'))); }
  if (u.pathname === '/rss/search') { res.setHeader('Content-Type', 'application/rss+xml'); return res.end(rssNews); }
  if (u.pathname === '/api/v1/search') { res.setHeader('Content-Type', 'application/json'); return res.end(JSON.stringify({ hits: [{ title: 'New open AI model beats benchmarks', url: 'https://exemplo.com/ia', points: 900, objectID: 1 }] })); }
  if (u.pathname === '/youtube/v3/videos') { res.setHeader('Content-Type', 'application/json'); return res.end(JSON.stringify({ items: [{ id: 'abc123', snippet: { title: 'Como viralizar no TikTok em 2027' }, statistics: { viewCount: '1500000' } }] })); }
  const js = (o) => { res.setHeader('Content-Type', 'application/json'); return res.end(JSON.stringify(o)); };
  // clima (Open-Meteo), cotação (AwesomeAPI) e Wikipédia — um extrato traz XSS de propósito
  if (u.pathname === '/v1/search') return js(/itu/i.test(u.searchParams.get('name') || '') ? { results: [{ name: 'Itu', admin1: 'São Paulo', latitude: -23.26, longitude: -47.3 }] } : {});
  if (u.pathname === '/v1/forecast') return js({ current: { temperature_2m: 27.4, apparent_temperature: 28, weather_code: 2 }, daily: { temperature_2m_max: [31, 29, 25], temperature_2m_min: [18, 19, 16], precipitation_probability_max: [10, 70, 40], weather_code: [2, 63, 3] } });
  if (u.pathname.startsWith('/json/last/')) return js({ USDBRL: { bid: '5.4321', pctChange: '0.35' }, EURBRL: { bid: '6.01', pctChange: '-0.2' } });
  if (u.pathname === '/w/api.php') { const q = u.searchParams.get('search') || ''; return js([q, /santos dumont/i.test(q) ? ['Santos Dumont'] : /xssteste/i.test(q) ? ['XssTeste'] : [], [], []]); }
  if (u.pathname === '/api/rest_v1/page/summary/Santos_Dumont') return js({ type: 'standard', title: 'Santos Dumont', extract: 'Alberto Santos-Dumont (Palmira, 20 de julho de 1873) foi um aeronauta brasileiro. Ele é considerado o pai da aviação no Brasil. Outras frases.' });
  if (u.pathname === '/api/rest_v1/page/summary/XssTeste') return js({ type: 'standard', title: '<img src=x onerror="window.__xss=\'wiki\'">', extract: '<img src=x onerror="window.__xss=\'wiki\'">Texto de teste.' });
  // IA compatível com OpenAI (testes da IA reserva do cérebro)
  if (u.pathname === '/openai/v1/chat/completions') return js({ choices: [{ message: { content: 'resposta da IA reserva' }, finish_reason: 'stop' }] });
  res.statusCode = 404; res.end('nao');
}).listen(+(process.env.PORTA || 8095), '127.0.0.1');
