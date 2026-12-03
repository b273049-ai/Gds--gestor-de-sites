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
</channel></rss>`;
http.createServer((req, res) => {
  const u = new URL(req.url, 'http://x');
  if (u.pathname === '/trending/rss') { res.setHeader('Content-Type', 'application/rss+xml'); return res.end(rssTrends(u.searchParams.get('geo'))); }
  if (u.pathname === '/rss/search') { res.setHeader('Content-Type', 'application/rss+xml'); return res.end(rssNews); }
  if (u.pathname === '/api/v1/search') { res.setHeader('Content-Type', 'application/json'); return res.end(JSON.stringify({ hits: [{ title: 'New open AI model beats benchmarks', url: 'https://exemplo.com/ia', points: 900, objectID: 1 }] })); }
  if (u.pathname === '/youtube/v3/videos') { res.setHeader('Content-Type', 'application/json'); return res.end(JSON.stringify({ items: [{ id: 'abc123', snippet: { title: 'Como viralizar no TikTok em 2027' }, statistics: { viewCount: '1500000' } }] })); }
  res.statusCode = 404; res.end('nao');
}).listen(+(process.env.PORTA || 8095), '127.0.0.1');
