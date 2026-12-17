<?php
// ============================================================
// JARVIS "FAZ QUALQUER COISA": o que acontece quando nenhuma regra reconheceu o pedido.
//   1) Fontes abertas, sem IA e sem chave: clima (Open-Meteo), cotações (AwesomeAPI) e
//      "quem foi / o que é" (Wikipédia em português).
//   2) Com IA: a IA vira INTÉRPRETE. Ela traduz o pedido para os comandos que o Jarvis já executa
//      (até 3 em sequência) ou, quando não é ação, responde falando. As ações continuam passando pelo
//      roteador normal, com as mesmas confirmações ("sim") e permissões.
//   3) Sem IA e sem resposta: pesquisa no Google (no notebook, pela ponte) em vez de "não sei".
// Tudo que vem de fora é tratado como texto (vai para a tela com textContent). URLs externas são fixas;
// cada uma pode apontar para um simulador por variável GDS_*_BASE_URL (testes).
// ============================================================

function jq_base($env, $padrao) { $v = getenv($env); return $v ? rtrim($v, '/') : $padrao; }

function jq_get_json($url, $timeout = 6) {
    if (!function_exists('curl_init')) return null;
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
        CURLOPT_HTTPHEADER => ['Accept: application/json'], CURLOPT_USERAGENT => 'GDS-Jarvis/1.0 (+https://sitegestor.com)']);
    $corpo = curl_exec($ch); $cod = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($corpo === false || $cod < 200 || $cod >= 300 || strlen((string)$corpo) > 2000000) return null;
    $j = json_decode((string)$corpo, true);
    return is_array($j) ? $j : null;
}
function jq_cache($chave, $seg, callable $fn) {
    $k = 'jq_cache_' . substr(md5($chave), 0, 16);
    $c = json_decode((string)jarvis_estado_ler($k), true);
    if (is_array($c) && time() - (int)($c['em'] ?? 0) < $seg) return $c['v'];
    $v = $fn();
    if ($v !== null) jarvis_estado_gravar($k, json_encode(['em' => time(), 'v' => $v], JSON_UNESCAPED_UNICODE));
    return $v;
}
function jq_frases($txt, $n = 2) {
    $txt = trim(preg_replace('/\s+/', ' ', strip_tags((string)$txt)));
    $txt = preg_replace('/\s*\([^)]{0,120}\)/u', '', $txt); // tira parênteses (pronúncia, datas longas)
    preg_match_all('/[^.!?]+[.!?]+/u', $txt, $m);
    $f = array_slice($m[0] ?: [$txt], 0, $n);
    return mb_strimwidth(implode(' ', array_map('trim', $f)), 0, 600, '…');
}

// ---------------- 1a) clima ----------------
function jq_clima_desc($c) {
    $m = [0 => 'céu limpo', 1 => 'quase limpo', 2 => 'parcialmente nublado', 3 => 'nublado', 45 => 'com neblina', 48 => 'com neblina',
        51 => 'com garoa fraca', 53 => 'com garoa', 55 => 'com garoa forte', 61 => 'com chuva fraca', 63 => 'com chuva', 65 => 'com chuva forte',
        66 => 'com chuva gelada', 67 => 'com chuva gelada', 71 => 'com neve', 73 => 'com neve', 75 => 'com neve forte', 80 => 'com pancadas de chuva',
        81 => 'com pancadas de chuva', 82 => 'com temporal', 95 => 'com trovoadas', 96 => 'com trovoadas e granizo', 99 => 'com trovoadas e granizo'];
    return $m[(int)$c] ?? 'com tempo variável';
}
function jq_clima($n) {
    if (!preg_match('/^(como (esta|ta|vai estar|fica) o (tempo|clima)|previsao do tempo|vai chover|esta chovendo|ta chovendo|qual a temperatura|quantos graus|temperatura|clima|tempo)( (hoje|amanha|agora))?( (em|no|na|de|para|pra) (?<cidade>.{2,40}?))?( (hoje|amanha|agora))?$/u', $n, $x)) return null;
    $t = jp_t();
    $cidade = trim($x['cidade'] ?? '');
    if ($cidade === '') $cidade = (string)get_config('jarvis_cidade', '');
    if ($cidade === '') return ['texto' => "De qual cidade, $t? Diga, por exemplo, \"como está o tempo em Itu\". Para eu lembrar, diga \"minha cidade é Itu\"."];
    $amanha = str_contains($n, 'amanha');
    $geo = jq_cache('geo:' . $cidade, 30 * 86400, function () use ($cidade) {
        $j = jq_get_json(jq_base('GDS_GEO_BASE_URL', 'https://geocoding-api.open-meteo.com') . '/v1/search?count=1&language=pt&name=' . rawurlencode($cidade));
        $r = $j['results'][0] ?? null;
        return $r ? ['nome' => (string)$r['name'], 'uf' => (string)($r['admin1'] ?? ''), 'lat' => (float)$r['latitude'], 'lon' => (float)$r['longitude']] : null;
    });
    if (!$geo) return ['texto' => "Não achei a cidade \"$cidade\", $t, ou o serviço do tempo não respondeu agora."];
    $p = jq_cache('meteo:' . $geo['lat'] . ',' . $geo['lon'], 1200, function () use ($geo) {
        return jq_get_json(jq_base('GDS_METEO_BASE_URL', 'https://api.open-meteo.com') . '/v1/forecast?latitude=' . $geo['lat'] . '&longitude=' . $geo['lon']
            . '&current=temperature_2m,apparent_temperature,weather_code,relative_humidity_2m&daily=temperature_2m_max,temperature_2m_min,precipitation_probability_max,weather_code&timezone=America%2FSao_Paulo&forecast_days=3');
    });
    if (!$p || !isset($p['daily'])) return ['texto' => "O serviço do tempo não respondeu agora, $t. Tente de novo em instantes."];
    $i = $amanha ? 1 : 0; $d = $p['daily'];
    $max = round((float)$d['temperature_2m_max'][$i]); $min = round((float)$d['temperature_2m_min'][$i]); $chuva = (int)($d['precipitation_probability_max'][$i] ?? 0);
    $onde = $geo['nome'];
    if ($amanha) $txt = "Amanhã em $onde: " . jq_clima_desc($d['weather_code'][1]) . ", mínima de $min e máxima de $max graus, $chuva% de chance de chuva.";
    else {
        $c = $p['current'] ?? [];
        $txt = "Agora em $onde: " . round((float)($c['temperature_2m'] ?? $max)) . ' graus, ' . jq_clima_desc($c['weather_code'] ?? $d['weather_code'][0])
            . (isset($c['apparent_temperature']) && abs($c['apparent_temperature'] - $c['temperature_2m']) >= 3 ? ', sensação de ' . round((float)$c['apparent_temperature']) . ' graus' : '')
            . ". Hoje, mínima de $min e máxima de $max, $chuva% de chance de chuva.";
    }
    if (preg_match('/vai chover|chovendo/u', $n)) $txt = ($chuva >= 60 ? "Sim, $t, deve chover. " : ($chuva >= 30 ? "Talvez, $t. " : "Pouco provável, $t. ")) . $txt;
    return ['texto' => $txt . ($chuva >= 60 ? ' Leve guarda-chuva.' : ''),
        'cartoes' => [['titulo' => 'Tempo em ' . $onde . ($geo['uf'] ? ' · ' . $geo['uf'] : ''), 'itens' => array_map(fn($k) => ['texto' => ['Hoje', 'Amanhã', 'Depois de amanhã'][$k] . ': ' . round((float)$d['temperature_2m_min'][$k]) . '° a ' . round((float)$d['temperature_2m_max'][$k]) . '° · ' . jq_clima_desc($d['weather_code'][$k]) . ' · chuva ' . (int)$d['precipitation_probability_max'][$k] . '%', 'link' => ''], [0, 1, 2])]]];
}

// ---------------- 1b) cotações ----------------
function jq_cotacao($n) {
    $moedas = ['dolar' => ['USD-BRL', 'O dólar'], 'euro' => ['EUR-BRL', 'O euro'], 'libra' => ['GBP-BRL', 'A libra'], 'bitcoin' => ['BTC-BRL', 'O bitcoin'], 'peso argentino' => ['ARS-BRL', 'O peso argentino'], 'ethereum' => ['ETH-BRL', 'O ethereum']];
    if (!preg_match('/^((quanto|como) (esta|ta|ta o|esta o|vale|custa)( o| a)?|cotacao (do|da|de)|preco (do|da)|valor (do|da))?\s*(?<moeda>dolar|euro|libra|bitcoin|peso argentino|ethereum)( hoje| agora| americano)?$/u', $n, $x)) return null;
    $t = jp_t(); [$par, $rot] = $moedas[$x['moeda']];
    $j = jq_cache('cot:' . $par, 300, fn() => jq_get_json(jq_base('GDS_COTACAO_BASE_URL', 'https://economia.awesomeapi.com.br') . '/json/last/' . $par));
    $c = $j[str_replace('-', '', $par)] ?? null;
    if (!$c || !isset($c['bid'])) return ['texto' => "O serviço de cotação não respondeu agora, $t."];
    $v = (float)$c['bid']; $var = (float)($c['pctChange'] ?? 0);
    return ['texto' => "$rot está " . jarvis_dinheiro($v) . ", $t" . ($var ? ', ' . ($var > 0 ? 'subindo ' : 'caindo ') . number_format(abs($var), 2, ',', '.') . '% no dia' : '') . '.'];
}

// ---------------- 1c) Wikipédia ----------------
function jq_saber($n, $orig) {
    if (!preg_match('/^(quem (e|foi|era)|o que (e|foi|significa|quer dizer)|oque e|qual (e|foi) (o|a) (significado|historia) d[aeo]|me (fala|conta|explica)( um pouco)? (sobre|de|da|do|quem e|o que e)|explica( o que e)?|fale sobre|historia d[aeo]|significado de|quando (foi|nasceu|morreu)|onde (fica|e|nasceu))\s+(.{2,80})$/u', $n, $x)) return null;
    $t = jp_t();
    $assunto = trim(preg_replace('/^(o|a|os|as|um|uma)\s+/u', '', trim(end($x))), ' ?');
    // usa a grafia original (acentos ajudam a Wikipédia)
    if (preg_match('/(?:quem|o que|oque|sobre|de|da|do|explica|significado de|nasceu|morreu|fica|onde [eé])\s+(?:[eé]|foi|era|significa|quer dizer)?\s*(.{2,80})$/iu', trim((string)$orig, " ?!."), $y)) {
        $a2 = trim(preg_replace('/^(o|a|os|as|um|uma)\s+/iu', '', trim($y[1])), ' ?');
        if (jarvis_normalizar($a2) === $assunto) $assunto = $a2;
    }
    $base = jq_base('GDS_WIKI_BASE_URL', 'https://pt.wikipedia.org');
    $res = jq_cache('wiki:' . mb_strtolower($assunto), 7 * 86400, function () use ($base, $assunto) {
        $busca = jq_get_json($base . '/w/api.php?action=opensearch&limit=1&namespace=0&format=json&search=' . rawurlencode($assunto));
        $titulo = $busca[1][0] ?? null;
        if (!$titulo) return null;
        $s = jq_get_json($base . '/api/rest_v1/page/summary/' . rawurlencode(str_replace(' ', '_', $titulo)));
        if (!$s || empty($s['extract']) || ($s['type'] ?? '') === 'disambiguation') return null;
        return ['titulo' => (string)$s['title'], 'texto' => (string)$s['extract']];
    });
    if (!$res) return null; // deixa a IA (ou a pesquisa) tentar
    return ['texto' => jq_frases($res['texto'], 2) . ' (Fonte: Wikipédia.)', 'cartoes' => [['titulo' => $res['titulo'] . ' · Wikipédia', 'itens' => [['texto' => jq_frases($res['texto'], 5), 'link' => '']]]]];
}

function jq_cidade_cmd($n, $orig) {
    if (!jp_pode_agir() || !preg_match('/^(minha cidade (e|eh)|eu moro em|moro em)\s+(.{2,40})$/u', $n)) return null;
    $c = trim(preg_replace('/^.*?\b(?:é|e|em)\s+/iu', '', trim((string)$orig, ' .!')));
    $c = mb_substr($c, 0, 40);
    set_config('jarvis_cidade', $c);
    return ['texto' => 'Anotado, ' . jp_t() . ". Sua cidade é $c. Pergunte \"como está o tempo\" quando quiser."];
}

// Fontes abertas (chamado pelo roteador depois dos comandos do negócio)
// $precisas: clima, cotação e "minha cidade" (frases exatas, entram antes dos comandos do negócio);
// senão a Wikipédia (entra depois, para não roubar perguntas sobre o próprio negócio)
function jarvis_qualquer_fontes($n, $orig, $precisas = false) {
    $n = trim(preg_replace('/\s+/', ' ', preg_replace('/[,;!?.]+/', ' ', $n)));
    if (!$precisas) return jq_saber($n, $orig);
    return jq_cidade_cmd($n, $orig) ?? jq_clima($n) ?? jq_cotacao($n);
}

// ---------------- 2) IA intérprete ----------------
function jq_capacidades() {
    require_once __DIR__ . '/jarvis_motor.php';
    $ex = [];
    foreach (jarvis_catalogo()['grupos'] as $g) foreach ($g[3] as $e) $ex[] = $e;
    $ex = array_merge($ex, ['abre o navegador', 'abre o terminal', 'fecha o terminal', 'abre o youtube', 'abre a pasta downloads', 'volume em 40', 'aumenta o volume', 'silencia',
        'brilho em 70', 'tira um print', 'bloqueia a tela', 'liga o wifi', 'liga o modo noite', 'liga o não perturbe', 'pausa a música', 'próxima música', 'pesquisa X',
        'mostra a área de trabalho', 'tela cheia', 'nova aba', 'digita X', 'copia: X', 'muta o microfone', 'tema escuro', 'modo economia', 'como está o notebook',
        'minha agenda da semana', 'o que eu tenho amanhã', 'marca X amanhã às 15h', 'toda segunda às 9 X', 'timer de 10 minutos', 'como estão as metas', 'crie a meta do ano: 100 clientes novos',
        'cria um painel com a agenda e as metas', 'modo trabalho', 'minhas rotinas', 'anota X', 'me lembra amanhã às 9 de X', 'como está o tempo em X', 'quanto está o dólar', 'quem foi X']);
    return array_values(array_unique($ex));
}

function jq_interpretar($entrada) {
    $p = jarvis_perfil(); $n = jarvis_numeros();
    $mem = array_map(fn($x) => '- ' . $x['texto'], jarvis_memorias(15));
    require_once __DIR__ . '/cerebro_nucleo.php';
    foreach (cerebro_conhecimento_contexto(6) as $c) $mem[] = '- (aprendido pelo cérebro) ' . $c;
    $hist = array_map(fn($x) => ($x['papel'] === 'dono' ? 'Dono' : $p['nome']) . ': ' . mb_strimwidth($x['texto'], 0, 300, '…'), array_slice(jarvis_conversa(6), 0, -1));
    $estilo = ['homem_de_ferro' => 'formal, elegante e espirituoso como o J.A.R.V.I.S. do Homem de Ferro', 'parceiro' => 'descontraído e motivador, como um parceiro de trabalho brasileiro', 'consultor' => 'objetivo e direto, com poucas palavras'][$p['personalidade']] ?? 'formal e elegante';
    $prompt = "Você é {$p['nome']}, assistente pessoal (por voz) do dono de uma plataforma que vende sites, agendamento e WhatsApp para pequenos negócios, e controla o notebook dele. "
        . "Chame o dono de \"{$p['tratamento']}\". Tom: $estilo. Português do Brasil.\n\n"
        . "O sistema executa sozinho os COMANDOS abaixo (frases em português; troque X pelo que o dono pediu):\n- " . implode("\n- ", jq_capacidades()) . "\n\n"
        . "Sua tarefa: se o pedido puder ser feito com 1 a 3 desses comandos, devolva os comandos. Se for pergunta, conversa ou pedido de texto (ideia, explicação, conselho, mensagem), responda você mesmo.\n"
        . "Responda SOMENTE com JSON, sem markdown: {\"comandos\": [\"frase do comando\", ...], \"resposta\": \"\"} ou {\"comandos\": [], \"resposta\": \"sua resposta falada, até 4 frases, sem listas e sem emojis\"}.\n"
        . "Nunca invente números do negócio; use só estes: {$n['clientes_ativos']} clientes ativos; recorrente " . jarvis_dinheiro($n['mrr']) . "/mês; recebido no mês " . jarvis_dinheiro($n['receita_mes'])
        . "; {$n['atrasadas']} cobranças atrasadas; {$n['leads_quentes']} leads quentes.\n"
        . ($mem ? "O que você sabe sobre o dono:\n" . implode("\n", $mem) . "\n" : '')
        . ($hist ? "Conversa recente:\n" . implode("\n", $hist) . "\n" : '')
        . "\nPedido do dono: $entrada";
    jarvis_contar_ia();
    $r = chamar_ia($prompt, 900, 40, 0.3, null, ['esforco' => 'low']);
    if (!$r['ok']) return null;
    $txt = trim((string)$r['texto']);
    $txt = preg_replace('/^```(?:json)?\s*|\s*```$/u', '', $txt);
    $j = json_decode($txt, true);
    if (!is_array($j) && preg_match('/\{.*\}/su', $txt, $m)) $j = json_decode($m[0], true);
    if (!is_array($j)) return ['comandos' => [], 'resposta' => mb_substr($txt, 0, 2000)];
    $cmds = array_values(array_filter(array_map(fn($c) => mb_substr(trim((string)$c), 0, 200), (array)($j['comandos'] ?? [])), fn($c) => $c !== ''));
    return ['comandos' => array_slice($cmds, 0, 3), 'resposta' => mb_substr(trim((string)($j['resposta'] ?? '')), 0, 2000)];
}

// Roda os comandos que a IA escolheu pelo roteador normal (mesmas regras e confirmações)
function jq_executar_comandos($cmds) {
    $textos = []; $pcs = []; $cart = []; $saida = [];
    foreach ($cmds as $c) {
        $norm = jarvis_normalizar($c);
        if (preg_match('/^(sim|nao|pode|confirmo|desfazer|desfaz|cancela)\b/u', $norm)) continue; // a IA não responde perguntas de confirmação no lugar do dono
        $rt = jarvis_rotear(trim(preg_replace('/\s+/', ' ', preg_replace('/[,;!?.]+/', ' ', rtrim($norm, ' ?!.')))), $c);
        if (!$rt) continue;
        [, $r] = $rt;
        $textos[] = (string)$r['texto'];
        foreach ((array)($r['cartoes'] ?? []) as $k) $cart[] = $k;
        if (!empty($r['pc'])) $pcs[] = $r['pc'];
        foreach ((array)($r['pcs'] ?? []) as $pc) $pcs[] = $pc;
        foreach (['abrir', 'timer', 'controle', 'cfg'] as $k) if (!empty($r[$k])) $saida[$k] = $r[$k];
        if (!empty($r['seguir'])) { $saida['seguir'] = $r['seguir']; break; } // pediu confirmação: para aqui e espera o "sim"
    }
    if (!$textos) return null;
    $out = ['texto' => implode(' ', $textos), 'cartoes' => array_slice($cart, 0, 4), 'fonte' => 'ia'] + $saida;
    if (count($pcs) === 1 && empty($out['seguir'])) $out['pc'] = $pcs[0]; elseif ($pcs && empty($out['seguir'])) $out['pcs'] = array_slice($pcs, 0, 8);
    return $out;
}

// ---------------- ponto de entrada (no lugar do "não sei") ----------------
function jarvis_qualquer($entrada, $norm) {
    $t = jp_t();
    if (jarvis_ia_disponivel()) {
        $i = jq_interpretar($entrada);
        if ($i) {
            if ($i['comandos'] && ($r = jq_executar_comandos($i['comandos']))) {
                jarvis_registrar('ia', 'Interpretou "' . mb_strimwidth($entrada, 0, 60, '…') . '" como: ' . implode(' + ', $i['comandos']));
                return $r;
            }
            if ($i['resposta'] !== '') { jarvis_registrar('ia', 'Respondeu com IA (' . jarvis_uso_hoje() . '/' . jarvis_perfil()['limite_ia_dia'] . ' hoje).'); return ['texto' => $i['resposta'], 'fonte' => 'ia']; }
        }
    }
    // sem IA: tenta a Wikipédia com a frase toda quando parece pergunta
    $n = trim(preg_replace('/\s+/', ' ', preg_replace('/[,;!?.]+/', ' ', $norm)));
    $p = jarvis_perfil();
    $motivo = $p['ia'] === 'nunca' ? 'a IA está desligada nos ajustes' : (!ia_configurada() ? 'nenhuma IA está configurada' : (jarvis_ia_disponivel() ? 'a IA não respondeu agora' : 'o limite de IA de hoje acabou'));
    $pergunta = (bool)preg_match('/^(quem|o que|oque|qual|quais|quando|onde|como|por que|porque|quanto|quantos|quantas|me (fala|explica|conta)|explica)\b/u', $n);
    if (!$pergunta || mb_strlen($n) < 6) return null; // "abacaxi voador": volta para a resposta honesta
    $q = mb_substr(trim((string)$entrada), 0, 120);
    if (jp_pode_agir() && empty($GLOBALS['jarvis_canal_whatsapp']))
        return ['texto' => "Sem a IA ($motivo), não tenho isso de cabeça, $t. Abri a pesquisa no Google para você.", 'pc' => ['acao' => 'pesquisar', 'texto' => $q]];
    return ['texto' => "Sem a IA ($motivo), não tenho isso de cabeça, $t. Pesquise: https://www.google.com/search?q=" . rawurlencode($q)];
}
