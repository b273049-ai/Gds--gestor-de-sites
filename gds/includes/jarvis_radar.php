<?php
// ============================================================
// JARVIS — RADAR DE TENDÊNCIAS (etapa 2, migração 51). Zero IA, zero custo.
// Fontes gratuitas: Google Trends (RSS público, Brasil e EUA), Google Notícias (RSS, uma busca por nicho),
// Hacker News (API pública, IA e tecnologia) e YouTube em alta no Brasil (opcional: chave gratuita do
// Google Cloud em Jarvis → Ajustes). O Reddit bloqueia servidores (403/429) e fica de fora.
// Ranking só por regras: afinidade com os nichos do dono, volume, mesmo assunto em várias fontes, novidade.
// Todas as URLs podem apontar para simuladores (GDS_TRENDS_BASE_URL, GDS_GNEWS_BASE_URL, GDS_HN_BASE_URL,
// GDS_YT_BASE_URL) — os testes usam isso.
// ============================================================
require_once __DIR__ . '/jarvis.php';
require_once __DIR__ . '/jarvis_resultados.php';   // aprendizado (bônus por nicho)

// Nichos padrão (o dono edita em Ajustes; vale para os próximos assinantes também)
const JARVIS_NICHOS_PADRAO = [
    ['nome' => 'Marketing e criadores',
     'palavras' => 'marketing, instagram, tiktok, reels, influenc, criador, conteudo, viral, anuncio, trafego, youtube, engajamento, algoritmo, seguidores, social media, redes sociais'],
    ['nome' => 'Pequenos negócios',
     'palavras' => 'pequeno negocio, pequenos negocios, empreend, mei, loja, comercio, delivery, ifood, pix, sebrae, varejo, vendas, cliente, whatsapp business, franquia'],
    ['nome' => 'Ramos dos clientes',
     'palavras' => 'barbearia, barbeiro, salao, beleza, estetica, pet, veterinar, restaurante, pizzaria, hamburguer, lanchonete, cafeteria, academia, clinica, dentista, imobiliaria, festa, casamento, dj, tatuagem'],
    ['nome' => 'IA e tecnologia',
     'palavras' => 'inteligencia artificial, ia, ai, chatgpt, openai, gemini, claude, anthropic, google, apple, iphone, android, app, aplicativo, tecnologia, robo, automacao, llm, modelo'],
];

function jr_url($env, $padrao) { return rtrim((string)(getenv($env) ?: $padrao), '/'); }

function jr_http($url, $timeout = 12) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; GDS-Radar/1.0)', CURLOPT_ENCODING => '',
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_MAXFILESIZE => 3 * 1024 * 1024]);
    $corpo = curl_exec($ch); $cod = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return ($corpo !== false && $cod >= 200 && $cod < 300) ? (string)$corpo : null;
}

function jr_xml($corpo) {
    if ($corpo === null || $corpo === '') return null;
    $ant = libxml_use_internal_errors(true);
    $x = simplexml_load_string($corpo, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);   // sem entidades externas (XXE)
    libxml_clear_errors(); libxml_use_internal_errors($ant);
    return $x ?: null;
}

function jr_termo($t) { return mb_substr(trim(preg_replace('/[^a-z0-9 ]+/', ' ', jarvis_normalizar($t))), 0, 200); }

function jarvis_nichos() {
    $n = jarvis_perfil()['nichos'] ?? null;
    return is_array($n) && $n ? $n : JARVIS_NICHOS_PADRAO;
}

// ---------- coletores (cada um devolve itens [fonte, regiao, titulo, link, volume, nicho?]) ----------
function jr_coletar_trends($geo) {
    $x = jr_xml(jr_http(jr_url('GDS_TRENDS_BASE_URL', 'https://trends.google.com') . '/trending/rss?geo=' . rawurlencode($geo)));
    if (!$x) return [];
    $out = [];
    foreach ($x->channel->item as $it) {
        $ht = $it->children('https://trends.google.com/trending/rss');
        $vol = (int)preg_replace('/\D/', '', (string)$ht->approx_traffic);
        $link = (string)($ht->news_item[0]->news_item_url ?? '') ?: 'https://www.google.com/search?q=' . rawurlencode((string)$it->title);
        $out[] = ['fonte' => 'trends', 'regiao' => $geo, 'titulo' => (string)$it->title, 'link' => $link, 'volume' => $vol];
    }
    return array_slice($out, 0, 25);
}

function jr_coletar_noticias($nicho, $regiao = 'BR') {
    // a busca é montada das palavras do nicho (o dono só escolhe palavras em botões, nunca escreve sintaxe)
    $pal = array_slice(array_values(array_filter(array_map('trim', explode(',', (string)($nicho['palavras'] ?? ''))), fn($w) => mb_strlen($w) >= 3)), 0, 6);
    if (!$pal) return [];
    $q = '(' . implode(' OR ', array_map(fn($w) => str_contains($w, ' ') ? '"' . $w . '"' : $w, $pal)) . ') when:1d';
    $url = jr_url('GDS_GNEWS_BASE_URL', 'https://news.google.com') . '/rss/search?' . http_build_query($regiao === 'BR'
        ? ['q' => $q, 'hl' => 'pt-BR', 'gl' => 'BR', 'ceid' => 'BR:pt-419'] : ['q' => $q, 'hl' => 'en-US', 'gl' => 'US', 'ceid' => 'US:en']);
    $x = jr_xml(jr_http($url));
    if (!$x) return [];
    $out = [];
    foreach ($x->channel->item as $it) {
        // tira " - Nome do jornal" do fim: o próprio RSS diz o nome da fonte (<source>); sem ele, a regra genérica
        $titulo = trim((string)$it->title); $fonteNome = trim((string)($it->source ?? ''));
        if ($fonteNome !== '') $titulo = preg_replace('/\s+-\s+' . preg_quote($fonteNome, '/') . '\s*$/u', '', $titulo);
        for ($k = 0; $k < 2; $k++) $titulo = preg_replace('/\s+-\s*([^-]{2,60})?$/u', '', $titulo);
        $out[] = ['fonte' => 'noticias', 'regiao' => $regiao, 'titulo' => $titulo, 'link' => (string)$it->link, 'volume' => 0, 'nicho' => $nicho['nome']];
    }
    return array_slice($out, 0, 8);
}

function jr_coletar_hn() {
    $j = json_decode((string)jr_http(jr_url('GDS_HN_BASE_URL', 'https://hn.algolia.com') . '/api/v1/search?tags=front_page&hitsPerPage=20'), true);
    $out = [];
    foreach ((array)($j['hits'] ?? []) as $h) {
        if (empty($h['title'])) continue;
        $out[] = ['fonte' => 'hn', 'regiao' => 'US', 'titulo' => (string)$h['title'], 'link' => (string)($h['url'] ?? '') ?: 'https://news.ycombinator.com/item?id=' . (int)($h['objectID'] ?? 0), 'volume' => (int)($h['points'] ?? 0)];
    }
    return $out;
}

function jr_coletar_youtube() {
    $chave = trim((string)get_config('jarvis_youtube_key', ''));
    if ($chave === '') return [];
    $j = json_decode((string)jr_http(jr_url('GDS_YT_BASE_URL', 'https://www.googleapis.com') . '/youtube/v3/videos?' . http_build_query(['part' => 'snippet,statistics', 'chart' => 'mostPopular', 'regionCode' => 'BR', 'maxResults' => 25, 'key' => $chave])), true);
    $out = [];
    foreach ((array)($j['items'] ?? []) as $v) {
        $out[] = ['fonte' => 'youtube', 'regiao' => 'BR', 'titulo' => (string)($v['snippet']['title'] ?? ''), 'link' => 'https://www.youtube.com/watch?v=' . rawurlencode((string)($v['id'] ?? '')), 'volume' => (int)($v['statistics']['viewCount'] ?? 0)];
    }
    return $out;
}

// ---------- ranking por regras ----------
function jr_nicho_de($titulo, $nichos) {
    $t = ' ' . jarvis_normalizar($titulo) . ' ';
    $melhor = null; $acertos = 0;
    foreach ($nichos as $n) {
        $c = 0;
        foreach (array_filter(array_map('trim', explode(',', jarvis_normalizar($n['palavras'] ?? '')))) as $p) {
            // palavra curta (ia, ai, app) precisa estar isolada; as demais valem como começo de palavra
            if (mb_strlen($p) <= 3 ? preg_match('/\b' . preg_quote($p, '/') . '\b/u', $t) : preg_match('/\b' . preg_quote($p, '/') . '/u', $t)) $c++;
        }
        if ($c > $acertos) { $acertos = $c; $melhor = $n['nome']; }
    }
    return [$melhor, $acertos];
}

function jr_pontuar(&$itens, $nichos, $ontem) {
    $base = ['trends' => 30, 'youtube' => 25, 'hn' => 20, 'noticias' => 15];
    // mesmo assunto em várias fontes: conta por palavras significativas em comum
    $chaves = [];
    foreach ($itens as $i => $it) {
        $pal = array_filter(explode(' ', $it['termo']), fn($w) => mb_strlen($w) >= 5);
        $itens[$i]['_pal'] = $pal;
        foreach (array_unique($pal) as $w) $chaves[$w][$it['fonte']] = true;
    }
    foreach ($itens as $i => $it) {
        [$nicho, $acertos] = jr_nicho_de($it['titulo'], $nichos);
        // as palavras do título decidem o nicho; o nicho da busca só vale quando nenhuma palavra bate
        if (!$nicho && !empty($it['nicho'])) { $nicho = $it['nicho']; $acertos = 1; }
        $cruz = 0;
        foreach ($it['_pal'] as $w) $cruz = max($cruz, count($chaves[$w] ?? []) - 1);
        $pts = $base[$it['fonte']] ?? 10;
        $pts += $it['volume'] > 0 ? (int)min(30, round(log10($it['volume'] + 1) * 6)) : 0;
        $pts += min(3, $acertos) * 15;          // afinidade com os nichos do dono pesa mais
        $pts += $cruz * 20;                     // apareceu em mais de uma fonte
        $pts += isset($ontem[$it['termo']]) ? -10 : 10;   // novidade
        if ($it['regiao'] !== 'BR') $pts -= 5;  // mundo entra como "antecipar"
        if (!$nicho) $pts = (int)round($pts * 0.5);   // fora dos nichos do dono: aparece, mas depois do que importa
        $pts += jarvis_aprendizado_bonus($nicho);     // aprendizado: nichos que o dono aprova sobem, os recusados descem
        $itens[$i]['nicho'] = $nicho; $itens[$i]['pontos'] = max(0, $pts);
        $itens[$i]['ideia'] = jr_ideia($it['titulo'], $nicho, $it['regiao']);
        unset($itens[$i]['_pal']);
    }
    usort($itens, fn($a, $b) => $b['pontos'] <=> $a['pontos']);
}

// Ideia de conteúdo por modelo (sem IA): gancho + formato, a partir da tendência
function jr_ideia($titulo, $nicho, $regiao) {
    $t = mb_strimwidth(trim($titulo), 0, 70, '…');
    $modelos = $regiao !== 'BR'
        ? ['Reels: "Isso está bombando lá fora e vai chegar aqui: %s" — explique em 30 s o que muda para quem vende pela internet.',
           'Carrossel: "%s" — 5 telas: o que é, por que importa, exemplo, como usar no seu negócio, chamada.']
        : ['Reels: gancho "Todo mundo está falando de %s, mas ninguém te contou isso" + 3 pontos rápidos + chamada para o direct.',
           'Reels: "%s: o que isso tem a ver com o seu negócio?" — fale para a câmera, 30–45 s, termine com uma pergunta.',
           'Stories: enquete "Você viu %s?" → resposta com a sua opinião → caixinha de perguntas.',
           'Carrossel: "%s em 5 telas" — contexto, o erro comum, a virada, exemplo prático, chamada.'];
    $i = abs(crc32($titulo)) % count($modelos);
    return sprintf($modelos[$i], $t);
}

// ---------- coleta completa ----------
function jarvis_radar_coletar() {
    global $pdo;
    $nichos = jarvis_nichos();
    $itens = []; $fontes = [];
    foreach (['BR', 'US'] as $geo) { $r = jr_coletar_trends($geo); $fontes['trends_' . $geo] = count($r); $itens = array_merge($itens, $r); }
    foreach ($nichos as $n) { $r = jr_coletar_noticias($n, 'BR'); $fontes['noticias'] = ($fontes['noticias'] ?? 0) + count($r); $itens = array_merge($itens, $r); }
    $r = jr_coletar_hn(); $fontes['hn'] = count($r); $itens = array_merge($itens, $r);
    $r = jr_coletar_youtube(); $fontes['youtube'] = count($r); $itens = array_merge($itens, $r);
    foreach ($itens as $i => $it) { $itens[$i]['titulo'] = mb_substr(trim(strip_tags($it['titulo'])), 0, 300); $itens[$i]['termo'] = jr_termo($it['titulo']); }
    $itens = array_values(array_filter($itens, fn($it) => $it['termo'] !== ''));
    $ontem = [];
    try { foreach ($pdo->query("SELECT DISTINCT termo FROM jarvis_trends WHERE dia = CURRENT_DATE - 1")->fetchAll(PDO::FETCH_COLUMN) as $t) $ontem[$t] = true; } catch (PDOException $e) {}
    jr_pontuar($itens, $nichos, $ontem);
    // cada coleta substitui a lista do dia (o ranking é sempre da última foto das fontes)
    if ($itens) $pdo->exec("DELETE FROM jarvis_trends WHERE dia = CURRENT_DATE");
    $st = $pdo->prepare("INSERT INTO jarvis_trends (dia, fonte, regiao, titulo, termo, link, nicho, volume, pontos, ideia) VALUES (CURRENT_DATE,?,?,?,?,?,?,?,?,?)
        ON CONFLICT (dia, fonte, termo) DO UPDATE SET pontos = EXCLUDED.pontos, volume = EXCLUDED.volume, nicho = EXCLUDED.nicho, ideia = EXCLUDED.ideia");
    $gravados = 0;
    foreach ($itens as $it) {
        $link = preg_match('#^https?://#i', (string)$it['link']) ? mb_substr($it['link'], 0, 1000) : null;
        try { $st->execute([$it['fonte'], $it['regiao'], $it['titulo'], $it['termo'], $link, $it['nicho'], (int)$it['volume'], (int)$it['pontos'], $it['ideia']]); $gravados++; } catch (PDOException $e) {}
    }
    set_config('jarvis_radar_ultima', date('Y-m-d H:i'));
    jarvis_registrar('radar', 'Coletou ' . $gravados . ' tendência(s): ' . implode(', ', array_map(fn($k, $v) => "$k $v", array_keys($fontes), $fontes)) . '.');
    return ['ok' => true, 'itens' => $gravados, 'fontes' => $fontes];
}

function jarvis_radar_hoje($limite = 60, $nicho = '') {
    global $pdo;
    try {
        $sql = "SELECT id, fonte, regiao, titulo, link, nicho, volume, pontos, ideia FROM jarvis_trends WHERE dia = (SELECT MAX(dia) FROM jarvis_trends)" . ($nicho !== '' ? " AND nicho = ?" : '') . " ORDER BY pontos DESC LIMIT " . (int)$limite;
        $st = $pdo->prepare($sql); $st->execute($nicho !== '' ? [$nicho] : []);
        return $st->fetchAll();
    } catch (PDOException $e) { return []; }
}

// Resumo da manhã: o que tem afinidade com os nichos primeiro; depois o geral do Brasil; depois "antecipar" (mundo)
// Tira assuntos repetidos (o mesmo fato vindo de buscas/fontes diferentes): 3+ palavras longas em comum = mesmo assunto
function jr_sem_repetidos($lista) {
    $vistos = []; $out = [];
    foreach ($lista as $t) {
        $pal = array_unique(array_filter(explode(' ', jr_termo($t['titulo'])), fn($w) => mb_strlen($w) >= 5));
        $rep = false;
        foreach ($vistos as $v) if (count(array_intersect($pal, $v)) >= 3) { $rep = true; break; }
        if ($rep) continue;
        $vistos[] = $pal; $out[] = $t;
    }
    return $out;
}

function jarvis_radar_resumo() {
    $todos = jr_sem_repetidos(jarvis_radar_hoje(200));
    $nicho = array_values(array_filter($todos, fn($t) => $t['nicho']));
    $geralBR = array_values(array_filter($todos, fn($t) => !$t['nicho'] && $t['regiao'] === 'BR' && $t['fonte'] === 'trends'));
    $mundo = array_values(array_filter($todos, fn($t) => $t['regiao'] !== 'BR' && $t['nicho']));
    $p = jarvis_perfil();
    $linhas = [];
    foreach (array_slice($nicho, 0, 5) as $i => $t) $linhas[] = ($i + 1) . '. ' . $t['titulo'] . ' [' . $t['nicho'] . "]\n   💡 " . $t['ideia'];
    $h = (int)date('G'); $ola = ($h < 12 ? 'Bom dia' : ($h < 18 ? 'Boa tarde' : 'Boa noite')) . ', ' . $p['tratamento'] . '.';
    $texto = $ola . "\n\n📡 Radar de hoje — oportunidades nos seus nichos:\n" . ($linhas ? implode("\n", $linhas) : 'Nada forte nos seus nichos hoje.')
        . ($geralBR ? "\n\n🔥 Em alta no Brasil: " . implode(' · ', array_map(fn($t) => $t['titulo'], array_slice($geralBR, 0, 5))) : '')
        . ($mundo ? "\n\n🌎 Para antecipar (lá fora): " . implode(' · ', array_map(fn($t) => mb_strimwidth($t['titulo'], 0, 70, '…'), array_slice($mundo, 0, 3))) : '');
    $cartoes = [];
    if ($nicho) $cartoes[] = ['titulo' => 'Oportunidades nos seus nichos', 'itens' => array_map(fn($t) => ['texto' => $t['titulo'] . ' — ' . $t['ideia'], 'link' => 'jarvis.php?aba=radar'], array_slice($nicho, 0, 5))];
    if ($geralBR) $cartoes[] = ['titulo' => 'Em alta no Brasil', 'itens' => array_map(fn($t) => ['texto' => $t['titulo'], 'link' => ''], array_slice($geralBR, 0, 5))];
    if ($mundo) $cartoes[] = ['titulo' => 'Para antecipar (mundo)', 'itens' => array_map(fn($t) => ['texto' => $t['titulo'], 'link' => ''], array_slice($mundo, 0, 3))];
    return ['texto' => $texto, 'cartoes' => $cartoes, 'falar' => $ola . ' O radar de hoje está pronto. ' . ($nicho ? 'A principal oportunidade: ' . $nicho[0]['titulo'] . '.' : 'Nada forte nos seus nichos hoje.')];
}

// ---------- rotina diária (cron.php, a cada 5 min) ----------
function jarvis_radar_rotina() {
    $p = jarvis_perfil();
    if (empty($p['radar'])) return ['jarvis_radar' => 'desligado'];
    $hoje = date('Y-m-d');
    if (get_config('jarvis_radar_dia', '') === $hoje) return ['jarvis_radar' => 'feito hoje'];
    if (date('H:i') < ($p['radar_hora'] ?? '07:30')) return ['jarvis_radar' => 'aguardando ' . ($p['radar_hora'] ?? '07:30')];
    set_config('jarvis_radar_dia', $hoje);   // marca antes: duas execuções seguidas não duplicam o envio
    $c = jarvis_radar_coletar();
    $r = jarvis_radar_resumo();
    // junto com o radar: quantas ações estão esperando aprovação
    require_once __DIR__ . '/jarvis_acoes.php';
    jarvis_acoes_gerar();
    if ($np = count(jarvis_acoes_pendentes(100))) { $r['texto'] .= "\n\n✅ $np ação(ões) preparada(s) esperando o seu ok (cobranças, leads, clientes). Abra Jarvis → Aprovações."; }
    jarvis_guardar_msg('jarvis', $r['texto'], 'regra', 'radar', $r['cartoes']);
    $enviado = false;
    if (!empty($p['radar_whatsapp'])) {
        if (!function_exists('prosp_alertar')) require_once __DIR__ . '/prospeccao.php';
        $enviado = prosp_alertar(mb_substr($r['texto'], 0, 3500));
    }
    jarvis_registrar('radar', 'Resumo da manhã ' . ($enviado ? 'enviado no WhatsApp' : 'guardado na conversa (WhatsApp não enviado)') . '.');
    return ['jarvis_radar' => ['itens' => $c['itens'], 'whatsapp' => $enviado]];
}
