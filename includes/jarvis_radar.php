<?php
// ============================================================
// JARVIS — RADAR DE TENDÊNCIAS VIRAIS (etapa 2, migração 51; virada para vídeo viral em 2026-12). Zero IA, zero custo.
// Não é radar de notícia: ranqueia o que tem chance de VIRALIZAR em vídeo com o público geral que curte tecnologia
// (público amplo + gatilho de curiosidade/medo/utilidade/surpresa − assunto de bastidor) e devolve ângulo + formato.
// Fontes gratuitas: Google Trends (RSS público, Brasil e EUA), Google Notícias (RSS, busca de virais por nicho),
// YouTube em alta no Brasil, geral e Ciência e tecnologia (opcional: chave gratuita do Google Cloud em Jarvis → Ajustes)
// e uma lista de formatos que costumam viralizar. Hacker News saiu (público de programador, não viraliza).
// O Reddit bloqueia servidores (403/429) e fica de fora.
// Ranking só por regras: potencial viral, volume, mesmo assunto em várias fontes, novidade e nicho do dono.
// Todas as URLs podem apontar para simuladores (GDS_TRENDS_BASE_URL, GDS_GNEWS_BASE_URL,
// GDS_YT_BASE_URL) — os testes usam isso.
// ============================================================
require_once __DIR__ . '/jarvis.php';
require_once __DIR__ . '/jarvis_resultados.php';   // aprendizado (bônus por nicho)

// Nichos padrão: tecnologia que o público GERAL assiste e compartilha (não o bastidor que só quem trabalha com IA acompanha).
// O dono edita em Ajustes. Os nichos antigos (negócios/marketing) eram o padrão anterior e são trocados sozinhos.
const JARVIS_NICHOS_PADRAO = [
    ['nome' => 'Celular e apps',
     'palavras' => 'celular, smartphone, whatsapp, instagram, tiktok, iphone, android, samsung, xiaomi, app, aplicativo, bateria, carregador, wi-fi, wifi, camera, funcao, recurso, atualizacao, configuracao, notificacao, armazenamento'],
    ['nome' => 'IA que impressiona',
     'palavras' => 'inteligencia artificial, ia, chatgpt, gemini, robo, deepfake, clone, voz, foto com ia, video com ia, imagem, filtro, avatar, sora, veo, criou, gerado'],
    ['nome' => 'Golpes e segurança',
     'palavras' => 'golpe, fraude, hacker, hackers, vazamento, vazou, senha, pix, clonado, clonar, invadido, alerta, cuidado, phishing, falso, falsa, espionagem, rastrear, privacidade'],
    ['nome' => 'Redes e trends',
     'palavras' => 'viral, viraliza, trend, meme, desafio, influenciador, youtuber, tiktoker, algoritmo, seguidores, reels, shorts, live, banido, polemica'],
    ['nome' => 'Gadgets e curiosidades',
     'palavras' => 'gadget, invencao, bizarro, curioso, curiosidade, futuro, carro eletrico, drone, robo aspirador, fone, relogio, smartwatch, achadinho, shopee, aliexpress, teste, unboxing, playstation, xbox, nintendo, game, jogo'],
    ['nome' => 'Dinheiro na internet',
     'palavras' => 'renda extra, ganhar dinheiro, vender pela internet, loja virtual, pequeno negocio, empreend, mei, whatsapp business, site, golpe do pix'],
];
// Padrão anterior (2026-11): quem salvou Ajustes sem mexer nos nichos ficou com ele gravado; vale como "padrão".
const JARVIS_NICHOS_ANTIGOS = ['Marketing e criadores', 'Pequenos negócios', 'Ramos dos clientes', 'IA e tecnologia'];

// ---------- o que faz um vídeo de tecnologia viralizar (regras, sem IA) ----------
// Público amplo: coisas que qualquer pessoa usa todo dia.
const JR_PUBLICO_AMPLO = ['celular', 'whatsapp', 'instagram', 'tiktok', 'iphone', 'android', 'samsung', 'pix', 'banco', 'senha', 'foto', 'fotos', 'google', 'youtube',
    'netflix', 'spotify', 'uber', 'ifood', 'chatgpt', 'internet', 'wi-fi', 'wifi', 'bateria', 'carregador', 'conta', 'dinheiro', 'gratis', 'free', 'emprego', 'salario',
    'carro', 'televisao', 'tv', 'computador', 'notebook', 'jogo', 'game', 'shopee', 'mercado livre', 'phone', 'apple', 'cpf', 'gov.br'];
// Gatilhos: medo, curiosidade, utilidade imediata, surpresa, polêmica, comparação.
const JR_GATILHOS = [
    'medo'       => ['golpe', 'fraude', 'cuidado', 'alerta', 'perigo', 'hacker', 'vazou', 'vazamento', 'invadid', 'clonad', 'espion', 'rastre', 'roubo', 'scam', 'hack'],
    'segredo'    => ['segredo', 'escondid', 'ninguem', 'quase ninguem', 'poucos sabem', 'secret', 'hidden', 'nao sabia', 'descobr'],
    'utilidade'  => ['truque', 'dica', 'como fazer', 'como usar', 'passo a passo', 'funcao', 'recurso', 'configur', 'desligar', 'ativar', 'economizar', 'gratis', 'de graca', 'free', 'trick', 'tip'],
    'surpresa'   => ['bizarr', 'inacredit', 'assustador', 'impression', 'insano', 'absurd', 'nunca visto', 'chocou', 'incrivel', 'crazy', 'insane', 'wild', 'viraliz', 'viral'],
    'polemica'   => ['proibid', 'banid', 'polemic', 'acabou', 'fim do', 'fim da', 'vai acabar', 'ilegal', 'processad', 'ban', 'banned', 'boicote'],
    'teste'      => [' vs ', 'versus', 'compar', 'testei', 'teste', 'qual e melhor', 'review', 'antes e depois', 'real ou falso', 'humano ou ia'],
    'mudanca'    => ['vai mudar', 'mudou', 'muda tudo', 'novo recurso', 'nova funcao', 'atualizacao', 'chegou', 'agora da para', 'agora e possivel', 'update'],
];
// Bastidor: interessa a quem trabalha com tecnologia, não ao público geral (lançamento de modelo, investimento, mercado).
const JR_BASTIDOR = ['benchmark', 'llm', 'api', 'sdk', 'startup', 'rodada', 'investimento', 'investe', 'investidores', 'aporte', 'valuation', 'bilhoes em', 'acoes',
    'balanco', 'trimestre', 'receita', 'lucro', 'ceo', 'executivo', 'contrato', 'regulacao', 'regulamenta', 'data center', 'datacenter', 'gpu', 'chip', 'chips', 'semicondutor',
    'nvidia', 'open source', 'codigo aberto', 'desenvolvedores', 'developers', 'enterprise', 'corporativo', 'parceria', 'aquisicao', 'adquire', 'funding', 'raises', 'paper',
    'pesquisadores', 'modelo de linguagem', 'parametros', 'token', 'tokens', 'licenca', 'antitruste', 'ipo', 'mercado de', 'b2b', 'saas'];
// Assunto de tecnologia (qualquer nicho de tecnologia, mesmo fora dos nichos do dono).
const JR_TECNOLOGIA = ['tecnolog', 'celular', 'smartphone', 'app', 'aplicativo', 'internet', 'ia', 'inteligencia artificial', 'robo', 'computador', 'notebook', 'iphone',
    'android', 'whatsapp', 'instagram', 'tiktok', 'youtube', 'google', 'apple', 'samsung', 'microsoft', 'chatgpt', 'gemini', 'openai', 'meta', 'golpe', 'hacker', 'game', 'jogo',
    'console', 'playstation', 'xbox', 'drone', 'gadget', 'carro eletrico', 'tesla', 'wifi', 'wi-fi', '5g', 'pix', 'site', 'online', 'digital', 'virtual', 'tech', 'ai'];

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
    if (!is_array($n) || !$n) return JARVIS_NICHOS_PADRAO;
    $nomes = array_column($n, 'nome'); sort($nomes); $antigos = JARVIS_NICHOS_ANTIGOS; sort($antigos);
    return $nomes === $antigos ? JARVIS_NICHOS_PADRAO : $n;   // o padrão antigo gravado vale como padrão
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
    $q = '(' . implode(' OR ', array_map(fn($w) => str_contains($w, ' ') ? '"' . $w . '"' : $w, $pal)) . ') (viral OR viraliza OR truque OR golpe OR novo OR recurso OR testei) when:2d';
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

function jr_coletar_youtube() {
    $chave = trim((string)get_config('jarvis_youtube_key', ''));
    if ($chave === '') return [];
    // vídeos que JÁ estão viralizando no Brasil: em alta geral e em alta de Ciência e tecnologia (categoria 28)
    $out = []; $vistos = [];
    foreach ([[], ['videoCategoryId' => 28]] as $extra) {
        $j = json_decode((string)jr_http(jr_url('GDS_YT_BASE_URL', 'https://www.googleapis.com') . '/youtube/v3/videos?' . http_build_query(['part' => 'snippet,statistics', 'chart' => 'mostPopular', 'regionCode' => 'BR', 'maxResults' => 25, 'key' => $chave] + $extra)), true);
        foreach ((array)($j['items'] ?? []) as $v) {
            $id = (string)($v['id'] ?? ''); if ($id === '' || isset($vistos[$id])) continue; $vistos[$id] = true;
            $out[] = ['fonte' => 'youtube', 'regiao' => 'BR', 'titulo' => (string)($v['snippet']['title'] ?? ''), 'link' => 'https://www.youtube.com/watch?v=' . rawurlencode($id), 'volume' => (int)($v['statistics']['viewCount'] ?? 0)];
        }
    }
    return $out;
}

// Formatos de vídeo de tecnologia que costumam viralizar com o público geral. Não é medição de hoje:
// entram no radar marcados como "formato que viraliza", 5 por dia em rodízio, para sempre haver o que gravar.
const JR_FORMATOS_VIRAIS = [
    'Configurações do celular que você precisa desligar agora',
    'Funções escondidas do WhatsApp que quase ninguém usa',
    'Golpe novo no WhatsApp: como reconhecer em 5 segundos',
    'Testei a IA numa foto antiga da família e olha o resultado',
    'Humano ou IA? Teste: adivinhe qual foto é real',
    'Aplicativos tão úteis que parecem proibidos',
    'O que o Google sabe sobre você (e como apagar)',
    'Erros que acabam com a bateria do seu celular',
    'Achadinhos de tecnologia baratos que valem cada centavo',
    'Pedi para a IA resolver um problema do dia a dia e olha no que deu',
    'Truque da câmera do celular para foto de profissional',
    'Pare de pagar por isso: alternativas de graça',
    'Celular lento? 3 coisas para fazer em 30 segundos',
    'Como saber se alguém está usando o seu WhatsApp',
    'Criei um site completo em minutos com IA',
    'As invenções mais bizarras da semana',
    'Recurso do iPhone que todo mundo deveria usar',
    'Recurso do Android que o iPhone não tem',
];
function jr_formatos_do_dia($n = 5, $dia = null) {
    $lista = JR_FORMATOS_VIRAIS; $ini = (int)floor(strtotime($dia ?: date('Y-m-d')) / 86400) * $n % count($lista);
    $out = [];
    for ($k = 0; $k < $n; $k++) $out[] = ['fonte' => 'formato', 'regiao' => 'BR', 'titulo' => $lista[($ini + $k) % count($lista)], 'link' => '', 'volume' => 0];
    return $out;
}

// ---------- ranking por potencial viral (regras) ----------
function jr_tem($t, $p) {   // $t já normalizado e entre espaços; palavra curta precisa estar isolada
    if (str_starts_with($p, ' ') || str_ends_with($p, ' ')) return str_contains($t, ' ' . jarvis_normalizar($p) . ' ');
    $p = jarvis_normalizar($p);
    return (bool)(mb_strlen($p) <= 3 ? preg_match('/\b' . preg_quote($p, '/') . '\b/u', $t) : preg_match('/\b' . preg_quote($p, '/') . '/u', $t));
}

// Potencial viral de um assunto: público amplo + gatilhos − bastidor. Devolve pontos e os motivos em português.
function jr_viral($titulo) {
    $t = ' ' . jarvis_normalizar($titulo) . ' ';
    $amplo = array_values(array_filter(JR_PUBLICO_AMPLO, fn($p) => jr_tem($t, $p)));
    $gat = [];
    foreach (JR_GATILHOS as $tipo => $lista) foreach ($lista as $p) if (jr_tem($t, $p)) { $gat[$tipo] = true; break; }
    $bast = array_values(array_filter(JR_BASTIDOR, fn($p) => jr_tem($t, $p)));
    $tec = (bool)array_filter(JR_TECNOLOGIA, fn($p) => jr_tem($t, $p));
    $pts = min(2, count($amplo)) * 12 + min(3, count($gat)) * 10 - min(2, count($bast)) * 18;
    $rot = ['medo' => 'medo de cair em golpe', 'segredo' => 'curiosidade (segredo)', 'utilidade' => 'útil na hora', 'surpresa' => 'surpresa', 'polemica' => 'polêmica', 'teste' => 'teste/comparação', 'mudanca' => 'mudança que afeta todo mundo'];
    $motivos = [];
    if ($amplo) $motivos[] = 'público amplo (' . implode(', ', array_slice($amplo, 0, 2)) . ')';
    foreach (array_keys($gat) as $g) $motivos[] = $rot[$g];
    return ['pontos' => $pts, 'gatilhos' => array_keys($gat), 'amplo' => (bool)$amplo, 'bastidor' => (bool)$bast, 'tecnologia' => $tec, 'motivos' => $motivos];
}

// ---------- ranking ----------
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
    // o que JÁ está viralizando (YouTube em alta) e o que o Brasil inteiro está buscando (Trends) valem mais que notícia
    $base = ['youtube' => 30, 'trends' => 28, 'formato' => 24, 'noticias' => 12];
    $chaves = [];
    foreach ($itens as $i => $it) {
        $pal = array_filter(explode(' ', $it['termo']), fn($w) => mb_strlen($w) >= 5);
        $itens[$i]['_pal'] = $pal;
        foreach (array_unique($pal) as $w) $chaves[$w][$it['fonte']] = true;
    }
    foreach ($itens as $i => $it) {
        [$nicho, $acertos] = jr_nicho_de($it['titulo'], $nichos);
        if (!$nicho && !empty($it['nicho'])) { $nicho = $it['nicho']; $acertos = 1; }
        $v = jr_viral($it['titulo']);
        $cruz = 0;
        foreach ($it['_pal'] as $w) $cruz = max($cruz, count($chaves[$w] ?? []) - 1);
        $pts = $base[$it['fonte']] ?? 10;
        $pts += $it['volume'] > 0 ? (int)min(30, round(log10($it['volume'] + 1) * 5)) : 0;
        $pts += $v['pontos'];                   // potencial viral é o que mais pesa
        $pts += min(2, $acertos) * 6;           // nicho do dono ajuda, mas não decide
        $pts += $cruz * 15;                     // apareceu em mais de uma fonte
        $pts += $it['fonte'] === 'formato' ? 0 : (isset($ontem[$it['termo']]) ? -8 : 8);   // novidade
        if ($it['regiao'] !== 'BR') $pts -= 8;  // de fora: bom para antecipar, mas o público ainda não conhece
        $tec = $nicho || $v['tecnologia'] || $it['fonte'] === 'formato';
        if (!$tec) $pts = (int)round($pts * 0.35);   // fora de tecnologia: aparece só como contexto
        $pts += jarvis_aprendizado_bonus($nicho);
        $itens[$i]['nicho'] = $nicho; $itens[$i]['pontos'] = max(0, $pts);
        $itens[$i]['ideia'] = jr_ideia($it['titulo'], $nicho, $it['regiao'], $v + ['fonte' => $it['fonte'], 'volume' => (int)$it['volume'], 'tec' => $tec]);
        unset($itens[$i]['_pal']);
    }
    usort($itens, fn($a, $b) => $b['pontos'] <=> $a['pontos']);
}

// Tira o "- Nome do site", "| Canal" e o excesso de pontuação do título para usar como tema.
function jr_tema_limpo($titulo) {
    $t = preg_replace('/\s*[|•]\s*[^|•]{2,60}$/u', '', trim($titulo));
    $t = preg_replace('/\s*#\S+/u', '', $t);
    $t = trim(preg_replace('/\s+/u', ' ', $t), " \t-–—:!.");
    return mb_strimwidth($t, 0, 80, '…');
}

// Ideia de VÍDEO (não de notícia): ângulo para o público geral + formato + por que pode viralizar. Sem IA.
// Primeira linha = "Ângulo: …" (vira o tema do roteiro no botão "Criar roteiro").
function jr_ideia($titulo, $nicho, $regiao, $v = null) {
    $v = $v ?: jr_viral($titulo) + ['fonte' => '', 'volume' => 0, 'tec' => true];
    $t = jr_tema_limpo($titulo); $g = $v['gatilhos'];
    if ($v['fonte'] === 'formato') {
        $angulo = $t; $formato = 'Reels/TikTok de 20–35 s, gravação da tela ou resultado logo no 1º segundo, uma dica por corte.';
    } elseif (in_array('medo', $g, true)) {
        $angulo = "Cuidado: $t — como não cair nessa"; $formato = 'Reels de 20–30 s: mostre o golpe/o problema na tela, como reconhecer e o que fazer. Feche com "manda pra quem precisa ver".';
    } elseif (in_array('teste', $g, true)) {
        $angulo = "$t — qual vence?"; $formato = 'Reels de 30–45 s: teste lado a lado, resultado na tela e veredito no fim (pergunte nos comentários qual eles escolheriam).';
    } elseif (in_array('utilidade', $g, true) || in_array('segredo', $g, true)) {
        $angulo = "Quase ninguém sabe: $t"; $formato = 'Reels de 15–30 s com gravação da tela do celular, passo a passo rápido. Feche com "salva para não esquecer".';
    } elseif (in_array('polemica', $g, true)) {
        $angulo = "$t: isso está certo?"; $formato = 'Fale para a câmera, 30–45 s: o fato em 1 frase, sua opinião forte e uma pergunta que divida os comentários.';
    } elseif (in_array('surpresa', $g, true)) {
        $angulo = "Olha isso: $t"; $formato = 'Reels de 15–25 s: comece pelo momento mais impressionante, depois explique em 2 frases. Bom para reagir em tela dividida.';
    } elseif ($v['bastidor']) {
        $angulo = "Testei na prática: $t — muda alguma coisa para você?"; $formato = 'Só vale se você mostrar o efeito no dia a dia (testar na prática). Falar do anúncio em si só interessa a quem trabalha com tecnologia.';
    } elseif (in_array('mudanca', $g, true) || $v['amplo']) {
        $angulo = "Mudou: $t — o que muda para você"; $formato = 'Reels de 20–30 s: mostre na tela o antes e o depois, sem termos técnicos.';
    } else {
        $angulo = "3 coisas sobre $t que quase ninguém sabe"; $formato = 'Reels de 30 s com cortes rápidos, uma curiosidade por corte, a melhor por último.';
    }
    $porque = $v['motivos'];
    if ($v['fonte'] === 'youtube' && $v['volume'] > 0) array_unshift($porque, 'já viralizando no YouTube (' . number_format($v['volume'], 0, ',', '.') . ' visualizações)');
    if ($v['fonte'] === 'trends') array_unshift($porque, 'muita gente buscando no Google agora');
    if ($v['fonte'] === 'formato') array_unshift($porque, 'formato que costuma viralizar com o público geral');
    if ($regiao !== 'BR') $porque[] = 'está crescendo lá fora e ainda é novidade aqui';
    $alerta = '';
    if ($v['bastidor']) $alerta = "\nCuidado: assunto de bastidor (empresa, mercado, lançamento técnico); sozinho não viraliza.";
    elseif (empty($v['tec'])) $alerta = "\nFora de tecnologia: só use se der para ligar ao seu tema.";
    elseif (!$porque) $alerta = "\nPotencial viral baixo: precisa de um gancho forte.";
    return "Ângulo: $angulo\nFormato: $formato" . ($porque ? "\nPor que pode viralizar: " . implode(', ', array_slice($porque, 0, 4)) . '.' : '') . $alerta;
}

// O ângulo (1ª linha da ideia) é o tema sugerido para o roteiro
function jr_angulo($ideia, $titulo = '') {
    return preg_match('/^Ângulo: (.+)$/mu', (string)$ideia, $m) ? mb_substr(trim($m[1]), 0, 160) : mb_substr((string)$titulo, 0, 160);
}

// ---------- coleta completa ----------
function jarvis_radar_coletar() {
    global $pdo;
    $nichos = jarvis_nichos();
    $itens = []; $fontes = [];
    foreach (['BR', 'US'] as $geo) { $r = jr_coletar_trends($geo); $fontes['trends_' . $geo] = count($r); $itens = array_merge($itens, $r); }
    foreach ($nichos as $n) { $r = jr_coletar_noticias($n, 'BR'); $fontes['noticias'] = ($fontes['noticias'] ?? 0) + count($r); $itens = array_merge($itens, $r); }
    $r = jr_coletar_youtube(); $fontes['youtube'] = count($r); $itens = array_merge($itens, $r);
    $r = jr_formatos_do_dia(); $fontes['formatos'] = count($r); $itens = array_merge($itens, $r);
    foreach ($itens as $i => $it) { $itens[$i]['titulo'] = mb_substr(trim(strip_tags($it['titulo'])), 0, 300); $itens[$i]['termo'] = jr_termo($it['titulo']); }
    $itens = array_values(array_filter($itens, fn($it) => $it['termo'] !== ''));
    $ontem = [];
    try { foreach ($pdo->query("SELECT DISTINCT termo FROM jarvis_trends WHERE dia = CURRENT_DATE - 1")->fetchAll(PDO::FETCH_COLUMN) as $t) $ontem[$t] = true; } catch (PDOException $e) {}
    jr_pontuar($itens, $nichos, $ontem);
    // a mesma notícia volta em buscas de nichos diferentes: fica só a versão mais bem pontuada (a lista já está em ordem)
    $unicos = [];
    foreach ($itens as $it) { $k = $it['fonte'] . '|' . $it['termo']; if (!isset($unicos[$k])) $unicos[$k] = $it; }
    $itens = array_values($unicos);
    // cada coleta substitui a lista do dia (o ranking é sempre da última foto das fontes)
    // (as que já viraram roteiro ficam: o placar liga o roteiro à tendência de origem; o upsert abaixo as atualiza)
    if ($itens) $pdo->exec("DELETE FROM jarvis_trends WHERE dia = CURRENT_DATE AND id NOT IN (SELECT trend_id FROM jarvis_roteiros WHERE trend_id IS NOT NULL)");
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
    // ideias de vídeo: tecnologia (nicho ou formato), sem bastidor, pela ordem do potencial viral
    $virais = array_values(array_filter($todos, fn($t) => ($t['nicho'] || $t['fonte'] === 'formato') && !str_contains((string)$t['ideia'], 'assunto de bastidor')));
    $geralBR = array_values(array_filter($todos, fn($t) => !$t['nicho'] && $t['regiao'] === 'BR' && $t['fonte'] === 'trends'));
    $p = jarvis_perfil();
    $linhas = [];
    foreach (array_slice($virais, 0, 5) as $i => $t) {
        $porque = preg_match('/^Por que pode viralizar: (.+)$/mu', (string)$t['ideia'], $m) ? $m[1] : '';
        $linhas[] = ($i + 1) . '. 🎬 ' . jr_angulo($t['ideia'], $t['titulo']) . ($porque ? "\n   🔥 " . $porque : '');
    }
    $h = (int)date('G'); $ola = ($h < 12 ? 'Bom dia' : ($h < 18 ? 'Boa tarde' : 'Boa noite')) . ', ' . $p['tratamento'] . '.';
    $texto = $ola . "\n\n📡 Radar de hoje — vídeos de tecnologia com mais chance de viralizar:\n" . ($linhas ? implode("\n", $linhas) : 'Nada forte hoje. Use um dos formatos que viralizam na aba Radar.')
        . ($geralBR ? "\n\n👀 O Brasil está buscando (fora de tecnologia): " . implode(' · ', array_map(fn($t) => $t['titulo'], array_slice($geralBR, 0, 4))) : '');
    $cartoes = [];
    if ($virais) $cartoes[] = ['titulo' => 'Vídeos com chance de viralizar', 'itens' => array_map(fn($t) => ['texto' => jr_angulo($t['ideia'], $t['titulo']), 'link' => 'jarvis.php?aba=roteiros&trend=' . (int)$t['id'] . '&tema=' . rawurlencode(jr_angulo($t['ideia'], $t['titulo'])) . '#novo'], array_slice($virais, 0, 5))];
    if ($geralBR) $cartoes[] = ['titulo' => 'O Brasil está buscando', 'itens' => array_map(fn($t) => ['texto' => $t['titulo'], 'link' => ''], array_slice($geralBR, 0, 4))];
    return ['texto' => $texto, 'cartoes' => $cartoes, 'falar' => $ola . ' O radar de hoje está pronto. ' . ($virais ? 'O vídeo com mais chance de viralizar: ' . jr_angulo($virais[0]['ideia'], $virais[0]['titulo']) . '.' : 'Nada forte hoje.')];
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
